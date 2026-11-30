<?php

use App\Models\Transaction;

/**
 * Modal vuông "Gửi yêu cầu mua" trên trang chi tiết bài đăng (Giai đoạn 5).
 *
 * Giá đề nghị mặc định đúng bằng giá niêm yết. Bài tắt thương lượng (is_negotiable = 0) hiển thị
 * giá ở ô read-only: trị vẫn gửi đi và bằng giá niêm yết nên hợp lệ, còn DB (trg_transactions_bi)
 * là nơi chặn thật nếu ai đó sửa giá trong DevTools.
 *
 * Form là POST thường nên trình duyệt tắt JS vẫn mua được; app.js chỉ lo việc mở/đóng modal.
 *
 * @var array<string, mixed> $product
 */
$productId = (int) $product['product_id'];
$price = (int) $product['price'];
$negotiable = (int) ($product['is_negotiable'] ?? 1) === 1;
?>
<div class="modal-backdrop" id="purchase-modal" hidden>
    <div class="modal modal-purchase" role="dialog" aria-modal="true" aria-labelledby="purchase-modal-title">
        <div class="modal-header">
            <h3 class="modal-title" id="purchase-modal-title">Gửi yêu cầu mua</h3>
            <button type="button" class="toast-close" data-modal-close aria-label="Đóng">&times;</button>
        </div>

        <form method="post" action="<?php echo e(url('products/' . $productId . '/purchase')); ?>" data-disable-on-submit>
            <?php echo csrf_field(); ?>

            <div class="modal-body">
                <p class="purchase-summary">
                    <strong><?php echo e((string) $product['title']); ?></strong>
                    <span><?php echo $price > 0 ? e(money($price)) : 'Liên hệ / Cho không'; ?></span>
                </p>

                <div class="field">
                    <label class="label" for="purchase-offer">Giá bạn đề nghị (₫)</label>
                    <input class="input" id="purchase-offer" name="offer" type="text" inputmode="numeric"
                           value="<?php echo e(number_format($price, 0, ',', '.')); ?>"
                        <?php echo $negotiable ? '' : 'readonly'; ?>
                           placeholder="1.500.000">
                    <p class="hint">
                        <?php echo $negotiable
                            ? 'Để nguyên giá niêm yết hoặc đề nghị mức khác; người bán có thể chốt lại trong phần điều khoản.'
                            : 'Bài đăng này không cho trả giá, nên yêu cầu mua luôn ghi đúng giá niêm yết.'; ?>
                    </p>
                </div>

                <div class="field">
                    <label class="label" for="purchase-method">Phương thức thanh toán</label>
                    <select class="select" id="purchase-method" name="payment_method">
                        <?php foreach (Transaction::METHODS as $methodValue): ?>
                            <option value="<?php echo e($methodValue); ?>">
                                <?php echo e(Transaction::METHOD_LABELS[$methodValue]); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="hint">"Thanh toán sandbox" là cổng giả lập để thử luồng, không trừ tiền thật và không nhập số thẻ.</p>
                </div>

                <div class="field">
                    <label class="label" for="purchase-note">Ghi chú cho người bán (tùy chọn)</label>
                    <textarea class="textarea" id="purchase-note" name="note" rows="3" maxlength="500"
                              placeholder="Ví dụ: bạn có thể giao buổi chiều tại thư viện không?"></textarea>
                </div>

                <p class="hint mb-0">
                    Gửi yêu cầu là bạn xác nhận sẽ có mặt tại điểm hẹn sau khi hai bên chốt. Nếu đổi ý,
                    hãy hủy giao dịch sớm để người bán mở bán lại.
                </p>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-ghost" data-modal-close>Chưa mua nữa</button>
                <button type="submit" class="btn btn-primary">Gửi yêu cầu mua</button>
            </div>
        </form>
    </div>
</div>
