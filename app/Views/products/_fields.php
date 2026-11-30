<?php

use App\Core\View;

/**
 * Các trường thông tin của bài đăng, dùng chung cho form đăng bán và form sửa bài.
 *
 * @var array<string, mixed>             $values          giá trị hiển thị (dữ liệu nhập lại hoặc dữ liệu trong DB)
 * @var array<string, string>            $errors
 * @var array<int, array<string, mixed>> $parents         danh mục cấp 1
 * @var array<int, array<string, mixed>> $children        danh mục cấp 2 của danh mục cha đang chọn
 * @var int                              $selectedParent
 * @var int                              $selectedChild
 * @var array<string, string>            $conditions      nhãn item_condition theo ENUM
 * @var bool                             $lockMain        khóa giá + nội dung chính khi bài đang có giao dịch
 * @var string                           $lockReason
 */
// Trường khóa dùng readonly (không dùng disabled) để giá trị cũ vẫn được gửi lên và server đối chiếu được.
$negotiable = (string) ($values['is_negotiable'] ?? '1');
$lockMain = $lockMain ?? false;
$lockReason = (string) ($lockReason ?? '');
$lockAttr = static fn (bool $locked, bool $required): string => $locked ? 'readonly' : ($required ? 'required' : '');
?>
<div class="form-grid">
    <div class="field field-full">
        <label class="label" for="title">Tên sản phẩm</label>
        <input class="input<?php echo e(is_invalid($errors, 'title')); ?>" id="title" name="title" type="text"
               value="<?php echo e((string) ($values['title'] ?? '')); ?>" maxlength="200"
               <?php echo $lockAttr($lockMain, true); ?>>
        <p class="hint">5 - 200 ký tự. Không ghi số điện thoại hay đường dẫn trang khác trong tiêu đề.</p>
        <?php if ($lockMain): ?>
            <p class="hint text-muted">Bài đang có giao dịch chưa hoàn thành nên tiêu đề, mô tả và giá bị khóa ô nhập.</p>
        <?php endif; ?>
        <?php echo View::partial('partials/field_error', ['field' => 'title', 'errors' => $errors]); ?>
    </div>

    <div class="field">
        <label class="label" for="price">Giá bán (VND)</label>
        <div class="input-group">
            <input class="input<?php echo e(is_invalid($errors, 'price')); ?>" id="price" name="price" type="text"
                   inputmode="numeric" value="<?php echo e((string) ($values['price'] ?? '')); ?>"
                   placeholder="150000" <?php echo $lockAttr($lockMain, true); ?>>
            <span class="addon">₫</span>
        </div>
        <p class="hint">Số nguyên VND không âm, ví dụ 150000 hoặc 150.000. Nhập 0 nếu bạn cho không.</p>
        <?php echo View::partial('partials/field_error', ['field' => 'price', 'errors' => $errors]); ?>
    </div>

    <div class="field">
        <label class="label" for="item_condition">Tình trạng sử dụng</label>
        <select class="select<?php echo e(is_invalid($errors, 'item_condition')); ?>" id="item_condition"
                name="item_condition" required>
            <?php foreach ($conditions as $enumValue => $conditionLabel): ?>
                <option value="<?php echo e((string) $enumValue); ?>"
                    <?php echo (string) ($values['item_condition'] ?? '') === (string) $enumValue ? ' selected' : ''; ?>>
                    <?php echo e((string) $conditionLabel); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php echo View::partial('partials/field_error', ['field' => 'item_condition', 'errors' => $errors]); ?>
    </div>

    <div class="field">
        <label class="label" for="category_parent_id">Danh mục</label>
        <select class="select<?php echo e(is_invalid($errors, 'category_parent_id')); ?>" id="category_parent_id"
                name="category_parent_id" data-category-parent required>
            <option value="">— Chọn danh mục cha —</option>
            <?php foreach ($parents as $parent): ?>
                <?php $parentId = (int) $parent['category_id']; ?>
                <option value="<?php echo $parentId; ?>" <?php echo $parentId === (int) $selectedParent ? 'selected' : ''; ?>>
                    <?php echo e((string) $parent['name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php echo View::partial('partials/field_error', ['field' => 'category_parent_id', 'errors' => $errors]); ?>
    </div>

    <div class="field">
        <label class="label" for="category_child_id">Danh mục con</label>
        <select class="select<?php echo e(is_invalid($errors, 'category_child_id')); ?>" id="category_child_id"
                name="category_child_id" data-category-child>
            <?php echo View::partial('products/category_options', [
                'children' => $children,
                'selected' => (int) $selectedChild,
            ]); ?>
        </select>
        <p class="hint">Danh mục cha không có danh mục con thì bài đăng dùng trực tiếp danh mục cha.</p>
        <?php echo View::partial('partials/field_error', ['field' => 'category_child_id', 'errors' => $errors]); ?>
    </div>

    <div class="field field-full">
        <label class="label" for="description">Mô tả</label>
        <textarea class="textarea<?php echo e(is_invalid($errors, 'description')); ?>" id="description"
                  name="description" rows="6" maxlength="5000" <?php echo $lockAttr($lockMain, false); ?>><?php echo e((string) ($values['description'] ?? '')); ?></textarea>
        <p class="hint">Nêu rõ nguồn gốc, lỗi còn lại, phụ kiện kèm theo. Tối đa 5000 ký tự.</p>
        <?php echo View::partial('partials/field_error', ['field' => 'description', 'errors' => $errors]); ?>
    </div>

    <div class="field">
        <span class="label">Cho phép thương lượng giá?</span>
        <div class="radio-row">
            <label class="check">
                <input type="radio" name="is_negotiable" value="1" <?php echo $negotiable === '1' ? 'checked' : ''; ?>>
                <span>Có</span>
            </label>
            <label class="check">
                <input type="radio" name="is_negotiable" value="0" <?php echo $negotiable === '0' ? 'checked' : ''; ?>>
                <span>Không</span>
            </label>
        </div>
        <?php echo View::partial('partials/field_error', ['field' => 'is_negotiable', 'errors' => $errors]); ?>
    </div>

    <div class="field">
        <label class="label" for="location_text">Nơi giao dịch</label>
        <input class="input<?php echo e(is_invalid($errors, 'location_text')); ?>" id="location_text"
               name="location_text" type="text" maxlength="255"
               value="<?php echo e((string) ($values['location_text'] ?? '')); ?>" placeholder="Cơ sở 1, trường A">
        <?php echo View::partial('partials/field_error', ['field' => 'location_text', 'errors' => $errors]); ?>
    </div>

    <div class="field">
        <label class="label" for="latitude">Vĩ độ <span class="text-muted">(tùy chọn)</span></label>
        <input class="input<?php echo e(is_invalid($errors, 'latitude')); ?>" id="latitude" name="latitude"
               type="text" inputmode="decimal" maxlength="20" value="<?php echo e((string) ($values['latitude'] ?? '')); ?>"
               placeholder="10.7626">
        <?php echo View::partial('partials/field_error', ['field' => 'latitude', 'errors' => $errors]); ?>
    </div>

    <div class="field">
        <label class="label" for="longitude">Kinh độ <span class="text-muted">(tùy chọn)</span></label>
        <input class="input<?php echo e(is_invalid($errors, 'longitude')); ?>" id="longitude" name="longitude"
               type="text" inputmode="decimal" maxlength="20" value="<?php echo e((string) ($values['longitude'] ?? '')); ?>"
               placeholder="106.6602">
        <p class="hint">Vĩ độ và kinh độ phải nhập theo cặp hoặc bỏ trống cả hai.</p>
        <?php echo View::partial('partials/field_error', ['field' => 'longitude', 'errors' => $errors]); ?>
    </div>
</div>

<?php if ($lockReason !== ''): ?>
    <div class="alert alert-warning">
        <span><?php echo e($lockReason); ?></span>
    </div>
<?php endif; ?>
