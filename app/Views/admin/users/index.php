<?php

use App\Core\View;
use App\Models\User;
use App\Services\AdminGrid;

/**
 * Bảng tài khoản /admin/users: tìm kiếm, lọc, sắp xếp, phân trang, xuất CSV.
 *
 * Khóa/mở khóa không đặt ở đây: lý do bắt buộc nên admin phải vào trang chi tiết, nơi thấy cả bài
 * đăng và giao dịch của người dùng trước khi quyết định.
 *
 * @var array<int, array<string, mixed>> $items
 * @var int $total
 * @var array<string, int> $statusCounts
 * @var array<int, array<string, mixed>> $domains
 * @var array<string, mixed> $filters
 * @var AdminGrid $grid
 * @var string $sortKey
 * @var string $sortDir
 * @var array<string, mixed> $gridQuery
 * @var array<string, mixed> $paginator
 */
$path = '/admin/users';
$n = static fn (mixed $value): string => number_format((int) $value, 0, ',', '.');
$q = static fn (array $extra = []): string => url($path) . '?' . http_build_query($gridQuery + $extra);
$export = static fn (): string => url($path . '/export') . ($gridQuery === [] ? '' : '?' . http_build_query($gridQuery));
$th = static fn (string $key, string $label): string => View::partial('admin/partials/sort', [
    'grid' => $grid, 'path' => $path, 'query' => $gridQuery, 'key' => $key, 'label' => $label,
    'sort' => $sortKey, 'dir' => $sortDir,
]);
$status = strtoupper((string) ($filters['status'] ?? ''));
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Tài khoản</h1>
        <p class="page-head-sub"><?php echo e($n($total)); ?> kết quả. Khóa tài khoản phải nhập lý do và thực hiện ở trang chi tiết.</p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e($export()); ?>">
        Xuất CSV <?php echo e($n(min($total, AdminGrid::EXPORT_LIMIT))); ?> dòng
    </a>
</div>

<div class="chip-row mb-4">
    <?php foreach (['ALL' => 'Tất cả', 'ACTIVE' => 'Đang hoạt động', 'UNVERIFIED' => 'Chưa xác minh', 'LOCKED' => 'Bị khóa'] as $chipKey => $chipLabel): ?>
        <a class="chip<?php echo $status === $chipKey ? ' is-active' : ''; ?>"
           href="<?php echo e($chipKey === 'ALL' ? url($path) : $q(['status' => $chipKey])); ?>">
            <?php echo e($chipLabel); ?> · <?php echo e($n((int) ($statusCounts[$chipKey] ?? 0))); ?>
        </a>
    <?php endforeach; ?>
</div>

<form class="admin-toolbar" method="get" action="<?php echo e(url($path)); ?>">
    <label class="field">
        <span>Tìm kiếm</span>
        <input class="input" type="search" name="q" value="<?php echo e((string) ($filters['q'] ?? '')); ?>"
               placeholder="email, họ tên hoặc mã sinh viên">
    </label>
    <label class="field">
        <span>Trạng thái</span>
        <select class="select" name="status">
            <option value="">Mọi trạng thái</option>
            <?php foreach (User::STATUS_LABELS as $value => $label): ?>
                <option value="<?php echo e($value); ?>"<?php echo $status === $value ? ' selected' : ''; ?>><?php echo e($label); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">
        <span>Vai trò</span>
        <select class="select" name="role">
            <option value="">Mọi vai trò</option>
            <?php foreach (User::ROLE_LABELS as $value => $label): ?>
                <option value="<?php echo e($value); ?>"<?php echo strtoupper((string) ($filters['role'] ?? '')) === $value ? ' selected' : ''; ?>><?php echo e($label); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">
        <span>Trường</span>
        <select class="select" name="domain">
            <option value="">Mọi trường</option>
            <?php foreach ($domains as $domain): ?>
                <option value="<?php echo (int) $domain['domain_id']; ?>"<?php echo (int) ($filters['domain'] ?? 0) === (int) $domain['domain_id'] ? ' selected' : ''; ?>>
                    <?php echo e((string) $domain['university_name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <button class="btn btn-primary" type="submit">Lọc</button>
    <?php if ($gridQuery !== []): ?>
        <a class="btn btn-ghost" href="<?php echo e(url($path)); ?>">Xóa lọc</a>
    <?php endif; ?>
</form>

<?php if ($items === []): ?>
    <?php echo View::partial('partials/empty_state', [
        'emptyTitle' => 'Không có tài khoản nào khớp bộ lọc',
        'emptyText' => 'Thử xóa bớt điều kiện lọc hoặc tìm theo email.',
        'emptyIcon' => 'user',
    ]); ?>
<?php else: ?>
    <div class="table-wrap">
        <table class="table admin-table">
            <thead>
                <tr>
                    <th><?php echo $th('user_id', 'ID'); ?></th>
                    <th><?php echo $th('full_name', 'Người dùng'); ?></th>
                    <th><?php echo $th('email', 'Email'); ?></th>
                    <th><?php echo $th('status', 'Trạng thái'); ?></th>
                    <th><?php echo $th('role', 'Vai trò'); ?></th>
                    <th><?php echo $th('products', 'Bài'); ?></th>
                    <th><?php echo $th('transactions', 'Giao dịch'); ?></th>
                    <th><?php echo $th('last_login', 'Đăng nhập cuối'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $row): ?>
                    <?php $userId = (int) $row['user_id']; ?>
                    <tr>
                        <td data-label="ID">#<?php echo $userId; ?></td>
                        <td data-label="Người dùng">
                            <a href="<?php echo e(url('/admin/users/' . $userId)); ?>"><?php echo e((string) $row['full_name']); ?></a>
                            <?php if (trim((string) ($row['student_code'] ?? '')) !== ''): ?>
                                <span class="cell-sub"><?php echo e((string) $row['student_code']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Email">
                            <?php echo e((string) $row['email']); ?>
                            <span class="cell-sub"><?php echo e(trim((string) ($row['university_name'] ?? '')) === '' ? 'Chưa gán trường' : (string) $row['university_name']); ?></span>
                        </td>
                        <td data-label="Trạng thái">
                            <span class="badge <?php echo e(User::STATUS_BADGES[$row['status']] ?? 'badge-muted'); ?>">
                                <?php echo e(User::STATUS_LABELS[$row['status']] ?? (string) $row['status']); ?>
                            </span>
                            <?php if (trim((string) ($row['locked_reason'] ?? '')) !== ''): ?>
                                <span class="cell-sub"><?php echo e((string) $row['locked_reason']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Vai trò"><?php echo e(User::ROLE_LABELS[$row['role']] ?? (string) $row['role']); ?></td>
                        <td data-label="Bài đăng"><?php echo e($n($row['product_count'])); ?></td>
                        <td data-label="Giao dịch"><?php echo e($n($row['transaction_count'])); ?></td>
                        <td data-label="Đăng nhập cuối"><?php echo $row['last_login_at'] === null ? '—' : e(format_datetime((string) $row['last_login_at'])); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php echo View::partial('partials/pagination', ['paginator' => $paginator, 'label' => 'tài khoản']); ?>
<?php endif; ?>
