<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Models\Product;
use App\Models\Report;
use App\Models\Transaction;
use App\Models\UniversityDomain;
use App\Models\User;
use App\Services\AdminGrid;

/**
 * /admin/users - tra cứu tài khoản, khóa và mở khóa.
 *
 * Khóa/mở khóa chỉ đi qua sp_admin_lock_user / sp_admin_unlock_user: thủ tục tự kiểm tra "không tự
 * khóa mình", "không khóa admin khác", bắt buộc lý do, tự gửi thông báo cho người bị khóa và tự ghi
 * admin_logs. Controller không INSERT/UPDATE bảng users ở hai hành động này, và thông báo DB trả về
 * (tiếng Việt) được hiển thị nguyên văn.
 */
final class UserController extends AdminController
{
    private const GRID = [
        'user_id' => 'u.user_id',
        'full_name' => 'u.full_name',
        'email' => 'u.email',
        'status' => 'u.status',
        'role' => 'u.role',
        'rating' => 'u.rating_avg',
        'products' => 'product_count',
        'transactions' => 'transaction_count',
        'created_at' => 'u.created_at',
        'last_login' => 'u.last_login_at',
    ];

    public function index(Request $request): Response
    {
        $grid = new AdminGrid(self::GRID, 'created_at');
        $filters = $this->filters($request);
        $total = User::adminCount($filters);
        $context = $this->grid($request, $grid, '/admin/users', $total, $this->queryParams($filters), 'u.user_id DESC');

        return $this->adminView('admin/users/index', $context + [
            'pageTitle' => 'Tài khoản',
            'items' => User::adminPage($filters, $context['orderBy'], $context['perPage'], $context['offset']),
            'total' => $total,
            'statusCounts' => User::adminStatusCounts(),
            'domains' => UniversityDomain::adminList(),
            'filters' => $filters,
        ]);
    }

    /** Hồ sơ đầy đủ: thông tin, bài đăng, giao dịch, báo cáo liên quan và nhật ký admin gần đây. */
    public function show(Request $request): Response
    {
        $userId = $request->int('id');
        $user = User::findById($userId);

        if ($user === null) {
            $this->abort(404, 'Tài khoản không tồn tại.');
        }

        return $this->adminView('admin/users/show', [
            'pageTitle' => 'Tài khoản ' . (string) $user['email'],
            'user' => $user,
            'products' => Product::adminPage(['seller' => $userId], 'p.created_at DESC', 20, 0),
            'transactions' => Transaction::adminPage(['party' => $userId], 'requested_at DESC', 20, 0),
            'reports' => Report::forUserAccount($userId, 10),
            'publicProfile' => User::publicProfile($userId),
        ]);
    }

    /** POST /admin/users/{id}/lock - lý do bắt buộc, độ dài theo cột locked_reason VARCHAR(255). */
    public function lock(Request $request): Response
    {
        $adminId = $this->adminId();
        $userId = $request->int('id');
        $data = $this->validate(
            ['reason' => 'required|max:250'],
            ['reason' => 'lý do khóa']
        );

        $reportId = $request->int('report_id');
        User::lock($adminId, $userId, trim((string) $data['reason']), $reportId > 0 ? $reportId : null);

        return $this->redirectWithFlash(
            '/admin/users/' . $userId,
            'success',
            'Đã khóa tài khoản ' . (string) $userId . '. Người dùng sẽ nhận được thông báo và không đăng nhập được nữa.'
        );
    }

    /** POST /admin/users/{id}/unlock - thủ tục đăng lại các bài bị ẩn vì khóa tài khoản. */
    public function unlock(Request $request): Response
    {
        $userId = $request->int('id');
        User::unlock($this->adminId(), $userId);

        return $this->redirectWithFlash('/admin/users/' . $userId, 'success', 'Đã mở khóa tài khoản và đăng lại các bài bị ẩn vì khóa.');
    }

    /** GET /admin/users/export - CSV của đúng bộ lọc hiện hành, tối đa AdminGrid::EXPORT_LIMIT dòng. */
    public function export(Request $request): Response
    {
        $grid = new AdminGrid(self::GRID, 'created_at');
        $filters = $this->filters($request);
        $context = $this->grid($request, $grid, '/admin/users', 0, $this->queryParams($filters), 'u.user_id DESC');
        $rows = User::adminPage($filters, $context['orderBy'], AdminGrid::EXPORT_LIMIT, 0);

        return AdminGrid::csvResponse('tai-khoan.csv', [
            'ID', 'Email', 'Họ tên', 'Mã SV', 'Khoa', 'Vai trò', 'Trạng thái', 'Trường',
            'Điểm TB', 'Số bài', 'Số giao dịch', 'Ngày tạo', 'Lần đăng nhập cuối', 'Lý do khóa',
        ], array_map(static fn (array $row): array => [
            $row['user_id'],
            $row['email'],
            $row['full_name'],
            $row['student_code'],
            $row['faculty'],
            User::ROLE_LABELS[$row['role']] ?? $row['role'],
            User::STATUS_LABELS[$row['status']] ?? $row['status'],
            $row['university_name'],
            $row['rating_avg'],
            $row['product_count'],
            $row['transaction_count'],
            $row['created_at'],
            $row['last_login_at'],
            $row['locked_reason'],
        ], $rows));
    }

    /** @return array<string, mixed> bộ lọc gửi lên model (giá trị rỗng = không lọc) */
    private function filters(Request $request): array
    {
        return [
            'q' => trim($request->str('q')),
            'status' => strtoupper($request->str('status')),
            'role' => strtoupper($request->str('role')),
            'domain' => $request->int('domain'),
        ];
    }
}
