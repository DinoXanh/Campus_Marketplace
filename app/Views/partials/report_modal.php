<?php

use App\Models\Report;

/**
 * Modal "Báo cáo vi phạm" dùng chung cho trang chi tiết bài đăng và trang hồ sơ người bán.
 *
 * Form gửi POST /reports (một route duy nhất, phân nhánh theo target_type) kèm CSRF; ảnh bằng chứng
 * là input dạng mảng nên không cần JavaScript. Toàn bộ ràng buộc đều khớp định nghĩa trong DB:
 * lý do chỉ lấy từ ENUM reports.reason, mô tả 10..2000 ký tự (chk_report_desc) và tối đa 5 ảnh
 * (chk_report_evidence). Client chỉ gợi ý sớm, cổng thật là trg_reports_bi cộng hai UNIQUE KEY
 * uq_report_open_* chặn báo cáo trùng khi vụ cũ còn mở.
 *
 * @var string $targetType  PRODUCT hoặc USER
 * @var int    $targetId    id bài đăng hoặc id người bị báo cáo
 * @var string $targetLabel dòng mô tả đối tượng trong modal
 * @var string $modalId     id DOM để nút data-modal-open tìm tới
 */
$targetType = in_array((string) ($targetType ?? ''), Report::TARGETS, true) ? (string) $targetType : 'PRODUCT';
$targetId = max(0, (int) ($targetId ?? 0));
$targetLabel = trim((string) ($targetLabel ?? ''));
$modalId = preg_replace('/[^a-z0-9_-]/i', '', (string) ($modalId ?? 'report-modal')) ?: 'report-modal';
$fieldName = $targetType === 'USER' ? 'reported_user_id' : 'product_id';
?>
<div class="modal-backdrop" id="<?php echo e($modalId); ?>" hidden>
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="<?php echo e($modalId); ?>-title">
        <div class="modal-header">
            <h3 class="modal-title" id="<?php echo e($modalId); ?>-title">
                Báo cáo <?php echo e(Report::TARGET_LABELS[$targetType]); ?>
            </h3>
            <button type="button" class="toast-close" data-modal-close aria-label="Đóng">&times;</button>
        </div>
        <form method="post" action="<?php echo e(url('reports')); ?>" enctype="multipart/form-data" data-disable-on-submit>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="target_type" value="<?php echo e($targetType); ?>">
            <input type="hidden" name="<?php echo e($fieldName); ?>" value="<?php echo $targetId; ?>">
            <div class="modal-body">
                <?php if ($targetLabel !== ''): ?>
                    <p class="hint mb-4">
                        Đối tượng: <strong><?php echo e($targetLabel); ?></strong>
                        · mã <?php echo e($targetType === 'USER' ? 'USER #' : 'PRODUCT #'); ?><?php echo $targetId; ?>
                    </p>
                <?php endif; ?>

                <div class="field">
                    <label class="label" for="<?php echo e($modalId); ?>-reason">Lý do báo cáo</label>
                    <select class="select" id="<?php echo e($modalId); ?>-reason" name="reason" required>
                        <option value="">- Chọn một lý do -</option>
                        <?php foreach (Report::REASONS as $reason): ?>
                            <option value="<?php echo e($reason); ?>"><?php echo e(Report::REASON_LABELS[$reason]); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="hint">Quản trị viên chỉ xử lý theo các nhóm vi phạm có sẵn trong hệ thống.</p>
                </div>

                <div class="field">
                    <label class="label" for="<?php echo e($modalId); ?>-desc">Mô tả thêm (tối thiểu 10 ký tự)</label>
                    <textarea class="textarea" id="<?php echo e($modalId); ?>-desc" name="description" rows="4"
                              minlength="<?php echo Report::MIN_DESCRIPTION; ?>"
                              maxlength="<?php echo Report::MAX_DESCRIPTION; ?>" required
                              placeholder="Chuyện gì đã xảy ra, bạn đã kiểm tra gì, hẹn giao dịch lúc nào..."></textarea>
                    <p class="hint">
                        <?php echo Report::MAX_DESCRIPTION; ?> ký tự tối đa. Đừng dán số điện thoại hay địa chỉ nhà;
                        tin nhắn riêng đã có trong hội thoại nên quản trị viên xem được.
                    </p>
                </div>

                <fieldset class="field">
                    <legend class="label">Ảnh bằng chứng (tùy chọn, tối đa <?php echo Report::MAX_EVIDENCE; ?> ảnh)</legend>
                    <?php for ($slot = 0; $slot < Report::MAX_EVIDENCE; $slot++): ?>
                        <div class="upload-row">
                            <label class="sr-only" for="<?php echo e($modalId); ?>-evidence-<?php echo $slot; ?>">
                                Ảnh bằng chứng <?php echo $slot + 1; ?>
                            </label>
                            <input class="input" id="<?php echo e($modalId); ?>-evidence-<?php echo $slot; ?>"
                                   type="file" name="evidence[]" accept="image/jpeg,image/png,image/webp">
                        </div>
                    <?php endfor; ?>
                    <p class="hint">
                        Mỗi ảnh tối đa 2MB, chỉ nhận JPG/PNG/WebP và được kiểm tra bằng nội dung thật của file.
                        Ảnh sẽ lưu riêng, không hiển thị công khai.
                    </p>
                </fieldset>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-ghost" data-modal-close>Không gửi nữa</button>
                <button type="submit" class="btn btn-danger">Gửi báo cáo</button>
            </div>
        </form>
    </div>
</div>
