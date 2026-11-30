<?php

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Report;
use App\Models\Transaction;

/**
 * Trang chi tiết bài đăng trong /admin: nội dung, ảnh, người bán, báo cáo, giao dịch và form ẩn/hiện.
 *
 * Form ẩn gọi sp_admin_hide_product với lý do bắt buộc; ô report_id cho phép gắn lệnh ẩn với một báo cáo
 * để dòng admin_logs trỏ đúng vụ việc. Nút "Hiện lại" chỉ hiện khi bài thật sự bị admin ẩn
 * (hidden_by_admin = 1), vì sp_admin_unhide_product từ chối mọi trường hợp khác.
 *
 * @var array<string, mixed> $product
 * @var array<string, mixed>|null $seller
 * @var array<int, array<string, mixed>> $images
 * @var array<int, array<string, mixed>> $reports
 * @var array<int, array<string, mixed>> $transactions
 */
$productId = (int) $product['product_id'];
$isHiddenByAdmin = (int) $product['hidden_by_admin'] === 1;
$publicUrl = '/products/' . $productId;
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title"><?php echo e((string) $product['title']); ?></h1>
        <p class="page-head-sub">
            Bài đăng #<?php echo $productId; ?>
            · <a href="<?php echo e(url($publicUrl)); ?>" target="_blank" rel="noopener noreferrer">mở trang công khai</a>
            · <?php echo $product['status'] === 'SELLING' ? 'đang hiển thị với sinh viên' : e(Product::STATUS_LABELS[$product['status']] ?? (string) $product['status']); ?>
        </p>
    </div>
    <div class="admin-actions">
        <a class="btn btn-secondary" href="<?php echo e(url('/admin/products')); ?>">Danh sách bài đăng</a>
        <?php if ((int) $product['seller_id'] > 0): ?>
            <a class="btn btn-ghost" href="<?php echo e(url('/admin/products?seller=' . (int) $product['seller_id'])); ?>">Bài khác của người bán</a>
        <?php endif; ?>
    </div>
</div>

<div class="grid-2 mb-5">
    <div class="admin-panel">
        <div class="admin-panel-head"><h2 class="admin-panel-title">Nội dung</h2></div>
        <div class="admin-panel-body">
            <dl class="admin-detail">
                <dt>Giá</dt>
                <dd><?php echo e(money((string) $product['price'])); ?><?php echo (int) $product['is_negotiable'] === 1 ? ' · có thương lượng' : ''; ?></dd>
                <dt>Tình trạng</dt><dd><?php echo e(Product::CONDITION_LABELS[$product['item_condition']] ?? (string) $product['item_condition']); ?></dd>
                <dt>Danh mục</dt><dd>#<?php echo (int) $product['category_id']; ?> · <a href="<?php echo e(url('/admin/categories')); ?>">quản lý danh mục</a></dd>
                <dt>Nơi hẹn</dt><dd><?php echo e(trim((string) ($product['location_text'] ?? '')) === '' ? 'Không ghi' : (string) $product['location_text']); ?></dd>
                <dt>Lượt xem / yêu thích</dt>
                <dd><?php echo e(number_format((int) $product['view_count'], 0, ',', '.')); ?> / <?php echo e(number_format((int) $product['favorite_count'], 0, ',', '.')); ?></dd>
                <dt>Đăng lúc</dt><dd><?php echo e(format_datetime((string) $product['created_at'])); ?></dd>
                <dt>Sửa lúc</dt><dd><?php echo e(format_datetime((string) $product['updated_at'])); ?></dd>
                <dt>Hết hạn</dt><dd><?php echo $product['expires_at'] === null ? '—' : e(format_datetime((string) $product['expires_at'])); ?></dd>
                <dt>Đã bán lúc</dt><dd><?php echo $product['sold_at'] === null ? '—' : e(format_datetime((string) $product['sold_at'])); ?></dd>
                <dt>Mô tả</dt>
                <dd class="admin-prose"><?php echo e((string) $product['description']); ?></dd>
            </dl>

            <h3 class="admin-subtitle">Ảnh (<?php echo e((string) count($images)); ?>)</h3>
            <?php if ($images === []): ?>
                <p class="mb-0 text-small">Bài đăng không có ảnh nào.</p>
            <?php else: ?>
                <div class="admin-evidence">
                    <?php foreach ($images as $image): ?>
                        <?php $imageSrc = ProductImage::thumbnailOf((string) $image['image_url']); ?>
                        <a href="<?php echo e(url((string) $image['image_url'])); ?>" target="_blank" rel="noopener noreferrer">
                            <img src="<?php echo e(url($imageSrc)); ?>" alt="Ảnh bài đăng #<?php echo $productId; ?>" loading="lazy">
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="admin-panel">
        <div class="admin-panel-head">
            <h2 class="admin-panel-title"><?php echo $isHiddenByAdmin ? 'Hiện lại bài đăng' : 'Ẩn bài đăng khỏi sinh viên'; ?></h2>
        </div>
        <div class="admin-panel-body">
            <dl class="admin-detail mb-4">
                <dt>Trạng thái</dt>
                <dd>
                    <span class="badge <?php echo $isHiddenByAdmin ? 'badge-danger' : 'badge-success'; ?>">
                        <?php echo $isHiddenByAdmin ? 'Đang bị admin ẩn' : 'Đang hiển thị'; ?>
                    </span>
                </dd>
                <dt>Lý do ẩn</dt>
                <dd><?php echo e(trim((string) ($product['admin_hidden_reason'] ?? '')) === '' ? '—' : (string) $product['admin_hidden_reason']); ?></dd>
                <?php if ($seller !== null): ?>
                    <dt>Người bán</dt>
                    <dd>
                        <a href="<?php echo e(url('/admin/users/' . (int) $seller['user_id'])); ?>"><?php echo e((string) $seller['full_name']); ?></a>
                        <span class="cell-sub"><?php echo e((string) $seller['email']); ?></span>
                    </dd>
                <?php endif; ?>
            </dl>

            <?php if ($isHiddenByAdmin) { ?>
                <p class="text-small">sp_admin_unhide_product đưa bài về "Đang bán" và ghi nhật ký. Nếu người bán vẫn bị khóa, thủ tục sẽ từ chối và báo lý do.</p>
                <form class="admin-inline-form" method="post" action="<?php echo e(url('/admin/products/' . $productId . '/unhide')); ?>"
                      data-confirm="Hiện lại bài <?php echo e((string) $product['title']); ?>?">
                    <?php echo csrf_field(); ?>
                    <button class="btn btn-primary" type="submit">Hiện lại bài đăng</button>
                </form>
            <?php } elseif ((string) $product['status'] === 'SOLD') { ?>
                <p class="mb-0 text-small">Bài đã bán nên không ẩn được; thủ tục chỉ nhận bài đang bán hoặc đang giữ chỗ.</p>
            <?php } else { ?>
                <p class="text-small">Ẩn bài sẽ hủy các yêu cầu mua đang chờ, gửi thông báo PRODUCT_UPDATE cho người bán và ghi nhật ký quản trị.</p>
                <form method="post" action="<?php echo e(url('/admin/products/' . $productId . '/hide')); ?>"
                      data-confirm="Ẩn bài <?php echo e((string) $product['title']); ?> khỏi sinh viên?">
                    <?php echo csrf_field(); ?>
                    <div class="field">
                        <label for="hide-reason">Lý do ẩn (bắt buộc, hiển thị cho người bán)</label>
                        <textarea class="textarea" id="hide-reason" name="reason" rows="3" maxlength="250" required
                                  placeholder="vd: Đăng mặt hàng cấm theo quy chế trường."></textarea>
                    </div>
                    <?php if ($reports !== []): ?>
                        <div class="field">
                            <label for="hide-report">Gắn với báo cáo (tùy chọn)</label>
                            <select class="select" id="hide-report" name="report_id">
                                <option value="">Không gắn báo cáo</option>
                                <?php foreach ($reports as $report): ?>
                                    <option value="<?php echo (int) $report['report_id']; ?>">
                                        #<?php echo (int) $report['report_id']; ?> ·
                                        <?php echo e(Report::REASON_LABELS[$report['reason']] ?? (string) $report['reason']); ?> ·
                                        <?php echo e(Report::STATUS_LABELS[$report['status']] ?? (string) $report['status']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <button class="btn btn-danger" type="submit">Ẩn bài đăng</button>
                </form>
            <?php } ?>
        </div>
    </div>
</div>

<div class="admin-panel mb-5">
    <div class="admin-panel-head">
        <h2 class="admin-panel-title">Báo cáo bài đăng (<?php echo e((string) count($reports)); ?>)</h2>
        <a class="btn btn-sm btn-ghost" href="<?php echo e(url('/admin/reports')); ?>">Hàng đợi báo cáo</a>
    </div>
    <?php if ($reports === []): ?>
        <div class="admin-panel-body"><p class="mb-0 text-small">Chưa ai báo cáo bài này.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table admin-table">
                <thead><tr><th>#</th><th>Người gửi</th><th>Lý do</th><th>Trạng thái</th><th>Hành động</th><th>Gửi lúc</th></tr></thead>
                <tbody>
                    <?php foreach ($reports as $report): ?>
                        <?php $reportId = (int) $report['report_id']; ?>
                        <tr>
                            <td data-label="Mã"><a href="<?php echo e(url('/admin/reports/' . $reportId)); ?>">#<?php echo $reportId; ?></a></td>
                            <td data-label="Người gửi"><a href="<?php echo e(url('/admin/users/' . (int) $report['reporter_id'])); ?>"><?php echo e((string) $report['reporter_name']); ?></a></td>
                            <td data-label="Lý do"><?php echo e(Report::REASON_LABELS[$report['reason']] ?? (string) $report['reason']); ?></td>
                            <td data-label="Trạng thái"><?php echo e(Report::STATUS_LABELS[$report['status']] ?? (string) $report['status']); ?></td>
                            <td data-label="Hành động"><?php echo e(Report::ACTION_LABELS[$report['action_taken']] ?? '—'); ?></td>
                            <td data-label="Gửi lúc"><?php echo e(format_datetime((string) $report['created_at'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="admin-panel">
    <div class="admin-panel-head">
        <h2 class="admin-panel-title">Giao dịch của bài này</h2>
        <span class="text-small">Chỉ đọc — admin không sửa được giao dịch.</span>
    </div>
    <?php if ($transactions === []): ?>
        <div class="admin-panel-body"><p class="mb-0 text-small">Bài đăng chưa từng tham gia giao dịch nào.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table admin-table">
                <thead><tr><th>Mã</th><th>Người mua</th><th>Người bán</th><th>Trạng thái</th><th>Giá chốt</th><th>Khởi tạo</th></tr></thead>
                <tbody>
                    <?php foreach ($transactions as $row): ?>
                        <tr>
                            <td data-label="Mã"><a href="<?php echo e(url('/admin/transactions/' . (int) $row['transaction_id'])); ?>"><?php echo e((string) $row['transaction_code']); ?></a></td>
                            <td data-label="Người mua"><a href="<?php echo e(url('/admin/users/' . (int) $row['buyer_id'])); ?>"><?php echo e((string) $row['buyer_name']); ?></a></td>
                            <td data-label="Người bán"><a href="<?php echo e(url('/admin/users/' . (int) $row['seller_id'])); ?>"><?php echo e((string) $row['seller_name']); ?></a></td>
                            <td data-label="Trạng thái">
                                <span class="badge <?php echo e(Transaction::STATUS_BADGES[$row['status']] ?? 'badge-muted'); ?>">
                                    <?php echo e(Transaction::STATUS_LABELS[$row['status']] ?? (string) $row['status']); ?>
                                </span>
                            </td>
                            <td data-label="Giá chốt"><?php echo e(money((string) $row['agreed_price'])); ?></td>
                            <td data-label="Khởi tạo"><?php echo e(format_datetime((string) $row['requested_at'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
