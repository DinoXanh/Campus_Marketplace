<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Report;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AdminGrid;

/**
 * /admin/products - duyệt bài đăng, ẩn và hiện lại.
 *
 * Ẩn bài chỉ qua sp_admin_hide_product: thủ tục gọi sp_i_cancel_pending để hủy các yêu cầu mua đang
 * chờ, gửi thông báo PRODUCT_UPDATE cho người bán và ghi admin_logs HIDE_PRODUCT. Bỏ ẩn qua
 * sp_admin_unhide_product. Danh sách đọc thẳng bảng products (không dùng v_product_listing) vì admin
 * phải thấy cả bài ẩn, bài hết hạn và bài đã xóa mềm.
 */
final class ProductController extends AdminController
{
    private const GRID = [
        'product_id' => 'p.product_id',
        'title' => 'p.title',
        'price' => 'p.price',
        'status' => 'p.status',
        'seller' => 'u.full_name',
        'views' => 'p.view_count',
        'favorites' => 'p.favorite_count',
        'reports' => 'report_count',
        'created_at' => 'p.created_at',
        'expires_at' => 'p.expires_at',
    ];

    public function index(Request $request): Response
    {
        $grid = new AdminGrid(self::GRID, 'created_at');
        $filters = $this->filters($request);
        $total = Product::adminCount($filters);
        $context = $this->grid($request, $grid, '/admin/products', $total, $this->queryParams($filters), 'p.product_id DESC');

        return $this->adminView('admin/products/index', $context + [
            'pageTitle' => 'Bài đăng',
            'items' => Product::adminPage($filters, $context['orderBy'], $context['perPage'], $context['offset']),
            'total' => $total,
            'categories' => Category::adminList(),
            'filters' => $filters,
        ]);
    }

    public function show(Request $request): Response
    {
        $productId = $request->int('id');
        $product = Product::find($productId);

        if ($product === null) {
            $this->abort(404, 'Bài đăng không tồn tại hoặc đã bị xóa.');
        }

        return $this->adminView('admin/products/show', [
            'pageTitle' => 'Bài đăng #' . $productId,
            'product' => $product,
            'seller' => User::findById((int) $product['seller_id']),
            'images' => ProductImage::forProduct($productId),
            'reports' => Report::forProduct($productId, 20),
            'transactions' => Transaction::adminPage(['product' => $productId], 'requested_at DESC', 10, 0),
        ]);
    }

    /**
     * POST /admin/products/{id}/hide
     *
     * report_id tùy chọn: khi ẩn từ một báo cáo thì admin dán liên kết để admin_logs trỏ đúng vụ việc.
     */
    public function hide(Request $request): Response
    {
        $productId = $request->int('id');
        $data = $this->validate(['reason' => 'required|max:250'], ['reason' => 'lý do ẩn bài']);
        $reportId = $request->int('report_id');

        Product::adminHide($this->adminId(), $productId, (string) $data['reason'], $reportId > 0 ? $reportId : null);

        return $this->redirectWithFlash('/admin/products/' . $productId, 'success', 'Đã ẩn bài đăng. Người bán nhận được thông báo kèm lý do.');
    }

    /** POST /admin/products/{id}/unhide */
    public function unhide(Request $request): Response
    {
        $productId = $request->int('id');
        Product::adminUnhide($this->adminId(), $productId);

        return $this->redirectWithFlash('/admin/products/' . $productId, 'success', 'Đã hiện lại bài đăng. Trạng thái trở về "Đang bán".');
    }

    /** GET /admin/products/export */
    public function export(Request $request): Response
    {
        $grid = new AdminGrid(self::GRID, 'created_at');
        $filters = $this->filters($request);
        $context = $this->grid($request, $grid, '/admin/products', 0, $this->queryParams($filters), 'p.product_id DESC');
        $rows = Product::adminPage($filters, $context['orderBy'], AdminGrid::EXPORT_LIMIT, 0);

        return AdminGrid::csvResponse('bai-dang.csv', [
            'ID', 'Tiêu đề', 'Giá', 'Trạng thái', 'Điều kiện', 'Người bán', 'Email người bán',
            'Danh mục', 'Ẩn bởi admin', 'Lý do ẩn', 'Số báo cáo', 'Lượt xem', 'Yêu thích', 'Ngày đăng', 'Hết hạn',
        ], array_map(static fn (array $row): array => [
            $row['product_id'],
            $row['title'],
            $row['price'],
            Product::STATUS_LABELS[$row['status']] ?? $row['status'],
            Product::CONDITION_LABELS[$row['item_condition']] ?? $row['item_condition'],
            $row['seller_name'],
            $row['seller_email'],
            $row['category_path'],
            (int) $row['hidden_by_admin'] === 1 ? 'Có' : 'Không',
            $row['admin_hidden_reason'],
            $row['report_count'],
            $row['view_count'],
            $row['favorite_count'],
            $row['created_at'],
            $row['expires_at'],
        ], $rows));
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return [
            'q' => trim($request->str('q')),
            'status' => strtoupper($request->str('status')),
            'flag' => strtoupper($request->str('flag')),
            'category' => $request->int('category'),
            'seller' => $request->int('seller'),
        ];
    }
}
