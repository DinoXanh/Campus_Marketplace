<?php

use App\Services\AdminGrid;

/**
 * Ô tiêu đề có link sắp xếp cho bảng admin (không cần JS: mỗi lần bấm là một GET).
 *
 * @var AdminGrid    $grid
 * @var string       $path   Đường dẫn trang, vd /admin/users
 * @var array<string, mixed> $query Bộ lọc hiện tại
 * @var string       $key    Khóa sort của cột
 * @var string       $label  Nhãn hiển thị
 * @var string       $sort   Khóa đang sắp xếp
 * @var string       $dir    Hướng đang sắp xếp
 */
$grid = $grid ?? null;
$key = (string) ($key ?? '');
$label = (string) ($label ?? '');
$sort = (string) ($sort ?? '');
$dir = (string) ($dir ?? 'desc');
$isOn = $grid instanceof AdminGrid && $key !== '' && $sort === $key;
$arrow = $isOn ? ($dir === 'asc' ? '↑' : '↓') : '↕';

$link = $grid instanceof AdminGrid
    ? $grid->sortUrl((string) ($path ?? ''), is_array($query ?? null) ? $query : [], $key, $sort, $dir)
    : '';

?>
<?php if ($link === ''): ?>
    <span><?php echo e($label); ?></span>
<?php else: ?>
    <a class="th-sort<?php echo $isOn ? ' is-on' : ''; ?>"
       href="<?php echo e($link); ?>"
       aria-label="Sắp xếp theo <?php echo e($label); ?> <?php echo $dir === 'asc' && $isOn ? 'tăng dần' : 'giảm dần'; ?>">
        <?php echo e($label); ?><span class="th-sort-arrow" aria-hidden="true"><?php echo e($arrow); ?></span>
    </a>
<?php endif; ?>
