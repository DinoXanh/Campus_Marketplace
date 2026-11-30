<?php

namespace App\Controllers\Products;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Setting;
use App\Services\ProductAccess;
use App\Services\ProductForm;
use App\Services\UploadService;

/**
 * Sửa bài đăng (Giai đoạn 2).
 *
 * Quyền sở hữu kiểm tra ở Service/Model trước khi đụng tới DB: bài của người khác -> 403, bài không có -> 404.
 * Giá và nội dung chính bị khóa khi bài đang có giao dịch chưa hoàn thành; các ràng buộc còn lại
 * (đổi giá khi đang giữ chỗ, danh mục bị tắt, chủ sở hữu) do trg_products_bu quyết định và thông báo
 * tiếng Việt của DB (SQLSTATE 45000) được hiển thị nguyên văn.
 */
final class EditController extends Controller
{
    public function show(Request $request): Response
    {
        $productId = (int) $request->param('id');
        $userId = (int) Auth::id();

        $product = ProductAccess::assertOwned($userId, $productId);

        return $this->renderForm($productId, $product);
    }

    public function update(Request $request): Response
    {
        $productId = (int) $request->param('id');
        $userId = (int) Auth::id();

        $product = ProductAccess::assertOwned($userId, $productId);

        $data = $this->validate(ProductForm::rules(), ProductForm::labels());
        $parsed = ProductForm::toFields($data);

        if ($parsed['errors'] !== []) {
            throw new ValidationException($parsed['errors'], $this->request->body());
        }

        $this->assertMainFieldsEditable($product, $parsed['fields']);

        Product::update($productId, $parsed['fields']);

        Flash::success('Đã lưu thay đổi cho bài đăng "' . (string) $parsed['fields']['title'] . '".');

        return $this->redirect('/my/products');
    }

    /** Thêm ảnh cho bài đã đăng: INSERT product_images với đầy đủ cột bắt buộc, trigger vẫn chặn vượt giới hạn. */
    public function storeImages(Request $request): Response
    {
        $productId = (int) $request->param('id');
        $userId = (int) Auth::id();

        ProductAccess::assertOwned($userId, $productId);

        $existing = Product::imageCount($productId);
        $files = $this->request->filesList('images');

        $images = ProductForm::storeUploadedImages($files, $existing);

        if ($images === []) {
            throw new ValidationException(
                ['images' => 'Hãy chọn ảnh cần thêm (JPG, PNG hoặc WebP, tối đa 3MB mỗi ảnh).'],
                []
            );
        }

        foreach ($images as $image) {
            ProductImage::add($productId, $image);
        }

        Flash::success('Đã thêm ' . count($images) . ' ảnh. Mở ảnh trong danh sách để đặt làm ảnh đại diện.');

        return $this->redirect('/products/' . $productId . '/edit');
    }

    /** Đổi ảnh đại diện qua sp_set_primary_image; thủ tục tự kiểm tra chủ bài và đồng bộ products.thumbnail_url. */
    public function setPrimary(Request $request): Response
    {
        $userId = (int) Auth::id();
        $image = ProductAccess::assertOwnedImage($userId, (int) $request->param('imageId'));

        try {
            ProductImage::setPrimary($userId, (int) $image['image_id']);
        } catch (BusinessException $exception) {
            Flash::error($exception->getMessage());

            return $this->redirect('/products/' . (int) $image['product_id'] . '/edit');
        }

        Flash::success('Đã cập nhật ảnh đại diện của bài đăng.');

        return $this->redirect('/products/' . (int) $image['product_id'] . '/edit');
    }

    /** Xóa ảnh qua sp_delete_product_image rồi xóa luôn file gốc và thumbnail trên đĩa. */
    public function deleteImage(Request $request): Response
    {
        $userId = (int) Auth::id();
        $image = ProductAccess::assertOwnedImage($userId, (int) $request->param('imageId'));

        ProductImage::delete($userId, (int) $image['image_id']);
        UploadService::deleteImage((string) $image['image_url']);

        Flash::success('Đã xóa ảnh và file ảnh tương ứng.');

        return $this->redirect('/products/' . (int) $image['product_id'] . '/edit');
    }

    /**
     * Đề bài: không cho sửa giá/nội dung chính khi bài đang có giao dịch hoạt động.
     * DB chỉ chặn đổi giá khi status = RESERVED và chặn đổi trạng thái/xóa khi có giao dịch
     * CONFIRMED/IN_PROGRESS, nên phần khóa theo giao dịch phải kiểm tra ở tầng ứng dụng.
     *
     * @param array<string, mixed> $product bài đăng hiện trong DB
     * @param array<string, mixed> $fields  dữ liệu form đã quy đổi
     */
    private function assertMainFieldsEditable(array $product, array $fields): void
    {
        $isMainContentChanging = (int) $product['price'] !== (int) $fields['price']
            || (string) $product['title'] !== (string) $fields['title']
            || (string) ($product['description'] ?? '') !== (string) $fields['description'];

        if (!$isMainContentChanging || Product::activeTransactionCount((int) $product['product_id']) === 0) {
            return;
        }

        throw new BusinessException(
            'Bài đăng đang có giao dịch chờ xác nhận hoặc đang thực hiện, hãy hủy hoặc hoàn thành giao dịch trước khi sửa giá hoặc nội dung chính.'
        );
    }

    /**
     * @param array<string, mixed> $product
     */
    private function renderForm(int $productId, array $product): Response
    {
        // Form hiển thị lại sau khi validate thất bại: lấy lại danh mục đã chọn từ dữ liệu nhập
        $old = Session::get('_old', []);
        $category = ProductForm::categorySelection((int) $product['category_id'], is_array($old) ? $old : []);

        return $this->view('products/edit', [
            'title' => 'Sửa bài đăng',
            'product' => $product,
            'images' => ProductImage::forProduct($productId),
            'parents' => Category::parents(),
            'children' => $category['parent_id'] > 0 ? Category::children($category['parent_id']) : [],
            'conditions' => ProductForm::conditionOptions(),
            'statusLabel' => Product::STATUS_LABELS[(string) $product['status']] ?? (string) $product['status'],
            'maxImages' => Setting::int('max_images_per_product', 10),
            'imageSlots' => max(0, Setting::int('max_images_per_product', 10) - Product::imageCount($productId)),
            'activeTransactions' => Product::activeTransactionCount($productId),
            'oldCategory' => $category,
            'extraScripts' => ['js/product-form.js'],
        ]);
    }
}
