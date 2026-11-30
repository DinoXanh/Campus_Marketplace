<?php

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

/**
 * Tiện ích dùng chung cho các bảng dữ liệu admin: sắp xếp, phân trang, xuất CSV.
 *
 * Tên cột sắp xếp luôn được đối chiếu với danh sách trắng của từng trang trước khi ghép vào SQL,
 * nên người dùng không thể truyền ORDER BY tùy ý.
 */
final class AdminGrid
{
    public const DEFAULT_PER_PAGE = 25;

    /** Số dòng tối đa một lần xuất CSV (đề phòng bộ nhớ và bảng hàng chục nghìn dòng). */
    public const EXPORT_LIMIT = 5000;

    /** @param array<string, string> $allowed map 'giá trị sort' => 'cột ORDER BY' */
    public function __construct(private array $allowed, private string $fallback, private string $defaultDir = 'desc')
    {
    }

    /**
     * Đọc ?sort=&dir= và chuẩn hóa. Trả về [khóa sort, hướng 'asc'|'desc'].
     *
     * @return array{0: string, 1: string}
     */
    public function sorting(Request $request): array
    {
        $sort = (string) $request->query('sort', '');

        if (!isset($this->allowed[$sort])) {
            return [$this->fallback, $this->defaultDir];
        }

        $dir = strtolower((string) $request->query('dir', '')) === 'asc' ? 'asc' : 'desc';

        return [$sort, $dir];
    }

    /**
     * Biểu thức ORDER BY an toàn (không kèm chữ "ORDER BY"), luôn có một khóa phụ để phân trang ổn định.
     * Model nhận biểu thức thô rồi tự thêm "ORDER BY" trước khi ghép SQL.
     */
    public function orderBy(Request $request, string $tieBreak = ''): string
    {
        [$sort, $dir] = $this->sorting($request);

        return $this->allowed[$sort] . ' ' . strtoupper($dir) . ($tieBreak !== '' ? ', ' . $tieBreak : '');
    }

    /**
     * URL bấm lại để đổi hướng sắp xếp của một cột, giữ nguyên bộ lọc hiện tại.
     *
     * @param array<string, mixed> $query
     */
    public function sortUrl(string $path, array $query, string $key, string $currentSort, string $currentDir): string
    {
        $query['sort'] = $key;
        $query['dir'] = ($currentSort === $key && $currentDir === 'desc') ? 'asc' : 'desc';
        unset($query['page']);

        return url($path) . '?' . http_build_query($query);
    }

    public function perPage(Request $request, int $default = self::DEFAULT_PER_PAGE): int
    {
        $value = (int) $request->query('per_page', $default);

        return max(10, min(100, $value));
    }

    /**
     * Tạo thân CSV (BOM UTF-8 để Excel mở đúng tiếng Việt).
     *
     * @param array<int, string> $headers
     * @param array<int, array<int, mixed>> $rows
     */
    public static function csv(array $headers, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            return '';
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $headers);

        foreach ($rows as $row) {
            fputcsv($handle, array_map(static fn ($value): string => (string) (is_scalar($value) ? $value : ''), $row));
        }

        rewind($handle);
        $body = (string) stream_get_contents($handle);
        fclose($handle);

        return $body;
    }

    /** @param array<int, string> $headers @param array<int, array<int, mixed>> $rows */
    public static function csvResponse(string $filename, array $headers, array $rows): Response
    {
        return Response::make(self::csv($headers, $rows), 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /** Đếm số dòng của một câu SELECT (dùng cho hàng đợi và bảng không có COUNT sẵn). */
    public static function count(string $fromAndWhere, array $bindings = []): int
    {
        return (int) Database::scalar('SELECT COUNT(*) AS c ' . $fromAndWhere, $bindings);
    }
}
