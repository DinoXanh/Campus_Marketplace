<?php

use App\Models\Setting;

/**
 * /admin/settings - tám khóa nghiệp vụ trong bảng system_settings.
 *
 * Cột setting_value là JSON có CHECK json_valid, nên form chỉ gửi số nguyên và Setting::write tự
 * json_encode khi ghi; fn_setting_int đọc lại cùng một nguồn cho cả PHP lẫn thủ tục. Một khóa nằm ngoài
 * khoảng sẽ bị Validator chặn trước khi ghi, vì thế toàn bộ tám ô phải hợp lệ thì mới có dòng nào đổi
 * - không có trạng thái "lưu nửa cụm". Mỗi khóa đổi đều ghi admin_logs action SETTING_UPDATE.
 *
 * @var array<int, array<string, mixed>> $rows
 * @var array<string, int|null> $current
 * @var array<string, array<string, mixed>> $definitions
 */
$stored = [];

foreach ($rows as $row) {
    $stored[(string) $row['setting_key']] = $row;
}

$extras = array_diff(array_keys($stored), array_keys(Setting::DEFINITIONS));
$missing = array_diff(array_keys(Setting::DEFINITIONS), array_keys($stored));
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Cấu hình hệ thống</h1>
        <p class="page-head-sub">
            Tám khóa nghiệp vụ mà các thủ tục đang đọc qua <code>fn_setting_int</code>. Đổi giá trị là ảnh
            hưởng ngay tới đăng nhập, bài đăng, giao dịch và đánh giá.
        </p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('/admin/logs?action=SETTING_UPDATE')); ?>">Xem nhật ký đổi cấu hình</a>
</div>

<?php if ($extras !== []): ?>
    <div class="admin-panel mb-4">
        <div class="admin-panel-body">
            <p class="text-small mb-0">
                <span class="badge badge-warning">Chú ý</span>
                Bảng system_settings có khóa ngoài danh sách định nghĩa:
                <?php echo e(implode(', ', $extras)); ?>. Khóa lạ không có khoảng hợp lệ nên form này không sửa được.
            </p>
        </div>
    </div>
<?php endif; ?>

<form class="admin-panel" method="post" action="<?php echo e(url('/admin/settings')); ?>">
    <?php echo csrf_field(); ?>
    <div class="admin-panel-head">
        <h2 class="admin-panel-title">Giá trị đang dùng</h2>
        <span class="text-small text-muted">số nguyên, chặn ngoài khoảng cả ở form lẫn trong model</span>
    </div>
    <div class="admin-panel-body">
        <div class="form-grid">
            <?php foreach (Setting::DEFINITIONS as $key => $definition): ?>
                <?php
                $value = $current[$key] ?? null;
                $row = $stored[$key] ?? null;
                ?>
                <label class="field">
                    <span><?php echo e((string) $definition['label']); ?></span>
                    <input class="input" type="number" name="<?php echo e($key); ?>"
                           value="<?php echo $value === null ? '' : e((string) $value); ?>"
                           min="<?php echo e((string) $definition['min']); ?>"
                           max="<?php echo e((string) $definition['max']); ?>"
                           step="1" required
                           inputmode="numeric"
                           aria-describedby="<?php echo e($key); ?>-hint">
                    <span class="hint" id="<?php echo e($key); ?>-hint">
                        Từ <?php echo e((string) $definition['min']); ?> đến <?php echo e((string) $definition['max']); ?>
                        <?php echo e((string) $definition['unit']); ?>.
                        <?php if ($value === null): ?>
                            Đang thiếu trong DB - hãy nhập giá trị để tạo dòng.
                        <?php elseif ($row !== null && trim((string) ($row['description'] ?? '')) !== ''): ?>
                            <?php echo e((string) $row['description']); ?>
                        <?php endif; ?>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>

        <?php if ($missing !== []): ?>
            <p class="text-small mt-4 mb-0">
                <?php echo e(count($missing)); ?> khóa chưa có dòng trong system_settings
                (<?php echo e(implode(', ', $missing)); ?>). Gửi form sẽ INSERT chúng với giá trị vừa nhập.
            </p>
        <?php endif; ?>

        <div class="admin-actions mt-4">
            <button class="btn btn-primary" type="submit"
                    data-confirm="Lưu cấu hình hệ thống? Giá trị mới áp dụng ngay cho mọi người dùng và được ghi vào nhật ký quản trị.">
                Lưu cấu hình
            </button>
            <a class="btn btn-ghost" href="<?php echo e(url('/admin/settings')); ?>">Khôi phục giá trị đang lưu</a>
        </div>
    </div>
</form>

<div class="admin-panel mt-5">
    <div class="admin-panel-head">
        <h2 class="admin-panel-title">Nguyên bản trong DB</h2>
        <span class="text-small text-muted">chỉ đọc</span>
    </div>
    <div class="admin-panel-body">
        <div class="table-wrap">
            <table class="table admin-table">
                <thead>
                    <tr>
                        <th scope="col">Khóa</th>
                        <th scope="col">setting_value</th>
                        <th scope="col">Khoảng hợp lệ</th>
                        <th scope="col">Mô tả</th>
                        <th scope="col">Cập nhật lúc</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $key = (string) $row['setting_key'];
                        $definition = Setting::DEFINITIONS[$key] ?? null;
                        ?>
                        <tr>
                            <td data-label="Khóa"><code><?php echo e($key); ?></code></td>
                            <td data-label="setting_value"><code><?php echo e((string) $row['setting_value']); ?></code></td>
                            <td data-label="Khoảng hợp lệ">
                                <?php echo $definition === null
                                    ? '—'
                                    : e((string) $definition['min'] . '-' . $definition['max'] . ' ' . $definition['unit']); ?>
                            </td>
                            <td data-label="Mô tả"><?php echo e(trim((string) ($row['description'] ?? '')) === '' ? '—' : (string) $row['description']); ?></td>
                            <td data-label="Cập nhật lúc">
                                <?php echo $row['updated_at'] === null ? '—' : e(format_datetime((string) $row['updated_at'])); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
