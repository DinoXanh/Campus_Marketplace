<?php

namespace App\Controllers\Reports;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Report;
use App\Services\PaginationService;

/**
 * GET /my/reports - "Báo cáo của tôi": mọi báo cáo người đang đăng nhập đã gửi kèm tiến độ xử lý.
 *
 * Trang này chỉ ĐỌC bảng reports; trạng thái do admin đổi qua sp_admin_start_review_report và
 * sp_admin_resolve_report, còn kết quả gửi cho người báo cáo bằng thông báo REPORT_RESULT trong
 * trg_reports_au. Bộ lọc theo trạng thái khớp đúng bốn giá trị ENUM, giá trị lạ hiểu là "không lọc".
 */
final class MyReportController extends Controller
{
    private const PER_PAGE = 10;

    public function index(Request $request): Response
    {
        $userId = (int) Auth::id();
        $status = strtoupper($request->str('status'));

        if (!in_array($status, Report::STATUSES, true)) {
            $status = '';
        }

        $query = $request->queryAll();

        if ($status === '') {
            unset($query['status']);
        } else {
            $query['status'] = $status;
        }

        $total = Report::countForReporter($userId, $status);
        $page = PaginationService::clampPage(max(1, $request->int('page')), $total, self::PER_PAGE);

        return $this->view('reports/mine', [
            'title' => 'Báo cáo của tôi',
            'items' => Report::forReporter($userId, self::PER_PAGE, ($page - 1) * self::PER_PAGE, $status),
            'total' => $total,
            'statusCounts' => Report::statusCounts($userId),
            'currentStatus' => $status,
            'pagination' => PaginationService::make(
                $total,
                self::PER_PAGE,
                $page,
                '/my/reports',
                $query
            ),
        ]);
    }
}
