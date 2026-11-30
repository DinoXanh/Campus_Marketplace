<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\BusinessException;
use App\Core\Validator;

/**
 * Trang kiểm thử design system + hạ tầng DB, chỉ bật khi APP_ENV=local.
 */
final class StyleguideController extends Controller
{
    public function index(Request $request): Response
    {
        $this->guardLocal();

        return $this->view('styleguide/index', [
            'title' => 'Style guide - Campus Marketplace',
        ]);
    }

    /**
     * Kiểm tra hạ tầng dữ liệu: view, procedure không OUT, procedure có OUT và
     * cách lỗi nghiệp vụ SQLSTATE 45000 được dịch sang thông báo tiếng Việt.
     */
    public function database(Request $request): Response
    {
        $this->guardLocal();

        $checks = [];

        // 1) Kết nối PDO + đọc view v_product_listing
        try {
            $startedAt = microtime(true);
            $count = (int) Database::scalar('SELECT COUNT(*) FROM v_product_listing');
            $version = (string) Database::scalar('SELECT VERSION()');
            $timezone = (string) Database::scalar("SELECT @@session.time_zone");

            $checks[] = [
                'name' => 'Kết nối PDO + đọc view v_product_listing',
                'ok' => true,
                'detail' => 'MariaDB/MySQL ' . $version . ' | múi giờ phiên: ' . $timezone
                    . ' | sản phẩm đang bán: ' . $count . ' | ' . round((microtime(true) - $startedAt) * 1000) . ' ms',
            ];
        } catch (\Throwable $e) {
            $checks[] = [
                'name' => 'Kết nối PDO + đọc view v_product_listing',
                'ok' => false,
                'detail' => $e->getMessage(),
            ];
        }

        // 2) Gọi procedure không OUT: sp_as_user đặt @app_user_id cho trigger
        try {
            Database::call('sp_as_user', [0]);
            $appId = Database::scalar('SELECT @app_user_id');

            $checks[] = [
                'name' => 'CALL sp_as_user(0) -> SELECT @app_user_id',
                'ok' => $appId !== null,
                'detail' => '@app_user_id = ' . var_export($appId, true),
            ];
        } catch (\Throwable $e) {
            $checks[] = ['name' => 'CALL sp_as_user(0)', 'ok' => false, 'detail' => $e->getMessage()];
        }

        // 3) Procedure có OUT + lỗi nghiệp vụ 45000 -> BusinessException thông báo tiếng Việt
        try {
            Database::callWithOut('sp_verify_email', ['ma-khong-ton-tai-' . bin2hex(random_bytes(4)), Database::OUT]);

            $checks[] = [
                'name' => 'CALL sp_verify_email(mã giả, OUT o_user_id)',
                'ok' => false,
                'detail' => 'Bất thường: token giả lại không bị từ chối, hãy kiểm tra dữ liệu demo.',
            ];
        } catch (BusinessException $e) {
            $checks[] = [
                'name' => 'CALL sp_verify_email(mã giả, OUT o_user_id)',
                'ok' => true,
                'detail' => 'Nhận đúng lỗi nghiệp vụ 45000: "' . $e->getMessage() . '" (đã ghi storage/logs)',
            ];
        } catch (\Throwable $e) {
            $checks[] = ['name' => 'CALL sp_verify_email', 'ok' => false, 'detail' => $e->getMessage()];
        }

        // 4) Validator: kiểm tra nhanh vài rule cơ bản
        $validation = Validator::make(
            ['email' => 'khong-phai-email', 'price' => '12000'],
            ['email' => 'required|email', 'price' => 'required|numeric|min:1000'],
            ['email' => 'email', 'price' => 'giá']
        );

        $checks[] = [
            'name' => 'Validator (required|email|numeric|min)',
            'ok' => $validation->fails(),
            'detail' => $validation->firstError(),
        ];

        return $this->view('styleguide/database', [
            'title' => 'Kiểm tra hạ tầng DB',
            'checks' => $checks,
            'logFile' => storage_path('logs/app-' . date('Y-m-d') . '.log'),
        ]);
    }

    /**
     * Xem trước layout admin (sidebar vuông) vì giai đoạn 0 chưa có trang đăng nhập.
     * Chỉ chạy khi APP_ENV=local.
     */
    public function admin(Request $request): Response
    {
        $this->guardLocal();

        return $this->view('admin/dashboard', [
            'title' => 'Xem trước layout admin - Campus Marketplace',
            'authUser' => ['full_name' => 'Admin Demo', 'email' => 'admin@campus.test', 'role' => 'ADMIN'],
            'cards' => [
                ['label' => 'Báo cáo chờ xử lý', 'value' => '—', 'hint' => 'v_admin_report_queue'],
                ['label' => 'Hoàn tiền chờ duyệt', 'value' => '—', 'hint' => 'v_pending_refunds'],
                ['label' => 'Sản phẩm đang bán', 'value' => '—', 'hint' => 'v_product_listing'],
                ['label' => 'Người dùng', 'value' => '—', 'hint' => 'users'],
            ],
        ], 'admin');
    }

    /** Endpoint POST để thử CSRF (thiếu token sẽ bị chặn 419 trước khi tới đây). */
    public function flash(Request $request): Response
    {
        $this->guardLocal();

        Flash::success('Form POST có CSRF token đã đi qua CsrfMiddleware hợp lệ.');

        return $this->redirect('/_styleguide');
    }

    /**
     * Trang chỉ dành cho môi trường phát triển: chặn khi không phải APP_ENV=local, và kể cả ở
     * local vẫn đòi quyền ADMIN vì /_styleguide/db in phiên bản DB, số dòng và nguyên văn exception.
     */
    private function guardLocal(): void
    {
        if (!is_local_env() || !Auth::isAdmin()) {
            throw new HttpException(404);
        }
    }
}
