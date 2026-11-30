<?php

use App\Core\View;
use App\Models\Product;
use App\Services\SearchFilters;

/**
 * Bảng bộ lọc của trang tìm kiếm. Form GET về /products nên mọi lựa chọn nằm hẳn trên URL:
 * sao chép link, bấm quay lại hay chia sẻ đều giữ nguyên kết quả.
 *
 * @var SearchFilters             $filters
 * @var array<int, array<string, mixed>> $categoryTree
 * @var array<int, array<string, mixed>> $meetPoints
 */
$filters = $filters ?? null;
$categoryTree = is_array($categoryTree ?? null) ? $categoryTree : [];
$meetPoints = is_array($meetPoints ?? null) ? $meetPoints : [];

if (!$filters instanceof SearchFilters) {
    return;
}
?>
<form class="filters" method="get" action="<?php echo e(url('products')); ?>" data-filter-form>
    <div>
        <h2 class="filters-title">Bộ lọc tìm kiếm</h2>

        <div class="field">
            <label class="label" for="filter-q">Từ khóa</label>
            <input class="input" id="filter-q" type="search" name="q" maxlength="200"
                   placeholder="giao trinh, xe dap..." value="<?php echo e($filters->keyword()); ?>">
            <span class="hint">Không cần gõ dấu, hệ thống tự bỏ dấu khi so khớp.</span>
        </div>

        <div class="field">
            <label class="label" for="filter-cat">Danh mục</label>
            <select class="select" id="filter-cat" name="cat" data-filter-category>
                <option value="0">Tất cả danh mục</option>
                <?php foreach ($categoryTree as $parent): ?>
                    <optgroup label="<?php echo e((string) $parent['name']); ?>">
                        <option value="<?php echo (int) $parent['category_id']; ?>"
                            <?php echo $filters->categoryId() === (int) $parent['category_id'] ? 'selected' : ''; ?>>
                            <?php echo e((string) $parent['name']); ?> (<?php echo (int) $parent['branch_count']; ?>)
                        </option>
                        <?php foreach ((array) $parent['children'] as $child): ?>
                            <option value="<?php echo (int) $child['category_id']; ?>"
                                <?php echo $filters->categoryId() === (int) $child['category_id'] ? 'selected' : ''; ?>>
                                <?php echo e((string) $child['name']); ?> (<?php echo (int) $child['selling_count']; ?>)
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div>
        <h3 class="filters-title">Khoảng giá</h3>
        <div class="price-range">
            <div class="field">
                <label class="label" for="filter-min">Từ (đ)</label>
                <input class="input" id="filter-min" type="text" inputmode="numeric" name="min" maxlength="12"
                       placeholder="0" value="<?php echo $filters->minPrice() === null ? '' : e(money($filters->minPrice(), false)); ?>">
            </div>
            <div class="field">
                <label class="label" for="filter-max">Đến (đ)</label>
                <input class="input" id="filter-max" type="text" inputmode="numeric" name="max" maxlength="12"
                       placeholder="VD: 500.000" value="<?php echo $filters->maxPrice() === null ? '' : e(money($filters->maxPrice(), false)); ?>">
            </div>
        </div>
        <span class="hint" data-price-hint></span>
    </div>

    <fieldset class="filter-set">
        <legend class="filters-title">Tình trạng</legend>
        <?php foreach (Product::CONDITION_LABELS as $value => $label): ?>
            <label class="check">
                <input type="checkbox" name="cond[]" value="<?php echo e($value); ?>"
                    <?php echo $filters->hasCondition($value) ? 'checked' : ''; ?>>
                <span><?php echo e($label); ?></span>
            </label>
        <?php endforeach; ?>
    </fieldset>

    <fieldset class="filter-set">
        <legend class="filters-title">Sắp xếp</legend>
        <label class="sr-only" for="filter-sort">Sắp xếp kết quả tìm kiếm</label>
        <select class="select" id="filter-sort" name="sort" data-filter-sort>
            <?php foreach (SearchFilters::SORTS as $value => $label): ?>
                <option value="<?php echo e($value); ?>"
                    <?php echo $filters->sort() === $value ? 'selected' : ''; ?>>
                    <?php echo e($label); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <span class="hint">"Gần tôi nhất" cần chọn một điểm hẹn bên dưới.</span>
    </fieldset>

    <fieldset class="filter-set">
        <legend class="filters-title">Khoảng cách</legend>
        <label class="label" for="filter-point">Điểm hẹn tham chiếu</label>
        <select class="select" id="filter-point" name="point" data-filter-point>
            <option value="0">Không dùng khoảng cách</option>
            <?php foreach ($meetPoints as $point): ?>
                <option value="<?php echo (int) $point['point_id']; ?>"
                    <?php echo $filters->pointId() === (int) $point['point_id'] ? 'selected' : ''; ?>>
                    <?php echo e((string) $point['name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <label class="label mt-4" for="filter-radius">Trong bán kính</label>
        <select class="select" id="filter-radius" name="radius">
            <option value="">Bất kỳ</option>
            <?php foreach ([1, 2, 5, 10] as $km): ?>
                <option value="<?php echo $km; ?>"
                    <?php echo $filters->radiusKm() !== null && abs((float) $filters->radiusKm() - $km) < 0.001 ? 'selected' : ''; ?>>
                    <?php echo $km; ?> km
                </option>
            <?php endforeach; ?>
        </select>
    </fieldset>

    <div class="filter-actions">
        <button class="btn btn-primary btn-block" type="submit">
            <?php echo View::partial('partials/icon', ['name' => 'search', 'size' => 16]); ?>
            <span>Áp dụng bộ lọc</span>
        </button>
        <?php if ($filters->hasAny()): ?>
            <a class="btn btn-ghost btn-block" href="<?php echo e(url('products')); ?>">Xóa toàn bộ lọc</a>
        <?php endif; ?>
    </div>
</form>
