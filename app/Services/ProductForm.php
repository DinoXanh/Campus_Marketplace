<?php

namespace App\Services;

use App\Core\BusinessException;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;

/**
 * Phần dùng chung của form đăng bài và sửa bài: quy đổi dữ liệu đã validate sang cột DB,
 * kiểm tra các ràng buộc biểu mẫu (giá, tọa độ, danh mục 2 cấp) và lưu ảnh upload.
 *
 * Controller giữ mỏng: validate -> ProductForm -> Product/ProductImage -> View.
 */
final class ProductForm
{
    /** @return array<string, string> Rule validate server cho form bài đăng. */
    public static function rules(): array
    {
        return [
            'title' => 'required|min:5|max:200',
            'description' => 'nullable|max:5000',
            'price' => 'required|max:20',
            'category_parent_id' => 'required|integer',
            'category_child_id' => 'nullable|integer',
            'item_condition' => 'required|in:' . implode(',', array_keys(Product::CONDITION_LABELS)),
            'is_negotiable' => 'nullable|boolean',
            'location_text' => 'nullable|max:255',
            'latitude' => 'nullable|max:20',
            'longitude' => 'nullable|max:20',
            'primary_index' => 'nullable|integer',
        ];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            'title' => 'tên sản phẩm',
            'description' => 'mô tả',
            'price' => 'giá bán',
            'category_parent_id' => 'danh mục cha',
            'category_child_id' => 'danh mục con',
            'item_condition' => 'tình trạng sử dụng',
            'location_text' => 'nơi giao dịch',
            'latitude' => 'vĩ độ',
            'longitude' => 'kinh độ',
            'primary_index' => 'ảnh đại diện',
        ];
    }

    /**
     * Đổi dữ liệu đã validate thành giá trị ghi vào bảng products.
     *
     * @param array<string, mixed> $data
     * @return array{fields: array<string, mixed>, errors: array<string, string>}
     */
    public static function toFields(array $data): array
    {
        $errors = [];

        [$price, $priceError] = self::parsePrice((string) ($data['price'] ?? ''));

        if ($priceError !== '') {
            $errors['price'] = $priceError;
        }

        [$categoryId, $categoryError] = self::parseCategory((int) ($data['category_parent_id'] ?? 0), (int) ($data['category_child_id'] ?? 0));

        if ($categoryError !== '') {
            $errors[$categoryError === '__parent' ? 'category_parent_id' : 'category_child_id'] = $categoryError;
        }

        [$latitude, $longitude, $geoErrors] = self::parseCoordinates((string) ($data['latitude'] ?? ''), (string) ($data['longitude'] ?? ''));

        if ($geoErrors !== []) {
            $errors += $geoErrors;
        }

        $negotiable = (string) ($data['is_negotiable'] ?? '') === '0' ? 0 : 1;

        return [
            'fields' => [
                'category_id' => $categoryId,
                'title' => (string) $data['title'],
                'description' => (string) ($data['description'] ?? ''),
                'price' => $price,
                'item_condition' => (string) $data['item_condition'],
                'is_negotiable' => $negotiable,
                'location_text' => (string) ($data['location_text'] ?? '') === '' ? null : (string) $data['location_text'],
                'latitude' => $latitude,
                'longitude' => $longitude,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * Giá VND chỉ nhận chữ số, cho phép cả cách viết 150.000 / 150,000.
     *
     * @return array{0: int, 1: string}
     */
    public static function parsePrice(string $raw): array
    {
        $value = trim(str_replace([' ', 'đ', '₫'], '', $raw));

        if ($value === '') {
            return [0, 'Trường giá bán chưa được nhập.'];
        }

        if ($value[0] === '-') {
            return [0, 'Giá bán không được là số âm.'];
        }

        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $value) === 1) {
            $value = str_replace([',', '.'], '', $value);
        }

        if (preg_match('/^\d+$/', $value) !== 1) {
            return [0, 'Giá bán phải là số nguyên VND, ví dụ 150000 hoặc 150.000.'];
        }

        $price = (int) $value;

        if ($price > 999999999) {
            return [0, 'Giá bán tối đa 999.999.999 VND.'];
        }

        return [$price, ''];
    }

    /**
     * Chốt danh mục sẽ lưu vào bài đăng qua Category::resolveSelection.
     *
     * @return array{0: int, 1: string} [category_id, tên field cần báo lỗi ('' nếu hợp lệ)]
     */
    private static function parseCategory(int $parentId, int $childId): array
    {
        $result = Category::resolveSelection($parentId, $childId);

        if ($result['error'] === '') {
            return [$result['category_id'], ''];
        }

        // Cha không hợp lệ (hoặc chưa chọn) thì báo ở field cha, ngược lại báo ở field con
        return [0, $parentId === 0 ? '__parent' : 'category_child_id'];
    }

    /**
     * Vĩ độ/kinh độ là tùy chọn nhưng phải đi theo cặp (chk_products_coords) và đúng khoảng hợp lệ.
     *
     * @return array{0: float|null, 1: float|null, 2: array<string, string>}
     */
    private static function parseCoordinates(string $latRaw, string $lngRaw): array
    {
        $latRaw = trim($latRaw);
        $lngRaw = trim($lngRaw);
        $errors = [];

        if ($latRaw === '' && $lngRaw === '') {
            return [null, null, []];
        }

        if ($latRaw === '' || $lngRaw === '') {
            $errors['latitude'] = 'Trường vĩ độ và kinh độ phải nhập theo cặp, hoặc bỏ trống cả hai.';

            return [null, null, $errors];
        }

        $latitude = self::toFloat($latRaw);
        $longitude = self::toFloat($lngRaw);

        if ($latitude === null) {
            $errors['latitude'] = 'Trường vĩ độ phải là số, ví dụ 10.7626.';
        } elseif ($latitude < -90 || $latitude > 90) {
            $errors['latitude'] = 'Trường vĩ độ phải trong khoảng từ -90 đến 90.';
        }

        if ($longitude === null) {
            $errors['longitude'] = 'Trường kinh độ phải là số, ví dụ 106.6602.';
        } elseif ($longitude < -180 || $longitude > 180) {
            $errors['longitude'] = 'Trường kinh độ phải trong khoảng từ -180 đến 180.';
        }

        return [$latitude, $longitude, $errors];
    }

    private static function toFloat(string $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * Lưu toàn bộ ảnh upload của một lần gửi form.
     * Vượt max_images_per_product (kể cả ảnh đã có trên bài) thì chặn ngay từ PHP
     * để không phải ghi file rồi dựa vào trigger.
     *
     * @param array<int, array<string, mixed>> $files
     * @return array<int, array<string, mixed>> mỗi ảnh: url, mime, size, width, height, thumb
     */
    public static function storeUploadedImages(array $files, int $alreadyStored = 0): array
    {
        $maxImages = Setting::int('max_images_per_product', 10);

        // Ảnh gửi lên nhưng lỗi (vượt giới hạn PHP, upload dở...) vẫn được tính và vẫn được
        // UploadService báo tiếng Việt, không âm thầm bỏ qua khiến người dùng tưởng đã đủ ảnh.
        $uploads = array_values(array_filter(
            $files,
            static fn (array $file): bool => (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
        ));

        if ($alreadyStored + count($uploads) > $maxImages) {
            throw new BusinessException(
                'Mỗi bài đăng chỉ được tối đa ' . $maxImages . ' ảnh'
                . ($alreadyStored > 0 ? ' (bài này đã có ' . $alreadyStored . ' ảnh).' : '.')
            );
        }

        $stored = [];

        try {
            foreach ($uploads as $file) {
                $stored[] = UploadService::storeProductImage($file);
            }
        } catch (\Throwable $exception) {
            self::cleanupStored($stored);

            throw $exception;
        }

        return $stored;
    }

    /** Xóa các file ảnh đã ghi ra đĩa khi nghiệp vụ DB thất bại. */
    public static function cleanupStored(array $images): void
    {
        foreach ($images as $image) {
            UploadService::deleteImage((string) ($image['url'] ?? ''));

            if (isset($image['thumb'])) {
                UploadService::deleteImage((string) $image['thumb']);
            }
        }
    }

    /** @return array<string, string> Nhãn tiếng Việt của item_condition, dùng cho select. */
    public static function conditionOptions(): array
    {
        return Product::CONDITION_LABELS;
    }

    /** @return array<string, string> Nhãn tiếng Việt của trạng thái bài đăng. */
    public static function statusOptions(): array
    {
        return Product::STATUS_LABELS;
    }

    /**
     * Suy ra cặp danh mục cha - con cần chọn sẵn cho form (dữ liệu nhập lại được ưu tiên,
     * không có thì suy từ category_id đang lưu trong DB; depth 3 trở lên coi như chưa chọn).
     *
     * @param array<string, mixed> $old
     * @return array{parent_id: int, child_id: int}
     */
    public static function categorySelection(?int $categoryId, array $old = []): array
    {
        $parentId = (int) ($old['category_parent_id'] ?? 0);

        if ($parentId > 0) {
            return ['parent_id' => $parentId, 'child_id' => (int) ($old['category_child_id'] ?? 0)];
        }

        $category = $categoryId === null ? null : Category::find((int) $categoryId);

        if ($category === null) {
            return ['parent_id' => 0, 'child_id' => 0];
        }

        return (int) $category['depth'] === 2
            ? ['parent_id' => (int) $category['parent_id'], 'child_id' => (int) $category['category_id']]
            : ['parent_id' => (int) $category['category_id'], 'child_id' => 0];
    }
}
