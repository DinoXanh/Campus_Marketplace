<?php

/**
 * Các <option> của danh mục cấp 2, render độc lập để JS nạp khi người dùng đổi danh mục cha.
 *
 * @var array<int, array<string, mixed>> $children
 * @var int                              $selected
 */
$selected = (int) ($selected ?? 0);
?>
<option value="">— Không chọn —</option>
<?php foreach ($children as $child): ?>
    <?php $childId = (int) $child['category_id']; ?>
    <option value="<?php echo $childId; ?>" <?php echo $childId === $selected ? 'selected' : ''; ?>>
        <?php echo e((string) $child['name']); ?>
    </option>
<?php endforeach; ?>
