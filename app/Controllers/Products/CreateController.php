<?php

namespace App\Controllers\Products;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Setting;
use App\Services\ProductForm;

/**
 * Đăng bài bán (Giai đoạn 2).
 *
 * Luồng ghi: validate server -> lưu ảnh ra public/uploads/products/{yyyy}/{mm} (kèm thumbnail GD)
 * -> CALL sp_post_product (thủ tục tự mở transaction, tự điền expires_at và tự INSERT ảnh)
 * -> nếu ảnh đại diện không phải ảnh đầu tiên thì CALL sp_set_primary_image.
 * Tài khoản UNVERIFIED/LOCKED bị chặn ở đây và bị chặn lại bởi trg_products_bi trong DB.
 */
final class CreateController extends Controller
{
    public function show(): Response
    {
        $this->assertCanSell();

        // Sau khi validate thất bại site quay lại trang này, nên ưu tiên dữ liệu đã nhập trong session
        $category = ProductForm::categorySelection(null, (array) Session::get('_old', []));

        return $this->view('products/create', [
            'title' => 'Đăng bán sản phẩm',
            'parents' => Category::parents(),
            'children' => $category['parent_id'] > 0 ? Category::children($category['parent_id']) : [],
            'conditions' => ProductForm::conditionOptions(),
            'maxImages' => Setting::int('max_images_per_product', 10),
            'ttlDays' => Setting::int('product_ttl_days', 30),
            'oldCategory' => $category,
            'extraScripts' => ['js/product-form.js'],
        ]);
    }

    public function store(): Response
    {
        $this->assertCanSell();

        $data = $this->validate(ProductForm::rules(), ProductForm::labels());
        $parsed = ProductForm::toFields($data);

        if ($parsed['errors'] !== []) {
            throw new ValidationException($parsed['errors'], $this->request->body());
        }

        $images = ProductForm::storeUploadedImages($this->request->filesList('images'));

        if ($images === []) {
            throw new ValidationException(
                ['images' => 'Bài đăng cần ít nhất một ảnh (JPG, PNG hoặc WebP, tối đa 3MB mỗi ảnh).'],
                $this->request->body()
            );
        }

        $userId = (int) Auth::id();

        try {
            $productId = Product::post($userId, $parsed['fields'], $images);
        } catch (\Throwable $exception) {
            // Nghiệp vụ DB từ chối thì xóa luôn ảnh vừa ghi ra đĩa, không để lại file mồ côi
            ProductForm::cleanupStored($images);

            throw $exception;
        }

        $this->applyPrimaryImage($userId, $productId, $images, $this->primaryIndex($data, count($images)));

        Flash::success('Đã đăng bán "' . (string) $parsed['fields']['title'] . '". Bài hiển thị công khai '
            . Setting::int('product_ttl_days', 30) . ' ngày trước khi cần gia hạn.');

        return $this->redirect('/my/products');
    }

    /**
     * Chọn ảnh đại diện. sp_post_product luôn đặt ảnh đầu tiên làm ảnh chính (trg_images_bi),
     * nên ảnh chọn ở vị trí khác phải đổi bằng sp_set_primary_image sau khi tạo bài.
     *
     * @param array<int, array<string, mixed>> $images
     */
    private function applyPrimaryImage(int $userId, int $productId, array $images, int $index): void
    {
        if ($index <= 0 || !isset($images[$index]['url'])) {
            return;
        }

        $image = ProductImage::byUploadIndex($productId, $index);

        if ($image === null) {
            return;
        }

        try {
            ProductImage::setPrimary($userId, (int) $image['image_id']);
        } catch (BusinessException $exception) {
            Flash::warning('Bài đã đăng nhưng chưa đặt được ảnh đại diện: ' . $exception->getMessage());
        }
    }

    /** Vị trí ảnh đại diện người dùng chọn, kẹp vào phạm vi số ảnh thực nhận. */
    private function primaryIndex(array $data, int $imageCount): int
    {
        $index = (int) ($data['primary_index'] ?? 0);

        return $index >= 0 && $index < $imageCount ? $index : 0;
    }

    /**
     * Quy tắc đề tài: chỉ tài khoản đã xác thực email và đang hoạt động mới được đăng bán.
     * DB vẫn enforce lại bằng trg_products_bi nên không thể đi đường tắt.
     */
    private function assertCanSell(): void
    {
        $status = (string) (Auth::user()['status'] ?? '');

        if ($status === 'ACTIVE') {
            return;
        }

        throw new BusinessException($status === 'LOCKED'
            ? 'Tài khoản đang bị khóa nên không đăng bán được. Hãy liên hệ quản trị viên.'
            : 'Tài khoản chưa xác thực email trường nên chưa đăng bán được. Vui lòng mở liên kết xác thực đã gửi tới email của bạn.');
    }
}
