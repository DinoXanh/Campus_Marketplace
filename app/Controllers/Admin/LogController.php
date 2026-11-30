<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Models\AdminLog;
use App\Services\AdminGrid;

/**
 * /admin/logs - nhật ký thao tác quản trị, CHỈ ĐỌC.
 *
 * trg_admin_logs_bu và trg_admin_logs_bd chặn UPDATE/DELETE bằng thông báo "Nhật ký quản trị chỉ cho
 * phép ghi thêm, không được sửa/xóa", nên trang này không có bất kỳ route POST nào. Bộ lọc khớp bốn
 * cột có index của admin_logs (admin_id + created_at, action + created_at).
 */
final class LogController extends AdminController
{
    private const GRID = [
        'log_id' => 'l.log_id',
        'created_at' => 'l.created_at',
        'action' => 'l.action',
        'admin' => 'ua.full_name',
        'target' => 'l.target_type',
    ];

    public function index(Request $request): Response
    {
        $grid = new AdminGrid(self::GRID, 'created_at');
        $filters = $this->filters($request);
        $total = AdminLog::count($filters);
        $context = $this->grid($request, $grid, '/admin/logs', $total, $this->queryParams($filters), 'l.log_id DESC');

        return $this->adminView('admin/logs/index', $context + [
            'pageTitle' => 'Nhật ký quản trị',
            'items' => AdminLog::page($filters, $context['orderBy'], $context['perPage'], $context['offset']),
            'total' => $total,
            'actors' => AdminLog::actors(),
            'filters' => $filters,
            'actions' => AdminLog::ACTION_LABELS,
        ]);
    }

    /** GET /admin/logs/export */
    public function export(Request $request): Response
    {
        $grid = new AdminGrid(self::GRID, 'created_at');
        $filters = $this->filters($request);
        $context = $this->grid($request, $grid, '/admin/logs', 0, $this->queryParams($filters), 'l.log_id DESC');
        $rows = AdminLog::page($filters, $context['orderBy'], AdminGrid::EXPORT_LIMIT, 0);

        return AdminGrid::csvResponse('nhat-ky-quan-tri.csv', [
            'ID', 'Thời điểm', 'Quản trị viên', 'Hành động', 'Loại đối tượng', 'ID đối tượng',
            'Báo cáo', 'Chi tiết', 'IP',
        ], array_map(static fn (array $row): array => [
            $row['log_id'],
            $row['created_at'],
            $row['admin_name'],
            AdminLog::ACTION_LABELS[$row['action']] ?? $row['action'],
            $row['target_type'],
            $row['target_id'],
            $row['report_id'],
            AdminLog::detailText($row),
            $row['ip_address'],
        ], $rows));
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return [
            'admin' => $request->str('admin') === '' ? '' : (string) $request->int('admin'),
            'action' => strtoupper($request->str('action')),
            'from' => trim($request->str('from')),
            'to' => trim($request->str('to')),
        ];
    }
}
