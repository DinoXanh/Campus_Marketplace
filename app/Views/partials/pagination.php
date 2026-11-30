<?php

use App\Services\PaginationService;

/**
 * Phân trang dạng ô vuông.
 *
 * @var array<string, mixed> $paginator Kết quả PaginationService::make()
 * @var string|null          $label     Nhãn mô tả, vd "sản phẩm"
 */
$paginator = $paginator ?? [];

if (($paginator['lastPage'] ?? 1) <= 1 && ($paginator['total'] ?? 0) === 0) {
    return;
}

$label = $label ?? 'kết quả';
?>
<nav class="pager" aria-label="Phân trang">
    <p class="pager-info text-small text-muted">
        Hiển thị <?php echo (int) ($paginator['from'] ?? 0); ?>–<?php echo (int) ($paginator['to'] ?? 0); ?>
        trong <?php echo (int) ($paginator['total'] ?? 0); ?> <?php echo e($label); ?>
    </p>

    <ul class="pagination">
        <?php if (($paginator['hasPrevious'] ?? false) && ($paginator['currentPage'] ?? 1) > 2): ?>
            <li><a href="<?php echo e(PaginationService::pageUrl((string) ($paginator['path'] ?? ''), 1, (array) ($paginator['query'] ?? []))); ?>">Đầu</a></li>
        <?php endif; ?>

        <?php if ($paginator['hasPrevious'] ?? false): ?>
            <li>
                <a href="<?php echo e(PaginationService::pageUrl((string) ($paginator['path'] ?? ''), (int) ($paginator['currentPage'] ?? 1) - 1, (array) ($paginator['query'] ?? []))); ?>"
                   rel="prev" aria-label="Trang trước">&laquo;</a>
            </li>
        <?php endif; ?>

        <?php foreach ((array) ($paginator['pages'] ?? []) as $page): ?>
            <?php if ($page === PaginationService::ELLIPSIS): ?>
                <li class="ellipsis"><span><?php echo e((string) $page); ?></span></li>
            <?php elseif ((int) $page === (int) ($paginator['currentPage'] ?? 1)): ?>
                <li class="is-active" aria-current="page"><span><?php echo (int) $page; ?></span></li>
            <?php else: ?>
                <li>
                    <a href="<?php echo e(PaginationService::pageUrl((string) ($paginator['path'] ?? ''), (int) $page, (array) ($paginator['query'] ?? []))); ?>">
                        <?php echo (int) $page; ?>
                    </a>
                </li>
            <?php endif; ?>
        <?php endforeach; ?>

        <?php if ($paginator['hasNext'] ?? false): ?>
            <li>
                <a href="<?php echo e(PaginationService::pageUrl((string) ($paginator['path'] ?? ''), (int) ($paginator['currentPage'] ?? 1) + 1, (array) ($paginator['query'] ?? []))); ?>"
                   rel="next" aria-label="Trang sau">&raquo;</a>
            </li>
        <?php endif; ?>

        <?php if (($paginator['hasNext'] ?? false) && (int) ($paginator['currentPage'] ?? 1) < (int) ($paginator['lastPage'] ?? 1) - 1): ?>
            <li>
                <a href="<?php echo e(PaginationService::pageUrl((string) ($paginator['path'] ?? ''), (int) ($paginator['lastPage'] ?? 1), (array) ($paginator['query'] ?? []))); ?>">Cuối</a>
            </li>
        <?php endif; ?>
    </ul>
</nav>
