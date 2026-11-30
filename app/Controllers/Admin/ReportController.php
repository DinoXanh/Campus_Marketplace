<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Models\AdminLog;
use App\Models\Product;
use App\Models\Report;
use App\Models\User;
use App\Services\AdminGrid;

/**
 * /admin/reports - hàng đợi báo cáo vi phạm.
 *
 * Hai hành động duy nhất đều đi qua thủ tục: sp_admin_start_review_report (PENDING -> REVIEWING, ghi
 * handled_by + log REPORT_REVIEW) và sp_admin_resolve_report (RESOLVED/REJECTED). Khi chọn
 * PRODUCT_HIDDEN hay USER_LOCKED thì chính thủ tục gọi lại sp_i_hide_product / sp_i_lock_user, nên
 * "ẩn bài" hay "khóa tài khoản" không thể bỏ sót nhật ký hay thông báo. trg_reports_au gửi
 * REPORT_RESULT cho người báo cáo. Trang này không UPDATE bảng reports ở bất kỳ đâu.
 */
final class ReportController extends AdminController
{
    /** Bảng "Đang mở" đọc từ view, bảng "Đã xử lý" đọc thẳng từ reports. */
    private const OPEN_GRID = [
        'report_id' => 'report_id',
        'created_at' => 'created_at',
        'waiting' => 'waiting_hours',
        'reason' => 'reason',
        'status' => 'status',
        'same_target' => 'other_reports_same_target',
    ];

    private const CLOSED_GRID = [
        'report_id' => 'r.report_id',
        'created_at' => 'r.created_at',
        'resolved_at' => 'r.resolved_at',
        'reason' => 'r.reason',
        'status' => 'r.status',
        'action' => 'r.action_taken',
    ];

    public function index(Request $request): Response
    {
        $scope = strtolower($request->str('scope')) === 'closed' ? 'closed' : 'open';
        $grid = new AdminGrid($scope === 'closed' ? self::CLOSED_GRID : self::OPEN_GRID, 'created_at');
        $path = '/admin/reports';
        $query = $scope === 'closed' ? ['scope' => 'closed'] : [];
        $total = $scope === 'closed' ? Report::adminClosedCount() : Report::adminQueueCount();
        $context = $this->grid($request, $grid, $path, $total, $query, 'report_id DESC');

        $items = $scope === 'closed'
            ? Report::adminClosed($context['orderBy'], $context['perPage'], $context['offset'])
            : Report::adminQueuePage($context['orderBy'], $context['perPage'], $context['offset']);

        return $this->adminView('admin/reports/index', $context + [
            'pageTitle' => 'Báo cáo vi phạm',
            'scope' => $scope,
            'items' => $items,
            'total' => $total,
            'statusCounts' => Report::adminStatusCounts(),
        ]);
    }

    /** Hồ sơ vụ việc: mô tả đầy đủ, ảnh bằng chứng, các báo cáo cùng đối tượng và nhật ký liên quan. */
    public function show(Request $request): Response
    {
        $reportId = $request->int('id');
        $report = Report::find($reportId);

        if ($report === null) {
            $this->abort(404, 'Báo cáo không tồn tại.');
        }

        $productId = (int) ($report['product_id'] ?? 0);
        $reportedUserId = (int) ($report['reported_user_id'] ?? 0);

        return $this->adminView('admin/reports/show', [
            'pageTitle' => 'Báo cáo #' . $reportId,
            'report' => $report,
            'evidence' => Report::evidenceOf($report['evidence_urls'] ?? null),
            'siblings' => Report::siblingsOf($report),
            'product' => $productId > 0 ? Product::find($productId) : null,
            'reportedUser' => $reportedUserId > 0 ? User::findById($reportedUserId) : null,
            'reporter' => User::findById((int) $report['reporter_id']),
            'logs' => AdminLog::forReport($reportId),
        ]);
    }

    /** POST /admin/reports/{id}/start */
    public function start(Request $request): Response
    {
        $reportId = $request->int('id');
        Report::startReview($this->adminId(), $reportId);

        return $this->redirectWithFlash('/admin/reports/' . $reportId, 'success', 'Đã chuyển báo cáo sang "Đang xem xét" và ghi tên bạn vào mục xử lý.');
    }

    /**
     * POST /admin/reports/{id}/resolve
     *
     * p_status chỉ nhận RESOLVED | REJECTED (DB chặn giá trị khác), p_action là một trong bốn giá trị
     * ENUM. DB ép REJECTED luôn đi với action NONE nên form ẩn các lựa chọn khác khi chọn "không xử lý".
     */
    public function resolve(Request $request): Response
    {
        $reportId = $request->int('id');
        $data = $this->validate([
            'status' => 'required|in:RESOLVED,REJECTED',
            'action' => 'nullable|in:NONE,WARNING,PRODUCT_HIDDEN,USER_LOCKED',
            'note' => 'nullable|max:1000',
        ], [
            'status' => 'kết luận',
            'action' => 'hành động',
            'note' => 'ghi chú',
        ]);

        Report::resolve(
            $this->adminId(),
            $reportId,
            (string) $data['status'],
            (string) ($data['action'] ?? 'NONE'),
            trim((string) ($data['note'] ?? ''))
        );

        $label = $data['status'] === 'RESOLVED' ? 'đã xử lý' : 'từ chối xử lý';

        return $this->redirectWithFlash(
            '/admin/reports/' . $reportId,
            'success',
            'Báo cáo #' . $reportId . ' ' . $label . '. Người báo cáo nhận được thông báo kết quả.'
        );
    }

    /** GET /admin/reports/export */
    public function export(Request $request): Response
    {
        $rows = Report::adminQueuePage('other_reports_same_target DESC, created_at', AdminGrid::EXPORT_LIMIT, 0);

        return AdminGrid::csvResponse('bao-cao-dang-mo.csv', [
            'ID', 'Trạng thái', 'Đối tượng', 'Lý do', 'Gửi lúc', 'Chờ (giờ)', 'Người báo cáo',
            'Bài đăng', 'Người bị báo cáo', 'Mô tả', 'Báo cáo cùng đối tượng',
        ], array_map(static fn (array $row): array => [
            $row['report_id'],
            Report::STATUS_LABELS[$row['status']] ?? $row['status'],
            Report::TARGET_LABELS[$row['target_type']] ?? $row['target_type'],
            Report::REASON_LABELS[$row['reason']] ?? $row['reason'],
            $row['created_at'],
            $row['waiting_hours'],
            $row['reporter_name'],
            $row['product_title'],
            $row['reported_user_name'],
            $row['description_preview'],
            $row['other_reports_same_target'],
        ], $rows));
    }
}
