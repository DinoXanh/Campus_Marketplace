<?php

declare(strict_types=1);

/**
 * Seed dữ liệu khám phá sản phẩm cho Giai đoạn 3 (kiểm thử hiệu năng và bộ lọc).
 *
 * Mọi ghi đều đi qua thủ tục sp_* như luồng thật:
 *   sp_post_product      tạo bài + ảnh (tự đặt expires_at theo product_ttl_days)
 *   sp_set_product_status đổi trạng thái SOLD/HIDDEN/EXPIRED để chứng minh danh sách mặc định loại chúng
 *   sp_record_view       tích lượt xem cho mục "Được xem nhiều"
 *   sp_toggle_favorite   tạo số liệu cho sắp xếp "Được yêu thích nhiều"
 *
 * Bài do script tạo được đánh dấu "seed":"p3" trong cột attributes nên chạy lại không sinh trùng,
 * muốn tạo thêm thì tăng --count.
 *
 * Cách chạy: C:/xampp/php/php.exe scripts/seed_discovery.php --count=240
 */

use App\Core\Database;
use App\Core\Env;

define('BASE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', BASE_PATH . '/public');

require BASE_PATH . '/app/Core/autoloader.php';
require_once BASE_PATH . '/app/Core/helpers.php';

Env::load(BASE_PATH . '/.env');
date_default_timezone_set((string) config('app.timezone', 'Asia/Ho_Chi_Minh'));

$options = getopt('', ['count::', 'views::', 'favorites::']);
$target = max(0, (int) ($options['count'] ?? 240));
$viewCalls = max(0, (int) ($options['views'] ?? 600));
$favoriteCalls = max(0, (int) ($options['favorites'] ?? 120));

// Số cố định để hai lần chạy sinh dữ liệu giống nhau
mt_srand(20261123);

$seeded = Database::fetchAll(
    "SELECT product_id, seller_id FROM products
      WHERE deleted_at IS NULL AND JSON_UNQUOTE(JSON_EXTRACT(attributes, '$.seed')) = 'p3'"
);

$toCreate = max(0, $target - count($seeded));
// Khi số bài đã đủ, vẫn cho phép chạy riêng phần lượt xem / yêu thích nếu truyền --views hoặc --favorites
$passesOnly = $toCreate === 0 && (isset($options['views']) || isset($options['favorites']));

if ($toCreate === 0 && !$passesOnly) {
    fwrite(STDOUT, 'Đã có ' . count($seeded) . " bài seed (target {$target}), không tạo thêm. Tăng --count nếu cần.\n");

    return;
}

/**
 * Người bán thật trong dữ liệu demo: ACTIVE + đã xác thực email, vì sp_post_product gọi
 * sp_as_user và trigger trg_products_bi chặn tài khoản chưa kích hoạt.
 */
$sellers = array_map(
    static fn (array $row): int => (int) $row['user_id'],
    Database::fetchAll(
        "SELECT user_id FROM users
          WHERE status = 'ACTIVE' AND role = 'STUDENT' AND email_verified_at IS NOT NULL
          ORDER BY user_id LIMIT 6"
    )
);

if ($sellers === []) {
    throw new RuntimeException('Không tìm thấy người bán ACTIVE đã xác thực email để seed.');
}

/** Danh mục lá đang bật: bài đăng gắn vào danh mục con, danh mục cha không có con mới dùng trực tiếp. */
$leafCategories = Database::fetchAll(
    "SELECT c.category_id, c.name, c.slug FROM categories c
      WHERE c.is_active = 1 AND NOT EXISTS (SELECT 1 FROM categories k WHERE k.parent_id = c.category_id)
      ORDER BY c.category_id"
);

$points = Database::fetchAll(
    "SELECT name, latitude, longitude FROM meeting_points WHERE is_active = 1 AND latitude IS NOT NULL"
);

$imagePaths = [];

foreach (Database::fetchAll(
    "SELECT image_url FROM product_images WHERE image_url LIKE 'uploads/products/%' LIMIT 6"
) as $row) {
    if (is_file(PUBLIC_PATH . '/' . (string) $row['image_url'])) {
        $imagePaths[] = (string) $row['image_url'];
    }
}

/**
 * Tên món đồ theo danh mục, có chủ ý chứa từ "Giáo trình" để kiểm thử tìm kiếm không dấu
 * ("giao trinh") và các danh mục khác để kiểm thử lọc + sắp xếp giá.
 */
$catalog = [
    'giao-trinh-dai-cuong' => [
        ['Giáo trình %s', ['Giải tích 1', 'Giải tích 2', 'Đại số tuyến tính', 'Xác suất thống kê', 'Vật lý đại cương', 'Hóa học đại cương', 'Kinh tế vi mô', 'Triết học Mác - Lênin']],
        ['Sách tham khảo %s', ['Toán cao cấp', 'Cơ học kỹ thuật', 'Nguyên lý kế toán', 'Nhập môn lập trình']],
    ],
    'giao-trinh-chuyen-nganh' => [
        ['Giáo trình %s', ['Cấu trúc dữ liệu và giải thuật', 'Hệ quản trị cơ sở dữ liệu', 'Mạng máy tính', 'An toàn thông tin', 'Kỹ thuật nhiệt', 'Sức bền vật liệu', 'Quy hoạch tuyến tính']],
        ['Tài liệu ôn thi %s', ['Chứng chỉ hành nghề y', 'Luật kinh tế', 'Marketing căn bản', 'Tài chính doanh nghiệp']],
    ],
    'sach-ngoai-ngu' => [
        ['Sách %s', ['500 câu hỏi IELTS', 'Cambridge Grammar', 'Minna no Nihongo', 'Hán ngữ 1', 'TOEIC Reading', 'English File Intermediate']],
        ['Từ điển %s', ['Anh - Việt', ' Nhật - Việt', 'Việt - Pháp']],
    ],
    'may-tinh-cam-tay' => [
        ['Máy tính cầm tay %s', ['Casio FX-580VNX', 'Casio FX-880BTG', 'Vinfx Fx-570ES', 'Casio FX-500SH']],
    ],
    'dung-cu-ve-thi-nghiem' => [
        ['%s', ['Bộ vẽ kỹ thuật A3', 'Thước vẽ kỹ thuật', 'Máy tính khoa học kèm bộ compa', 'Bộ thí nghiệm quang học', 'Kính hiển vi soi nổi']],
    ],
    'laptop' => [
        ['Laptop %s', ['Dell Latitude 7490 i5 8Gen', 'Lenovo ThinkPad T480', 'HP EliteBook 840 G5', 'Asus VivoBook X515', 'MacBook Air 2020 i5', 'Fahsa A520 i5']],
    ],
    'dien-thoai-may-tinh-bang' => [
        ['%s', ['Điện thoại iPhone 12 128GB', 'Điện thoại Samsung Galaxy A54', 'Máy tính bảng iPad Gen 9', 'iPad Air 4 kèm bút cảm ứng']],
    ],
    'phu-kien' => [
        ['%s', ['Sạc laptop 65W USB-C', 'Chuột không dây Logitech M185', 'Bàn phím cơ cũ tự chế', 'Đế tản nhiệt laptop', 'Tai nghe Sony chống ồn', 'Pin dự phòng 20000mAh']],
    ],
    'xe-dap' => [
        ['%s', ['Xe đạp địa hình Trigger 26 inch', 'Xe đạp gấp Asada', 'Xe đạp điện NIJIA cũ', 'Xe đạp thể thao Fornix 27.5']],
    ],
    'xe-may' => [
        ['%s', ['Xe máy Honda Wave Alpha 2019', 'Xe máy Yamaha Sirius 110', 'Xe đạp điện DK Bike', 'Xe máy Electric Jaspur']],
    ],
    'do-dung-ca-nhan' => [
        ['%s', ['Balo laptop chống nước', 'Vali kéo 24 inch', 'Đồng hồ Casio dây da', 'Ghế công thái học văn phòng', 'Đèn bàn chống cận', 'Bình giữ nhiệt 1.2L']],
    ],
    'do-dung-sinh-hoat' => [
        ['%s', ['Tủ plastik 3 ngăn', 'Nồi cơm điện Toshiba 1.8L', 'Bếp từ đôi Sunhouse', 'Máy lọc nước mini', 'Quạt đứng Senko', 'Kệ sách gỗ cao su']],
    ],
    'khac' => [
        ['%s', ['Vé xem phim CGV', 'Thẻ gym còn 6 tháng', 'Bộ cờ vua gỗ', 'Đàn guitar Yama F310', 'Máy ảnh Canon 700D']],
    ],
];

/**
 * Giá theo từng nhóm danh mục (VNĐ) để bộ lọc khoảng giá có nhiều mức khác nhau.
 */
$priceBands = [
    'giao-trinh-dai-cuong' => [60000, 250000],
    'giao-trinh-chuyen-nganh' => [80000, 320000],
    'sach-ngoai-ngu' => [50000, 400000],
    'may-tinh-cam-tay' => [150000, 700000],
    'dung-cu-ve-thi-nghiem' => [40000, 900000],
    'laptop' => [5000000, 18000000],
    'dien-thoai-may-tinh-bang' => [2500000, 12000000],
    'phu-kien' => [60000, 1500000],
    'xe-dap' => [800000, 3500000],
    'xe-may' => [12000000, 35000000],
    'do-dung-ca-nhan' => [80000, 2500000],
    'do-dung-sinh-hoat' => [100000, 3000000],
    'khac' => [30000, 4000000],
];

$conditions = array_keys(App\Models\Product::CONDITION_LABELS);
$descriptions = [
    'Còn mới %1$d%%, không viết vẽ bậy, tặng kèm %2$s. Xem và thử trực tiếp tại %3$s.',
    'Đã dùng %1$d học kỳ, %2$s còn nguyên, bán cho bạn nào cần. Giá %3$s.',
    'Mình tốt nghiệp nên thanh lý, tình trạng %1$d/10, có thể thương lượng nhẹ cho bạn lấy nhanh.',
    'Mua về không dùng tới, %2$s đầy đủ, hỗ trợ giao trong khuôn viên trường.',
];
$extras = ['đề cương ôn thi', 'bìa cứng', 'hộp sạc', 'dây đeo', 'phiếu bảo hành', 'sách ghi chú'];

$created = $passesOnly ? array_map(
    static fn (array $row): array => ['product_id' => (int) $row['product_id'], 'seller_id' => (int) $row['seller_id']],
    $seeded
) : [];
$failures = 0;
$made = 0;

fwrite(STDOUT, 'Tạo mới ' . $toCreate . " bài đăng qua sp_post_product...\n");

for ($i = 0; $i < $toCreate; $i++) {
    $category = $leafCategories[$i % count($leafCategories)];
    $slug = (string) $category['slug'];
    $templates = $catalog[$slug] ?? $catalog['khac'];
    [$pattern, $items] = $templates[mt_rand(0, count($templates) - 1)];
    $item = $items[mt_rand(0, count($items) - 1)];
    $title = trim(str_replace('%s', $item, $pattern));

    // Hậu tố số để tiêu đề không trùng nhau nhưng vẫn giữ nguyên từ khóa tìm kiếm
    $title .= ' - lô ' . (string) ($i + 1);

    [$min, $max] = $priceBands[$slug] ?? $priceBands['khac'];
    $step = 5000;
    $price = (int) (round(mt_rand($min, $max) / $step) * $step);
    $condition = $conditions[mt_rand(0, count($conditions) - 1)];
    $point = $points === [] ? null : $points[mt_rand(0, count($points) - 1)];
    $seller = $sellers[mt_rand(0, count($sellers) - 1)];

    $description = sprintf(
        $descriptions[mt_rand(0, count($descriptions) - 1)],
        mt_rand(1, 3),
        $extras[mt_rand(0, count($extras) - 1)],
        $point === null ? 'ký túc xá' : (string) $point['name']
    );

    $images = [];

    if ($imagePaths !== []) {
        foreach (array_slice($imagePaths, 0, mt_rand(1, min(3, count($imagePaths)))) as $index => $path) {
            $images[] = [
                'url' => $path,
                'primary' => $index === 0 ? 'true' : 'false',
                'mime' => 'image/jpeg',
                'size' => mt_rand(60000, 320000),
                'width' => 800,
                'height' => 800,
            ];
        }
    }

    $attributes = json_encode([
        'seed' => 'p3',
        'batch' => (int) floor($i / 12) + 1,
        'note' => 'Du lieu kiem thu Giai doan 3',
    ], JSON_UNESCAPED_UNICODE);

    try {
        $productId = (int) Database::callWithOut('sp_post_product', [
            $seller,
            (int) $category['category_id'],
            $title,
            $description,
            $price,
            $condition,
            mt_rand(0, 1),
            $point === null ? 'Khu ký túc xá' : (string) $point['name'],
            $point === null ? null : (float) $point['latitude'] + mt_rand(-20, 20) / 100000,
            $point === null ? null : (float) $point['longitude'] + mt_rand(-20, 20) / 100000,
            $attributes,
            json_encode($images, JSON_UNESCAPED_SLASHES),
            Database::OUT,
        ]);

        if ($productId > 0) {
            $created[] = ['product_id' => $productId, 'seller_id' => $seller];
            $made++;
        }
    } catch (Throwable $e) {
        $failures++;
        fwrite(STDERR, 'Lo bai ' . ($i + 1) . ': ' . $e->getMessage() . "\n");
    }

    if (($i + 1) % 50 === 0) {
        fwrite(STDOUT, '  đã tạo ' . ($i + 1) . " bài\n");
    }
}

fwrite(STDOUT, 'Đã tạo ' . $made . " bài mới (lỗi: {$failures}).\n");

if ($created === []) {
    return;
}

/**
 * Một phần bài chuyển trạng thái ngoài SELLING để kiểm tra danh sách mặc định không hiện
 * bài ẩn / đã bán / hết hạn. Chế độ chạy lại (--views/--favorites) giữ nguyên trạng thái cũ.
 */
$statusPlan = [];

if (!$passesOnly) {
    foreach ($created as $index => $row) {
        if ($index % 20 === 3) {
            $statusPlan[$row['product_id']] = ['status' => 'SOLD', 'seller' => $row['seller_id']];
        } elseif ($index % 20 === 7) {
            $statusPlan[$row['product_id']] = ['status' => 'HIDDEN', 'seller' => $row['seller_id']];
        } elseif ($index % 20 === 11) {
            $statusPlan[$row['product_id']] = ['status' => 'EXPIRED', 'seller' => $row['seller_id']];
        }
    }
}

foreach ($statusPlan as $productId => $plan) {
    Database::call('sp_set_product_status', [$plan['seller'], $productId, $plan['status']]);
}

fwrite(STDOUT, 'Đổi trạng thái ' . count($statusPlan) . " bài (SOLD/HIDDEN/EXPIRED).\n");

$allIds = array_column($created, 'product_id');
$ownerOf = array_combine(array_column($created, 'product_id'), array_column($created, 'seller_id'));

// sp_record_view tự bỏ qua khi người xem chính là người bán nên lượt xem vẫn tăng đúng thực tế
for ($v = 0; $v < $viewCalls && $allIds !== []; $v++) {
    Database::call('sp_record_view', [
        $sellers[mt_rand(0, count($sellers) - 1)],
        $allIds[mt_rand(0, count($allIds) - 1)],
    ]);
}

for ($f = 0; $f < $favoriteCalls && $allIds !== []; $f++) {
    $productId = $allIds[mt_rand(0, count($allIds) - 1)];
    $fans = array_values(array_filter($sellers, static fn (int $id): bool => $id !== (int) $ownerOf[$productId]));

    if ($fans === []) {
        continue;
    }

    // sp_toggle_favorite chặn tự yêu thích bài của mình, vì vậy chỉ chọn người khác chủ bài
    Database::callWithOut('sp_toggle_favorite', [
        $fans[array_rand($fans)],
        $productId,
        Database::OUT,
    ]);
}

$summary = Database::fetchAll(
    "SELECT status, COUNT(*) total FROM products
      WHERE deleted_at IS NULL AND JSON_UNQUOTE(JSON_EXTRACT(attributes, '$.seed')) = 'p3'
      GROUP BY status"
);

fwrite(STDOUT, "Tổng kết bài seed:\n");

foreach ($summary as $row) {
    fwrite(STDOUT, '  ' . str_pad((string) $row['status'], 9) . ': ' . (int) $row['total'] . "\n");
}

fwrite(STDOUT, 'Ghi ' . $viewCalls . ' lượt xem và ' . $favoriteCalls . " lượt yêu thích.\n");
