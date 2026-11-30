<?php

use App\Core\View;

/**
 * Ảnh của bài đăng trong form đăng bán: chọn nhiều file, xem trước và bấm chọn ảnh đại diện.
 *
 * @var int   $maxImages    giới hạn từ system_settings.max_images_per_product
 * @var int   $alreadyHas   số ảnh bài đăng đang có (form sửa), 0 với form đăng
 * @var array<string, string> $errors
 */
$slots = max(0, (int) $maxImages - (int) ($alreadyHas ?? 0));
?>
<div class="field field-full">
    <label class="label" for="images">Ảnh sản phẩm</label>
    <input class="input<?php echo e(is_invalid($errors, 'images')); ?>" id="images" name="images[]" type="file"
           accept="image/jpeg,image/png,image/webp" multiple
           data-image-input
           data-max-files="<?php echo $slots; ?>"
           data-max-bytes="3145728">
    <p class="hint">
        JPG, PNG hoặc WebP, tối đa 3MB mỗi ảnh. Mỗi bài đăng được nhiều nhất <?php echo (int) $maxImages; ?> ảnh
        <?php if ((int) ($alreadyHas ?? 0) > 0): ?>
            (bài này đã có <?php echo (int) $alreadyHas; ?> ảnh, còn thêm được <?php echo $slots; ?> ảnh).
        <?php else: ?>
            .
        <?php endif; ?>
        Server kiểm tra MIME thật bằng finfo nên file đổi đuôi sẽ bị từ chối.
    </p>
    <?php echo View::partial('partials/field_error', ['field' => 'images', 'errors' => $errors]); ?>

    <div class="image-grid" data-image-preview hidden></div>
    <p class="hint text-muted" data-image-empty>Chưa chọn ảnh nào. Bài đăng cần ít nhất một ảnh; ảnh đầu tiên mặc định là ảnh đại diện.</p>

    <input type="hidden" name="primary_index" value="0" data-primary-index>
</div>
