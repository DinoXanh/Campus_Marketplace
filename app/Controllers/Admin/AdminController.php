<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Payment;
use App\Models\Report;
use App\Services\AdminGrid;
use App\Services\PaginationService;

/**
 * Controller cơ sở cho khu vực /admin.
 *
 * Chỉ thêm ba thứ so với Controller: render bằng layout admin (sidebar riêng), nạp sẵn huy hiệu đếm
 * cho mục "Báo cáo" / "Hoàn tiền", và bộ tiện ích dùng chung cho bảng dữ liệu. Quyền ADMIN do
 * AdminMiddleware chặn trước khi vào đây.
 */
abstract class AdminController extends Controller
{
    /**
     * @param array<string, mixed> $data
     */
    protected function adminView(string $template, array $data = []): Response
    {
        $data += [
            'title' => ($data['pageTitle'] ?? 'Quản trị') . ' - Campus Marketplace',
            'adminBadges' => [
                'reports' => Report::adminQueueCount(),
                'refunds' => Payment::pendingRefundCount(),
            ],
        ];

        return $this->view($template, $data, 'admin');
    }

    /**
     * Bối cảnh chung cho mọi bảng admin: khóa sắp xếp đã whitelist, OFFSET an toàn và bộ phân trang.
     * Gộp lại ở đây để 8 trang danh sách không lặp cùng một đoạn xử lý ?sort=&dir=&page=&per_page=.
     *
     * @return array<string, mixed>
     */
    protected function grid(Request $request, AdminGrid $grid, string $path, int $total, array $query = [], string $tieBreak = ''): array
    {
        $perPage = $grid->perPage($request);
        $page = PaginationService::clampPage(max(1, $request->int('page')), $total, $perPage);
        [$sortKey, $sortDir] = $grid->sorting($request);

        return [
            'grid' => $grid,
            'sortKey' => $sortKey,
            'sortDir' => $sortDir,
            'orderBy' => $grid->orderBy($request, $tieBreak),
            'perPage' => $perPage,
            'page' => $page,
            'offset' => ($page - 1) * $perPage,
            'gridQuery' => $query,
            'paginator' => PaginationService::make($total, $perPage, $page, $path, $query),
        ];
    }

    /** id admin đang đăng nhập, dùng cho tham số p_admin của mọi sp_admin_*. */
    protected function adminId(): int
    {
        return (int) Auth::id();
    }

    /** IP ghi vào admin_logs.ip_address. */
    protected function clientIp(): ?string
    {
        $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));

        return $ip === '' ? null : $ip;
    }

    /**
     * Bỏ giá trị rỗng khỏi bộ lọc trước khi ghép vào URL, để link sắp xếp/phân trang không chứa
     * tham số thừa.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    protected function queryParams(array $filters): array
    {
        return array_filter($filters, static fn ($value): bool => $value !== '' && $value !== 0 && $value !== null);
    }

    /**
     * CDN Leaflet + script bộ chọn tọa độ cho layout admin. URL tuyệt đối nên đi qua
     * extraCdnStyles/extraCdnScripts, không qua asset().
     *
     * @return array<string, mixed>
     */
    protected function mapAssets(): array
    {
        return [
            'extraCdnStyles' => [(string) config('map.css')],
            'extraCdnScripts' => [(string) config('map.js')],
            'extraScripts' => ['js/admin-map.js'],
        ];
    }
}
