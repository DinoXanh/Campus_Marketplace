<?php

namespace App\Models;

use App\Core\Database;
use App\Services\SearchFilters;

/**
 * Bài đăng sản phẩm.
 *
 * Mọi thao tác nghiệp vụ (đăng bài, đổi trạng thái, gia hạn, xóa, đổi ảnh chính, xóa ảnh) đi qua
 * sp_* để transaction và trigger trong DB giữ đúng vai trò. Chỉ hai chỗ dùng câu lệnh chuẩn bị sẵn:
 *  - UPDATE sản phẩm khi sửa bài, vì database không có sp_update_product;
 *  - INSERT product_images khi thêm ảnh cho bài đã đăng, vì sp_post_product chỉ nhận ảnh lúc tạo bài.
 * Ở cả hai chỗ, trg_products_bu và trg_images_bi vẫn kiểm tra sở hữu, giới hạn ảnh, chuyển trạng thái,
 * nên không thể đi đường tắt.
 */
final class Product
{
    /** Trạng thái hiển thị trên tab "Bài đăng của tôi" — khớp đúng ENUM status trong schema. */
    public const STATUSES = ['SELLING', 'RESERVED', 'SOLD', 'HIDDEN', 'EXPIRED'];

    /** @var array<string, string> Nhãn tiếng Việt cho từng trạng thái. */
    public const STATUS_LABELS = [
        'SELLING' => 'Đang bán',
        'RESERVED' => 'Đang giữ chỗ',
        'SOLD' => 'Đã bán',
        'HIDDEN' => 'Đang ẩn',
        'EXPIRED' => 'Hết hạn',
    ];

    /** @var array<string, string> Nhãn tiếng Việt cho ENUM item_condition. */
    public const CONDITION_LABELS = [
        'NEW' => 'Mới 100%',
        'LIKE_NEW' => 'Like new',
        'GOOD' => 'Còn tốt',
        'FAIR' => 'Bình thường',
        'POOR' => 'Cần sửa chữa',
    ];

    /**
     * Đăng bài qua sp_post_product. Thủ tục tự mở transaction, tự điền hạn hiển thị theo
     * system_settings.product_ttl_days và tự INSERT ảnh từ mảng JSON p_images.
     *
     * @param array<string, mixed>            $data   title, description, price, item_condition, is_negotiable,
     *                                                 category_id, location_text, latitude, longitude
     * @param array<int, array<string, mixed>> $images mỗi ảnh: url, mime, size, width, height, primary
     */
    public static function post(int $sellerId, array $data, array $images): int
    {
        // trg_images_bi bắt buộc ảnh được INSERT đầu tiên là ảnh chính (count = 0), nên không được
        // đánh dấu primary cho ảnh khác vị trí 0; ảnh chính thật sẽ chọn bằng sp_set_primary_image sau.
        $imageRows = array_map(static fn (array $image): array => [
            'url' => (string) $image['url'],
            'mime' => (string) $image['mime'],
            'size' => (int) $image['size'],
            'width' => (int) $image['width'],
            'height' => (int) $image['height'],
            'primary' => false,
        ], $images);

        return (int) Database::callWithOut(
            'sp_post_product',
            [
                $sellerId,
                (int) $data['category_id'],
                (string) $data['title'],
                (string) ($data['description'] ?? ''),
                (int) $data['price'],
                (string) $data['item_condition'],
                (int) $data['is_negotiable'],
                ($data['location_text'] ?? '') === '' ? null : (string) $data['location_text'],
                $data['latitude'] === null ? null : (float) $data['latitude'],
                $data['longitude'] === null ? null : (float) $data['longitude'],
                '{}',
                json_encode(array_values($imageRows), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                Database::OUT,
            ]
        );
    }

    /**
     * Bài đăng của một người bán, gồm cả HIDDEN/SOLD/EXPIRED nên không dùng v_product_listing
     * (view đó chỉ giữ bài công khai đang bán).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function owned(int $sellerId, string $status, int $limit, int $offset): array
    {
        [$where, $bindings] = self::ownedWhere($sellerId, $status);
        $bindings[] = $limit;
        $bindings[] = $offset;

        return Database::fetchAll(
            'SELECT p.product_id, p.title, p.price, p.is_negotiable, p.item_condition, p.status,
                    p.hidden_by_admin, p.admin_hidden_reason, p.thumbnail_url, p.location_text,
                    p.view_count, p.favorite_count, p.expires_at, p.created_at, p.updated_at,
                    c.full_path AS category_path,
                    (SELECT COUNT(*) FROM product_images i WHERE i.product_id = p.product_id) AS image_count
               FROM products p
               LEFT JOIN v_category_tree c ON c.category_id = p.category_id
               ' . $where . '
              ORDER BY p.created_at DESC, p.product_id DESC
              LIMIT ? OFFSET ?',
            $bindings
        );
    }

    public static function ownedCount(int $sellerId, string $status): int
    {
        [$where, $bindings] = self::ownedWhere($sellerId, $status);

        return (int) Database::scalar(
            'SELECT COUNT(*)
               FROM products p
               ' . $where,
            $bindings
        );
    }

    /** Đếm theo từng trạng thái để hiển thị số trên tab. @return array<string, int> */
    public static function ownedStatusCounts(int $sellerId): array
    {
        $rows = Database::fetchAll(
            'SELECT status, COUNT(*) AS total
               FROM products
              WHERE seller_id = ? AND deleted_at IS NULL
              GROUP BY status',
            [$sellerId]
        );

        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        $counts['ALL'] = array_sum($counts);

        return $counts;
    }

    /**
     * @return array{0: string, 1: array<int, mixed>}
     */
    private static function ownedWhere(int $sellerId, string $status): array
    {
        $where = 'WHERE p.seller_id = ? AND p.deleted_at IS NULL';
        $bindings = [$sellerId];

        if ($status !== '' && in_array($status, self::STATUSES, true)) {
            $where .= ' AND p.status = ?';
            $bindings[] = $status;
        }

        return [$where, $bindings];
    }

    /** Bài đăng còn chưa xóa mềm, kèm cả thông tin chủ sở hữu để Controller so sánh. */
    public static function find(int $productId): ?array
    {
        return Database::fetch(
            'SELECT product_id, seller_id, category_id, title, description, price, is_negotiable,
                    item_condition, status, hidden_by_admin, admin_hidden_reason, location_text,
                    latitude, longitude, thumbnail_url, view_count, favorite_count, expires_at,
                    sold_at, created_at, updated_at
               FROM products
              WHERE product_id = ? AND deleted_at IS NULL',
            [$productId]
        );
    }

    /**
     * Bài đăng không còn giao dịch được với người lạ: admin ẩn, trạng thái không phải SELLING
     * (đã bán / đang giữ / từ chối), hoặc đã quá expires_at.
     *
     * Dùng chung cho trang chi tiết và route mở hộp thư để hai nơi không diễn giải lệch nhau;
     * chủ bài và admin vẫn xem nên người gọi tự bỏ qua điều kiện này.
     */
    public static function isUnavailable(array $product): bool
    {
        if ((int) ($product['hidden_by_admin'] ?? 0) === 1 || (string) ($product['status'] ?? '') !== 'SELLING') {
            return true;
        }

        $expiresAt = $product['expires_at'] ?? null;

        return $expiresAt !== null && strtotime((string) $expiresAt) <= time();
    }

    /**
     * Bài đăng thuộc về một người bán cụ thể. Trả về null khi bài không thuộc về người này
     * (Controller phân biệt 403/404 bằng Product::find trước đó).
     *
     * @return array<string, mixed>|null
     */
    public static function findOwned(int $sellerId, int $productId): ?array
    {
        $product = self::find($productId);

        return $product === null || (int) $product['seller_id'] !== $sellerId ? null : $product;
    }

    /**
     * Sửa bài. Chỉ cập nhật đúng các cột được phép; trg_products_bu vẫn chặn đổi chủ,
     * chặn đổi giá khi đang RESERVED và kiểm tra danh mục còn bật.
     *
     * @param array<string, mixed> $fields
     */
    public static function update(int $productId, array $fields): void
    {
        $allowed = [
            'category_id', 'title', 'description', 'price', 'is_negotiable',
            'item_condition', 'location_text', 'latitude', 'longitude',
        ];

        $sets = [];
        $bindings = [];

        foreach ($allowed as $column) {
            if (!array_key_exists($column, $fields)) {
                continue;
            }

            $sets[] = $column . ' = ?';
            $value = $fields[$column];
            $bindings[] = is_bool($value) ? (int) $value : $value;
        }

        if ($sets === []) {
            return;
        }

        $bindings[] = $productId;

        Database::execute('UPDATE products SET ' . implode(', ', $sets) . ' WHERE product_id = ?', $bindings);
    }

    /** Ẩn / hiện lại / đánh dấu đã bán... qua sp_set_product_status (thủ tục tự kiểm tra chủ bài). */
    public static function setStatus(int $userId, int $productId, string $status): void
    {
        Database::call('sp_set_product_status', [$userId, $productId, $status]);
    }

    /** Gia hạn: EXPIRED/HIDDEN quay về SELLING và nhận hạn mới theo product_ttl_days. */
    public static function renew(int $userId, int $productId): string
    {
        return (string) Database::callWithOut('sp_renew_product', [$userId, $productId, Database::OUT]);
    }

    /** Xóa mềm qua sp_delete_product; thủ tục tự hủy yêu cầu mua đang chờ và ghi log nếu là admin. */
    public static function delete(int $userId, int $productId): void
    {
        Database::call('sp_delete_product', [$userId, $productId]);
    }

    /**
     * Giao dịch còn hiệu lực (chờ xác nhận / đã xác nhận / đang giao) của bài đăng.
     * Dùng để báo trước khi người bán sửa giá hoặc nội dung chính.
     */
    public static function activeTransactionCount(int $productId): int
    {
        return (int) Database::scalar(
            "SELECT COUNT(*) FROM transactions
              WHERE product_id = ? AND status IN ('PENDING', 'CONFIRMED', 'IN_PROGRESS')",
            [$productId]
        );
    }

    /** Số ảnh đang lưu trong DB của một bài đăng, để đối chiếu giới hạn max_images_per_product. */
    public static function imageCount(int $productId): int
    {
        return (int) Database::scalar('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$productId]);
    }

    /**
     * Danh sách công khai (chỉ bài SELLING chưa xóa chưa hết hạn — do view lọc sẵn).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function publicList(int $limit, int $offset): array
    {
        return Database::fetchAll(
            'SELECT product_id, title, price, is_negotiable, item_condition, status, thumbnail_url,
                    location_text, view_count, favorite_count, created_at, expires_at, category_path,
                    seller_id, seller_name, seller_avatar, seller_rating, seller_rating_count
               FROM v_product_listing
              ORDER BY created_at DESC, product_id DESC
              LIMIT ? OFFSET ?',
            [$limit, $offset]
        );
    }

    /** Số bài đang bán công khai (view đã lọc bài ẩn, đã bán và hết hạn). */
    public static function sellingCount(): int
    {
        return (int) Database::scalar('SELECT COUNT(*) FROM v_product_listing');
    }

    public static function publicCount(): int
    {
        return self::sellingCount();
    }

    /** Một bài đăng công khai để hiển thị card; null khi bài bị ẩn/xóa/hết hạn. */
    public static function publicItem(int $productId): ?array
    {
        return Database::fetch('SELECT * FROM v_product_listing WHERE product_id = ?', [$productId]);
    }

    /**
     * Bài đăng chi tiết (v_product_detail trả cả bài đang ẩn/đã bán, Controller tự quyết
     * ai được xem). Null khi bài đã xóa mềm hoặc không tồn tại.
     *
     * @return array<string, mixed>|null
     */
    public static function detail(int $productId): ?array
    {
        return Database::fetch('SELECT * FROM v_product_detail WHERE product_id = ?', [$productId]);
    }

    /**
     * Tìm kiếm + lọc + sắp xếp + phân trang qua sp_search_products.
     *
     * Thủ tục trả total_count (COUNT(*) OVER ()) trên mọi dòng nên không cần truy vấn COUNT riêng;
     * không có dòng nào nghĩa là 0 kết quả.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function search(SearchFilters $filters): array
    {
        $rows = self::callSearch(
            $filters->keyword() === '' ? null : $filters->keyword(),
            $filters->categoryId() > 0 ? $filters->categoryId() : null,
            $filters->minPrice(),
            $filters->maxPrice(),
            $filters->conditions() === [] ? null : implode(',', $filters->conditions()),
            $filters->statuses(),
            $filters->latitude(),
            $filters->longitude(),
            $filters->radiusKm(),
            $filters->sellerId() > 0 ? $filters->sellerId() : null,
            $filters->procedureSort(),
            $filters->perPage(),
            $filters->offset()
        );

        return ['items' => $rows, 'total' => $rows === [] ? 0 : (int) $rows[0]['total_count']];
    }

    /**
     * Bài mới đăng cho trang chủ, lấy từ v_product_listing (view đã lọc bài ẩn, đã bán, hết hạn
     * và giữ đủ cột cho card: thương lượng, lượt xem, đường dẫn danh mục).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function newFromListing(int $limit): array
    {
        return Database::fetchAll(
            'SELECT product_id, title, price, is_negotiable, item_condition, status, thumbnail_url,
                    location_text, view_count, favorite_count, created_at, expires_at, category_path,
                    seller_id, seller_name, seller_avatar, seller_rating, seller_rating_count
               FROM v_product_listing
              ORDER BY created_at DESC, product_id DESC
              LIMIT ?',
            [$limit]
        );
    }

    /**
     * Bài được xem nhiều cho trang chủ; chỉ lấy bài đã có lượt xem để mục này không trống.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function mostViewed(int $limit): array
    {
        return Database::fetchAll(
            'SELECT product_id, title, price, is_negotiable, item_condition, status, thumbnail_url,
                    location_text, view_count, favorite_count, created_at, expires_at, category_path,
                    seller_id, seller_name, seller_avatar, seller_rating, seller_rating_count
               FROM v_product_listing
              WHERE view_count > 0
              ORDER BY view_count DESC, favorite_count DESC, created_at DESC
              LIMIT ?',
            [$limit]
        );
    }

    /**
     * Bài đang bán của một người bán (trang hồ sơ), dùng đúng bộ lọc mặc định như trang tìm kiếm.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function bySeller(int $sellerId, int $limit): array
    {
        return self::callSearch(null, null, null, null, null, 'SELLING', null, null, null, $sellerId, 'new', $limit, 0);
    }

    /**
     * Bài liên quan cùng danh mục trên trang chi tiết; bài hiện xem bị loại vì sp_search_products
     * trả theo cả nhánh danh mục nên lọc lại ở tầng app.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function related(int $categoryId, int $excludeProductId, int $limit): array
    {
        $rows = self::callSearch(null, $categoryId, null, null, null, 'SELLING', null, null, null, null, 'new', $limit + 1, 0);
        $related = [];

        foreach ($rows as $row) {
            if ((int) $row['product_id'] === $excludeProductId || count($related) >= $limit) {
                continue;
            }

            $related[] = $row;
        }

        return $related;
    }

    /**
     * Gọi sp_search_products với đúng thứ tự 13 tham số và chuẩn hóa tên cột cho card
     * (thủ tục trả category_name, card và view dùng category_path).
     *
     * @return array<int, array<string, mixed>>
     */
    private static function callSearch(
        ?string $keyword,
        ?int $categoryId,
        ?int $minPrice,
        ?int $maxPrice,
        ?string $conditions,
        string $statuses,
        ?float $latitude,
        ?float $longitude,
        ?float $radiusKm,
        ?int $sellerId,
        string $sort,
        int $limit,
        int $offset
    ): array {
        $rows = Database::fetchAll(
            'CALL sp_search_products(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $keyword,
                $categoryId,
                $minPrice,
                $maxPrice,
                $conditions,
                $statuses,
                $latitude,
                $longitude,
                $radiusKm,
                $sellerId,
                $sort,
                $limit,
                $offset,
            ]
        );

        foreach ($rows as $index => $row) {
            $rows[$index]['category_path'] = (string) $row['category_name'];
        }

        return $rows;
    }

    // -----------------------------------------------------------------
    // Khu vực quản trị (Giai đoạn 7)
    // -----------------------------------------------------------------

    /** Lọc thêm ngoài ENUM status: bài do admin ẩn và bài đã xóa mềm. */
    public const ADMIN_FLAGS = ['ADMIN_HIDDEN', 'DELETED'];

    /**
     * Danh sách bài đăng cho /admin/products — thấy cả bài ẩn và bài xóa mềm, nên không dùng
     * v_product_listing (view đó chỉ giữ bài SELLING công khai).
     *
     * @param array<string, mixed> $filters q, status, flag, category, seller
     * @return array<int, array<string, mixed>>
     */
    public static function adminPage(array $filters, string $orderBy, int $limit, int $offset): array
    {
        [$where, $bindings] = self::adminWhere($filters);
        $bindings[] = $limit;
        $bindings[] = $offset;

        return Database::fetchAll(
            'SELECT p.product_id, p.title, p.price, p.is_negotiable, p.item_condition, p.status,
                    p.hidden_by_admin, p.admin_hidden_reason, p.thumbnail_url, p.location_text,
                    p.view_count, p.favorite_count, p.expires_at, p.sold_at, p.created_at, p.deleted_at,
                    p.category_id, p.seller_id, ct.full_path AS category_path,
                    u.full_name AS seller_name, u.email AS seller_email, u.status AS seller_status,
                    (SELECT COUNT(*) FROM reports r WHERE r.product_id = p.product_id) AS report_count,
                    (SELECT COUNT(*) FROM product_images i WHERE i.product_id = p.product_id) AS image_count
               FROM products p
               LEFT JOIN v_category_tree ct ON ct.category_id = p.category_id
               LEFT JOIN users u ON u.user_id = p.seller_id
               ' . $where . '
              ORDER BY ' . $orderBy . '
              LIMIT ? OFFSET ?',
            $bindings
        );
    }

    /** @param array<string, mixed> $filters */
    public static function adminCount(array $filters): int
    {
        [$where, $bindings] = self::adminWhere($filters);

        return (int) Database::scalar(
            'SELECT COUNT(*)
               FROM products p
               LEFT JOIN users u ON u.user_id = p.seller_id
               ' . $where,
            $bindings
        );
    }

    /**
     * Khóa/mở bài đăng qua sp_admin_hide_product / sp_admin_unhide_product.
     *
     * Khi ẩn, thủ tục tự hủy các giao dịch chờ của bài, gửi thông báo PRODUCT_UPDATE cho người bán
     * và ghi admin_logs; khi bỏ ẩn thì bài trở lại SELLING. Lý do bắt buộc (VARCHAR 255).
     */
    public static function adminHide(int $adminId, int $productId, string $reason, ?int $reportId = null): void
    {
        Database::call('sp_admin_hide_product', [$adminId, $productId, $reason, $reportId]);
    }

    public static function adminUnhide(int $adminId, int $productId): void
    {
        Database::call('sp_admin_unhide_product', [$adminId, $productId]);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<int, mixed>}
     */
    private static function adminWhere(array $filters): array
    {
        // Mặc định giấu bài đã xóa mềm; chỉ flag=DELETED mới liệt kê lại
        $where = 'WHERE p.deleted_at IS NULL';
        $bindings = [];

        $keyword = trim((string) ($filters['q'] ?? ''));

        if ($keyword !== '') {
            $where .= ' AND (p.title LIKE ? OR p.description LIKE ? OR u.email LIKE ?)';
            $like = '%' . $keyword . '%';
            $bindings[] = $like;
            $bindings[] = $like;
            $bindings[] = $like;
        }

        if (in_array($filters['status'] ?? '', self::STATUSES, true)) {
            $where .= ' AND p.status = ?';
            $bindings[] = (string) $filters['status'];
        }

        $flag = (string) ($filters['flag'] ?? '');

        if ($flag === 'ADMIN_HIDDEN') {
            $where .= ' AND p.hidden_by_admin = 1';
        } elseif ($flag === 'DELETED') {
            $where = str_replace('p.deleted_at IS NULL', 'p.deleted_at IS NOT NULL', $where);
        }

        $categoryId = (int) ($filters['category'] ?? 0);

        if ($categoryId > 0) {
            // Trigger chặn danh mục quá 3 cấp nên gộp tĩnh 3 cấp là đủ; viết bằng subquery để cả
            // adminPage lẫn adminCount dùng được dù câu đếm không join v_category_tree.
            $where .= ' AND p.category_id IN (
                            SELECT category_id FROM categories WHERE category_id = ?
                            UNION
                            SELECT c2.category_id FROM categories c2 WHERE c2.parent_id = ?
                            UNION
                            SELECT c3.category_id FROM categories c3
                              JOIN categories c2 ON c2.category_id = c3.parent_id
                             WHERE c2.parent_id = ?
                        )';
            $bindings[] = $categoryId;
            $bindings[] = $categoryId;
            $bindings[] = $categoryId;
        }

        $sellerId = (int) ($filters['seller'] ?? 0);

        if ($sellerId > 0) {
            $where .= ' AND p.seller_id = ?';
            $bindings[] = $sellerId;
        }

        return [$where, $bindings];
    }
}
