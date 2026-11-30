<?php

namespace App\Models;

use App\Core\Database;

/**
 * Số liệu cho dashboard admin. Chỉ đọc: mọi con số lấy từ view do DB định nghĩa
 * (v_admin_dashboard, v_admin_daily_stats, v_pending_refunds) nên không trùng với nghiệp vụ.
 */
final class AdminStats
{
    /** @return array<string, mixed> Một dòng của v_admin_dashboard */
    public static function snapshot(): array
    {
        return Database::fetch('SELECT * FROM v_admin_dashboard') ?? [];
    }

    /**
     * Giao dịch mới theo mốc thời gian, tính thẳng trên bảng transactions.
     * v_admin_dashboard không có cột "hôm nay/tháng này" nên phải tự đếm.
     *
     * @return array<string, int>
     */
    public static function transactionWindows(): array
    {
        $row = Database::fetch(
            "SELECT
                (SELECT COUNT(*) FROM transactions WHERE requested_at >= CURDATE()) AS today_count,
                (SELECT IFNULL(SUM(agreed_price), 0) FROM transactions
                  WHERE status = 'COMPLETED' AND completed_at >= CURDATE()) AS today_gmv,
                (SELECT COUNT(*) FROM transactions
                  WHERE requested_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) AS month_count,
                (SELECT IFNULL(SUM(agreed_price), 0) FROM transactions
                  WHERE status = 'COMPLETED'
                    AND completed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) AS month_gmv,
                (SELECT COUNT(*) FROM users WHERE created_at >= CURDATE()) AS users_today,
                (SELECT COUNT(*) FROM products WHERE created_at >= CURDATE()) AS products_today"
        ) ?? [];

        return [
            'today_count' => (int) ($row['today_count'] ?? 0),
            'today_gmv' => (string) ($row['today_gmv'] ?? '0'),
            'month_count' => (int) ($row['month_count'] ?? 0),
            'month_gmv' => (string) ($row['month_gmv'] ?? '0'),
            'users_today' => (int) ($row['users_today'] ?? 0),
            'products_today' => (int) ($row['products_today'] ?? 0),
        ];
    }

    /**
     * Chuỗi ngày gần nhất cho biểu đồ cột, đã lấp đầy ngày không có giao dịch để trục không bị lệch.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function dailySeries(int $days = 14): array
    {
        $days = max(5, min(30, $days));
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

        $rows = Database::fetchAll(
            'SELECT stat_date, completed_count, gmv FROM v_admin_daily_stats WHERE stat_date >= ? ORDER BY stat_date',
            [$from]
        );

        $indexed = [];

        foreach ($rows as $row) {
            $indexed[(string) $row['stat_date']] = $row;
        }

        $series = [];

        for ($index = 0; $index < $days; $index++) {
            $date = date('Y-m-d', strtotime($from . ' +' . $index . ' days'));
            $row = $indexed[$date] ?? null;

            $series[] = [
                'date' => $date,
                'count' => (int) ($row['completed_count'] ?? 0),
                'gmv' => (string) ($row['gmv'] ?? '0'),
            ];
        }

        return $series;
    }
}
