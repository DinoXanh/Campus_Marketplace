<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Models\AdminStats;

/**
 * Trang tổng quan /admin.
 *
 * Mọi con số đều đọc từ view do DB định nghĩa (v_admin_dashboard, v_admin_daily_stats,
 * v_pending_refunds) nên không thể lệch với nghiệp vụ; riêng "hôm nay / tháng này" phải đếm
 * thẳng trên transactions vì view chỉ có số lũy kế.
 */
final class DashboardController extends AdminController
{
    public function index(Request $request): Response
    {
        $days = max(5, min(30, $request->int('days', 14)));

        return $this->adminView('admin/dashboard', [
            'pageTitle' => 'Tổng quan quản trị',
            'snapshot' => AdminStats::snapshot(),
            'windows' => AdminStats::transactionWindows(),
            'days' => $days,
            'series' => AdminStats::dailySeries($days),
        ]);
    }
}
