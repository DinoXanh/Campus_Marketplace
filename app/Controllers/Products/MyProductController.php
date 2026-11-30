<?php

namespace App\Controllers\Products;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Setting;
use App\Services\PaginationService;
use App\Services\ProductAccess;
use App\Services\UploadService;

/**
 * Trang "Bài đăng của tôi" (Giai đoạn 2): tab theo trạng thái, phân trang và các hành động
 * Ẩn / Hiện lại / Gia hạn / Xóa.
 *
 * Mọi hành động chỉ đi qua sp_* và sp_as_user nên quyền sở hữu do cả app lẫn DB kiểm tra;
 * thông báo lỗi nghiệp vụ (trạng thái không cho phép, bài của người khác, giao dịch đang chạy)
 * lấy nguyên văn từ MESSAGE_TEXT của database.
 */
final class MyProductController extends Controller
{
    private const PER_PAGE = 10;

    public function index(Request $request): Response
    {
        $userId = (int) Auth::id();
        $status = strtoupper(trim((string) $request->query('status', '')));

        if ($status !== '' && !in_array($status, Product::STATUSES, true)) {
            throw new HttpException(404, 'Tab trạng thái không hợp lệ.');
        }

        $total = Product::ownedCount($userId, $status);
        $page = PaginationService::clampPage(max(1, $request->int('page')), $total, self::PER_PAGE);

        return $this->view('products/mine', [
            'title' => 'Bài đăng của tôi',
            'products' => Product::owned($userId, $status, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'statusCounts' => Product::ownedStatusCounts($userId),
            'currentStatus' => $status,
            'pagination' => PaginationService::make($total, self::PER_PAGE, $page, '/my/products', $request->queryAll()),
            'ttlDays' => Setting::int('product_ttl_days', 30),
            'extraScripts' => ['js/product-form.js'],
        ]);
    }

    /** Ẩn bài: SELLING/RESERVED -> HIDDEN (ma trận chuyển trạng thái nằm trong trg_products_bu). */
    public function hide(Request $request): Response
    {
        return $this->changeStatus((int) $request->param('id'), 'HIDDEN', 'Đã ẩn bài đăng. Bài không còn xuất hiện ở danh sách công khai.');
    }

    /** Hiện lại bài: HIDDEN -> SELLING; bài bị quản trị viên ẩn sẽ bị DB từ chối kèm lý do. */
    public function unhide(Request $request): Response
    {
        return $this->changeStatus((int) $request->param('id'), 'SELLING', 'Đã mở bán lại bài đăng.');
    }

    /** Gia hạn hiển thị theo system_settings.product_ttl_days; EXPIRED/HIDDEN đồng thời quay về Đang bán. */
    public function renew(Request $request): Response
    {
        $userId = (int) Auth::id();
        $productId = (int) $request->param('id');

        ProductAccess::assertOwned($userId, $productId);

        $expiresAt = Product::renew($userId, $productId);

        Flash::success('Đã gia hạn bài đăng đến ' . format_datetime($expiresAt) . '.');

        return $this->redirect('/my/products' . $this->statusSuffix($request));
    }

    /**
     * Xóa mềm qua sp_delete_product (giữ dòng để quản trị viên đối chiếu), kèm xóa file ảnh
     * và thumbnail trên đĩa theo yêu cầu "xóa bài xóa luôn file ảnh".
     */
    public function destroy(Request $request): Response
    {
        $userId = (int) Auth::id();
        $productId = (int) $request->param('id');

        $product = ProductAccess::assertOwned($userId, $productId);

        $images = ProductImage::forProduct($productId);

        Product::delete($userId, $productId);

        foreach ($images as $image) {
            UploadService::deleteImage((string) $image['image_url']);
        }

        Flash::success('Đã xóa bài đăng "' . (string) $product['title'] . '" và toàn bộ ảnh của bài.');

        return $this->redirect('/my/products' . $this->statusSuffix($request));
    }

    private function changeStatus(int $productId, string $status, string $successMessage): Response
    {
        $userId = (int) Auth::id();

        ProductAccess::assertOwned($userId, $productId);

        Product::setStatus($userId, $productId, $status);

        Flash::success($successMessage);

        return $this->redirect('/my/products' . $this->statusSuffix($this->request));
    }

    /** Giữ nguyên tab đang xem khi redirect về lại trang "Bài đăng của tôi". */
    private function statusSuffix(Request $request): string
    {
        $status = strtoupper(trim((string) $request->query('status', '')));

        return in_array($status, Product::STATUSES, true) ? '?status=' . $status : '';
    }
}
