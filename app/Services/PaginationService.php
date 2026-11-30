<?php

namespace App\Services;

/**
 * Tính toán phân trang cho mọi danh sách; view chỉ việc render mảng trả về.
 */
final class PaginationService
{
    public const ELLIPSIS = '…';

    /**
     * Giới hạn trang yêu cầu theo số trang thực có, phải gọi TRƯỚC khi tính OFFSET.
     *
     * Nếu chỉ chỉnh ở make() thì phần hiển thị đã đúng nhưng LIMIT/OFFSET vẫn gửi lên DB với
     * giá trị khổng lồ, MySQL phải quét bỏ qua toàn bộ dòng cho một trang trống.
     */
    public static function clampPage(int $page, int $total, int $perPage): int
    {
        $lastPage = max(1, (int) ceil(max(0, $total) / max(1, $perPage)));

        return min(max(1, $page), $lastPage);
    }

    /**
     * @param array<string, mixed> $query Các tham số GET hiện tại (sẽ được ghi đè "page")
     * @return array<string, mixed> Dữ liệu cho partials/pagination.php
     */
    public static function make(int $total, int $perPage, int $currentPage, string $path, array $query = [], int $span = 2): array
    {
        $perPage = max(1, $perPage);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = self::clampPage($currentPage, $total, $perPage);

        return [
            'path' => $path,
            'query' => $query,
            'total' => $total,
            'perPage' => $perPage,
            'currentPage' => $currentPage,
            'lastPage' => $lastPage,
            'from' => $total === 0 ? 0 : ($currentPage - 1) * $perPage + 1,
            'to' => min($total, $currentPage * $perPage),
            'pages' => self::window($currentPage, $lastPage, $span),
            'hasPrevious' => $currentPage > 1,
            'hasNext' => $currentPage < $lastPage,
        ];
    }

    /**
     * Cửa sổ trang: luôn có trang đầu/cuối, các trang quanh trang hiện tại, chỗ trống là dấu "…".
     *
     * @return array<int, int|string>
     */
    public static function window(int $current, int $last, int $span = 2): array
    {
        if ($last <= 1) {
            return [1];
        }

        $pages = [];
        $start = max(1, $current - $span);
        $end = min($last, $current + $span);

        for ($page = 1; $page <= $last; $page++) {
            $isEdge = $page === 1 || $page === $last;
            $inWindow = $page >= $start && $page <= $end;

            if (!$isEdge && !$inWindow) {
                continue;
            }

            if ($pages !== []) {
                $previous = end($pages);

                if (is_int($previous) && $page - $previous > 1) {
                    $pages[] = self::ELLIPSIS;
                }
            }

            $pages[] = $page;
        }

        return $pages;
    }

    /** URL trang thứ $page, giữ nguyên bộ lọc hiện tại. */
    public static function pageUrl(string $path, int $page, array $query = []): string
    {
        if ($page === 1) {
            unset($query['page']);
        } else {
            $query['page'] = $page;
        }

        return url($path) . ($query === [] ? '' : '?' . http_build_query($query));
    }
}
