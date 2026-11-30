<?php

declare(strict_types=1);

/**
 * Seed dữ liệu demo CÓ ẢNH THẬT cho người mới (Giai đoạn 8).
 *
 * Ảnh không lấy từ mạng: script sinh JPEG bằng GD rồi ghi đúng cấu trúc của UploadService
 * (public/uploads/products/{yyyy}/{mm}/<32 hex>.jpg kèm bản nén <32 hex>_t.jpg, cạnh dài nhất
 * 480px). Nhờ vậy CSP "img-src 'self'" cho phép hiển thị và ProductImage::thumbnailOf() tìm thấy
 * thumbnail thật thay vì tải lại ảnh gốc.
 *
 * Toàn bộ ghi xuống DB đi qua thủ tục: sp_post_product (bài + danh sách ảnh),
 * sp_toggle_favorite (lượt yêu thích cho sắp xếp và chip trên card).
 * Bài do script tạo mang attributes.seed = "demo" nên chạy lại chỉ bù cho đủ --products.
 *
 * Cách chạy: C:/xampp/php/php.exe scripts/seed_demo.php --products=12 --images=3
 */

use App\Core\Database;
use App\Core\Env;
use App\Models\Product;

define('BASE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', BASE_PATH . '/public');

require BASE_PATH . '/app/Core/autoloader.php';
require_once BASE_PATH . '/app/Core/helpers.php';

Env::load(BASE_PATH . '/.env');
date_default_timezone_set((string) config('app.timezone', 'Asia/Ho_Chi_Minh'));

$options = getopt('', ['products::', 'images::', 'favorites::']);
$targetProducts = max(0, (int) ($options['products'] ?? 12));
$imagesPerProduct = max(1, min(5, (int) ($options['images'] ?? 3)));
$favoriteCalls = max(0, (int) ($options['favorites'] ?? 24));

// Số cố định để hai lần chạy sinh bộ bài và tông màu giống nhau
mt_srand(20261126);

$existing = Database::fetchAll(
    "SELECT product_id, seller_id FROM products
      WHERE deleted_at IS NULL AND JSON_UNQUOTE(JSON_EXTRACT(attributes, '$.seed')) = 'demo'"
);
$toCreate = max(0, $targetProducts - count($existing));

/** Người bán ACTIVE + đã xác thực email; trigger trg_products_bi chặn tài khoản khác. */
$sellers = array_map(
    static fn (array $row): int => (int) $row['user_id'],
    Database::fetchAll(
        "SELECT user_id FROM users
          WHERE status = 'ACTIVE' AND role = 'STUDENT' AND email_verified_at IS NOT NULL
          ORDER BY user_id LIMIT 6"
    )
);

$leafCategories = Database::fetchAll(
    'SELECT category_id, name, slug FROM categories
      WHERE is_active = 1 AND NOT EXISTS (SELECT 1 FROM categories k WHERE k.parent_id = categories.category_id)
      ORDER BY category_id'
);

$points = Database::fetchAll(
    'SELECT name, latitude, longitude FROM meeting_points WHERE is_active = 1 AND latitude IS NOT NULL'
);

if ($sellers === [] || $leafCategories === []) {
    fwrite(STDERR, "Thieu du lieu nen. Import database/01_schema_full.sql, 03_procedures.sql, 04_views.sql, 02_demo_data.sql truoc.\n");

    return 1;
}

$relativeDir = 'uploads/products/' . date('Y') . '/' . date('m');
$uploadDir = PUBLIC_PATH . '/' . $relativeDir;

if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
    fwrite(STDERR, 'Khong tao duoc thu muc ' . $uploadDir . "\n");

    return 1;
}

/**
 * Sinh một ảnh JPEG "demo" bằng GD: nền chuyển sắc theo tông, khối hình gợi món đồ,
 * nhãn ASCII (GD không có font Unicode) để hai ảnh phân biệt được bằng mắt.
 */
function writeDemoPhoto(string $directory, string $relativeDir, string $baseName, int $tone, int $label, int $variant): ?array
{
    $width = 800;
    $height = 600;
    $canvas = imagecreatetruecolor($width, $height);

    $top = imagecolorallocate($canvas, 30 + $tone * 10, 100 + $tone * 12, 180 - $tone * 6);
    $ink = imagecolorallocate($canvas, 27, 42, 58);
    $accent = imagecolorallocate($canvas, 255, 255, 255);

    // Dải màu ngang thay gradient vì GD không có gradient dựng sẵn
    for ($y = 0; $y < $height; $y += 4) {
        $ratio = $y / $height;
        $band = imagecolorallocate(
            $canvas,
            (int) (20 + ((235 - 20) * $ratio)),
            (int) ((100 + $tone * 12) + ((246 - 100 - $tone * 12) * $ratio)),
            (int) ((180 - $tone * 6) + ((255 - 180 + $tone * 6) * $ratio))
        );
        imagefilledrectangle($canvas, 0, $y, $width, $y + 4, $band);
    }

    for ($i = 0; $i <= $variant; $i++) {
        $x = 60 + $i * 110 + ($tone * 7) % 40;
        $y = 120 + ($i * 53) % 220;

        if ($i % 2 === 0) {
            imagefilledrectangle($canvas, $x, $y, $x + 150, $y + 110, $accent);
            imagerectangle($canvas, $x, $y, $x + 150, $y + 110, $ink);
        } else {
            imagefilledellipse($canvas, $x + 70, $y + 60, 150, 120, $accent);
            imageellipse($canvas, $x + 70, $y + 60, 150, 120, $ink);
        }
    }

    imagestring($canvas, 5, 24, $height - 40, 'DEMO IMAGE ' . $label . '-' . ($variant + 1), $ink);

    if (!imagejpeg($canvas, $directory . '/' . $baseName . '.jpg', 86)) {
        imagedestroy($canvas);

        return null;
    }

    imagedestroy($canvas);

    // Thumbnail 480px: ProductImage::thumbnailOf() ưu tiên file _t.jpg nếu tồn tại trên đĩa
    $source = imagecreatefromjpeg($directory . '/' . $baseName . '.jpg');
    $targetWidth = 480;
    $targetHeight = (int) round($height * ($targetWidth / $width));
    $thumb = imagecreatetruecolor($targetWidth, $targetHeight);
    imagefill($thumb, 0, 0, imagecolorallocate($thumb, 255, 255, 255));
    imagecopyresampled($thumb, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
    $thumbOk = imagejpeg($thumb, $directory . '/' . $baseName . '_t.jpg', 82);
    imagedestroy($thumb);
    imagedestroy($source);

    return [
        'url' => $relativeDir . '/' . $baseName . '.jpg',
        'primary' => $variant === 0 ? 'true' : 'false',
        'mime' => 'image/jpeg',
        'size' => (int) filesize($directory . '/' . $baseName . '.jpg'),
        'width' => $width,
        'height' => $height,
        'thumb_ok' => $thumbOk,
    ];
}

$titles = [
    'Giao trinh Giai tich 1 con moi 90%',
    'Sach Cambridge Grammar kem bia cung',
    'May tinh cam tay Casio FX-880BTG',
    'Laptop Dell Latitude 7490 i5 the he 8',
    'Chuot khong day Logitech M185 con bao hanh',
    'Xe dap dia hinh Trigger 26 inch',
    'Tai lieu on thi Cau truc du lieu va giai thuat',
    'Tai nghe chong it dung',
    'Bo ve ky thuat A3 kem thuoc cong',
    'De tan nhiet laptop 6 quat',
    'Tu dien Anh - Viet bia cung',
    'Pin du phong 20000mAh sac nhanh',
];

$conditions = array_keys(Product::CONDITION_LABELS);
$created = array_map(
    static fn (array $row): array => ['product_id' => (int) $row['product_id'], 'seller_id' => (int) $row['seller_id']],
    $existing
);
$imageCount = 0;
$failures = 0;

fwrite(STDOUT, 'Tao moi ' . $toCreate . " bai demo (da co " . count($existing) . "), anh sinh bang GD...\n");

for ($i = 0; $i < $toCreate; $i++) {
    // Đếm cả bài đã có để lần chạy sau không tái tạo nguyên bộ tiêu đề trùng ("... - lo 1")
    $batchLabel = count($existing) + $i + 1;
    $category = $leafCategories[$i % count($leafCategories)];
    $seller = $sellers[$i % count($sellers)];
    $point = $points === [] ? null : $points[$i % count($points)];
    $tone = $i % 12;
    $images = [];

    for ($v = 0; $v < $imagesPerProduct; $v++) {
        $image = writeDemoPhoto($uploadDir, $relativeDir, bin2hex(random_bytes(16)), $tone, $i + 1, $v);

        if ($image === null) {
            continue;
        }

        $thumbOk = $image['thumb_ok'];
        unset($image['thumb_ok']);
        $images[] = $image;
        $imageCount += $thumbOk ? 2 : 1;
    }

    $attributes = json_encode(['seed' => 'demo', 'note' => 'Anh mau cho Giai doan 8'], JSON_UNESCAPED_UNICODE);

    try {
        $productId = (int) Database::callWithOut('sp_post_product', [
            $seller,
            (int) $category['category_id'],
            mb_substr($titles[$i % count($titles)] . ' - lo ' . (string) $batchLabel, 0, 200),
            'Bai dang mau co anh do scripts/seed_demo.php sinh bang GD. Anh nam trong public/uploads '
                . 'nen hien thi dung ca khi bat CSP img-src self. Gia co the thuong luong.',
            (int) (round(mt_rand(45000, 8500000) / 5000) * 5000),
            $conditions[$i % count($conditions)],
            $i % 2,
            $point === null ? 'Khu ky tuc xa' : (string) $point['name'],
            $point === null ? null : (float) $point['latitude'],
            $point === null ? null : (float) $point['longitude'],
            $attributes,
            json_encode($images, JSON_UNESCAPED_SLASHES),
            Database::OUT,
        ]);

        $created[] = ['product_id' => $productId, 'seller_id' => $seller];
    } catch (Throwable $error) {
        $failures++;
        fwrite(STDERR, 'Bai ' . ($i + 1) . ' that bai: ' . $error->getMessage() . "\n");
    }
}

// Lượt yêu thích thật qua sp_toggle_favorite để sắp xếp "Được yêu thích nhiều" có số liệu
$favorited = 0;

if ($favoriteCalls > 0 && $created !== []) {
    for ($i = 0; $i < $favoriteCalls; $i++) {
        $product = $created[array_rand($created)];
        $fanCandidates = array_values(array_filter($sellers, static fn (int $id): bool => $id !== $product['seller_id']));

        if ($fanCandidates === []) {
            break;
        }

        try {
            // sp_toggle_favorite có OUT nên phải gọi bằng callWithOut; toggle hai lần trên cùng cặp là hợp lệ
            Database::callWithOut('sp_toggle_favorite', [$fanCandidates[array_rand($fanCandidates)], $product['product_id'], Database::OUT]);
            $favorited++;
        } catch (Throwable $error) {
            fwrite(STDERR, 'Yeu thich that bai: ' . $error->getMessage() . "\n");
        }
    }
}

$rows = Database::fetchAll(
    "SELECT product_id, thumbnail_url FROM v_product_listing
      WHERE product_id IN (" . implode(',', array_map(static fn (array $row): int => $row['product_id'], $created ?: [['product_id' => 0]])) . ')'
);

$thumbOnDisk = 0;

foreach ($rows as $row) {
    $thumb = preg_replace('/\.[a-z0-9]+$/i', '', (string) $row['thumbnail_url']) . '_t.jpg';

    if ((string) $row['thumbnail_url'] !== '' && is_file(PUBLIC_PATH . '/' . $thumb)) {
        $thumbOnDisk++;
    }
}

fwrite(STDOUT, "\nKet luan:\n");
fwrite(STDOUT, '  Bai demo sau khi seed : ' . count($created) . "\n");
fwrite(STDOUT, '  File anh + thumbnail  : ' . $imageCount . " trong {$relativeDir}\n");
fwrite(STDOUT, '  Bai co thumbnail tren disc: ' . $thumbOnDisk . '/' . count($created) . "\n");
fwrite(STDOUT, '  Luot yeu thich ghi qua sp_toggle_favorite: ' . $favorited . "\n");
fwrite(STDOUT, $failures === 0 ? "  Khong co bai nao loi.\n" : '  Bai loi: ' . $failures . "\n");
fwrite(STDOUT, "\nMo thuoc: mo http://localhost/Campus_Marketplace/products va kiem tra the co hinh.\n");

return $failures === 0 ? 0 : 1;
