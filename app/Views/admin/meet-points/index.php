<?php

use App\Core\View;
use App\Models\MeetPoint;

/**
 * /admin/meet-points — điểm hẹn gợi ý của từng trường, chọn tọa độ ngay trên bản đồ vuông.
 *
 * is_suggested = 1 thì buộc phải chọn trường (trigger ép point_type thuộc domain); is_suggested = 0
 * Model sẽ đổi point_type thành CUSTOM. Danh sách điểm của trường đang lọc được vẽ luôn lên bản đồ để
 * admin không đặt hai điểm trùng nhau. Xóa bị chặn nếu điểm đã dùng trong giao dịch.
 *
 * @var array<int, array<string, mixed>> $items
 * @var array<int, array<string, mixed>> $domains
 * @var array<string, mixed>|null $editing
 * @var array<string, mixed>|null $campus
 * @var array<string, mixed> $filters
 * @var array<string, string> $types
 */
$editingId = $editing === null ? 0 : (int) $editing['point_id'];
$action = $editingId > 0 ? '/admin/meet-points/' . $editingId : '/admin/meet-points';
$domainFilter = (int) ($filters['domain'] ?? 0);
/* Đang sửa thì ưu tiên trường của điểm hẹn, nếu không thì theo bộ lọc, để bản đồ căn đúng tâm. */
$formDomainId = $editingId > 0 ? (int) ($editing['domain_id'] ?? 0) : $domainFilter;
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Điểm hẹn</h1>
        <p class="page-head-sub"><?php echo e((string) count($items)); ?> điểm hẹn. Sinh viên chỉ chọn điểm thuộc đúng trường của mình khi xác nhận giao dịch.</p>
    </div>
    <div class="admin-actions">
        <a class="btn btn-secondary" href="<?php echo e(url('/admin/domains')); ?>">Tên miền trường</a>
        <?php if ($editingId > 0): ?>
            <a class="btn btn-ghost" href="<?php echo e(url('/admin/meet-points')); ?>">Hủy sửa</a>
        <?php endif; ?>
    </div>
</div>

<div class="admin-panel mb-5">
    <div class="admin-panel-head">
        <h2 class="admin-panel-title"><?php echo $editingId > 0 ? 'Sửa điểm hẹn #' . $editingId : 'Thêm điểm hẹn'; ?></h2>
        <span class="text-small">
            <?php echo $campus === null
                ? 'Trường được chọn chưa có tâm trên bản đồ — cứ bấm trực tiếp để đặt tọa độ.'
                : 'Vòng tròn là vùng gợi ý ' . e(number_format((int) config('map.free_radius', 1500), 0, ',', '.')) . ' m quanh ' . e((string) $campus['university_name']) . '.'; ?>
        </span>
    </div>
    <div class="admin-panel-body">
        <form method="post" action="<?php echo e(url($action)); ?>">
            <?php echo csrf_field(); ?>
            <div class="form-grid">
                <div class="field">
                    <label for="mp-name">Tên điểm hẹn *</label>
                    <input class="input" id="mp-name" name="name" maxlength="150" required
                           value="<?php echo e((string) ($editing['name'] ?? '')); ?>" placeholder="vd: Cổng số 2, thư viện">
                </div>
                <div class="field">
                    <label for="mp-domain">Trường *</label>
                    <select class="select" id="mp-domain" name="domain_id">
                        <option value="">— Điểm trung gian, không thuộc trường —</option>
                        <?php foreach ($domains as $domain): ?>
                            <?php $domainId = (int) $domain['domain_id']; ?>
                            <option value="<?php echo $domainId; ?>"<?php echo $formDomainId === $domainId ? ' selected' : ''; ?>>
                                <?php echo e((string) $domain['university_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="hint mb-0">Bắt buộc nếu đánh dấu "điểm trường gợi ý". Chọn trường xong, bản đồ sẽ tự nhảy tới tâm trường đó.</p>
                </div>
                <div class="field">
                    <label for="mp-type">Loại điểm</label>
                    <select class="select" id="mp-type" name="point_type">
                        <?php foreach ($types as $value => $label): ?>
                            <?php if ($value === 'CUSTOM') { continue; } ?>
                            <option value="<?php echo e($value); ?>"<?php echo (string) ($editing['point_type'] ?? 'OTHER') === $value ? ' selected' : ''; ?>>
                                <?php echo e($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="mp-address">Địa chỉ</label>
                    <input class="input" id="mp-address" name="address" maxlength="255"
                           value="<?php echo e((string) ($editing['address'] ?? '')); ?>">
                </div>
                <div class="field field-full">
                    <label for="mp-desc">Mô tả cho sinh viên</label>
                    <input class="input" id="mp-desc" name="description" maxlength="255"
                           value="<?php echo e((string) ($editing['description'] ?? '')); ?>"
                           placeholder="vd: Gặp ở ghế đá cạnh bảo vệ, giờ hành chính.">
                </div>
                <div class="field field-full">
                    <label class="check">
                        <input type="checkbox" name="is_suggested" value="1"
                            <?php echo $editingId === 0 || (int) ($editing['is_suggested'] ?? 0) === 1 ? ' checked' : ''; ?>>
                        <span>Hiển thị như điểm trường gợi ý khi sinh viên xác nhận giao dịch</span>
                    </label>
                    <label class="check">
                        <input type="checkbox" name="is_active" value="1"
                            <?php echo $editingId === 0 || (int) ($editing['is_active'] ?? 0) === 1 ? ' checked' : ''; ?>>
                        <span>Đang mở (bỏ chọn để ẩn khỏi danh sách chọn điểm)</span>
                    </label>
                </div>
            </div>

            <?php echo View::partial('admin/partials/map', [
                'latName' => 'latitude',
                'lngName' => 'longitude',
                'lat' => (string) ($editing['latitude'] ?? ''),
                'lng' => (string) ($editing['longitude'] ?? ''),
                'centerLat' => (string) ($campus['campus_latitude'] ?? ''),
                'centerLng' => (string) ($campus['campus_longitude'] ?? ''),
                'zoom' => (int) ($campus['default_map_zoom'] ?? 16),
                'radius' => $campus === null ? 0 : (int) config('map.free_radius', 1500),
                'domainField' => 'domain_id',
                'centers' => array_reduce(
                    $domains,
                    static function (array $carry, array $domain): array {
                        if ($domain['campus_latitude'] === null || $domain['campus_longitude'] === null) {
                            return $carry;
                        }

                        $carry[(int) $domain['domain_id']] = [
                            'lat' => (float) $domain['campus_latitude'],
                            'lng' => (float) $domain['campus_longitude'],
                            'zoom' => (int) $domain['default_map_zoom'],
                        ];

                        return $carry;
                    },
                    []
                ),
                'points' => array_map(static fn (array $row): array => [
                    'lat' => (float) $row['latitude'],
                    'lng' => (float) $row['longitude'],
                    'name' => (string) $row['name'],
                ], array_values(array_filter(
                    $items,
                    static fn (array $row): bool => $row['latitude'] !== null && $row['longitude'] !== null
                ))),
                'label' => 'Vị trí điểm hẹn',
            ]); ?>

            <div class="admin-actions mt-4">
                <button class="btn btn-primary" type="submit"><?php echo $editingId > 0 ? 'Lưu thay đổi' : 'Thêm điểm hẹn'; ?></button>
                <span class="text-small">Vĩ độ và kinh độ là bắt buộc; có thể gõ tay nếu bản đồ không tải được.</span>
            </div>
        </form>
    </div>
</div>

<form class="admin-toolbar" method="get" action="<?php echo e(url('/admin/meet-points')); ?>">
    <label class="field">
        <span>Lọc theo trường</span>
        <select class="select" name="domain" data-auto-submit>
            <option value="">Mọi trường</option>
            <?php foreach ($domains as $domain): ?>
                <?php $domainId = (int) $domain['domain_id']; ?>
                <option value="<?php echo $domainId; ?>"<?php echo $domainFilter === $domainId ? ' selected' : ''; ?>>
                    <?php echo e((string) $domain['university_name']); ?> (<?php echo e((string) $domain['point_count']); ?>)
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <button class="btn btn-primary" type="submit">Xem</button>
    <?php if ($domainFilter > 0): ?>
        <a class="btn btn-ghost" href="<?php echo e(url('/admin/meet-points')); ?>">Xóa lọc</a>
    <?php endif; ?>
</form>

<?php if ($items === []): ?>
    <?php echo View::partial('partials/empty_state', [
        'emptyTitle' => 'Chưa có điểm hẹn nào',
        'emptyText' => 'Thêm điểm hẹn cho trường để sinh viên có nơi gặp nhau an toàn.',
        'emptyIcon' => 'pin',
    ]); ?>
<?php else: ?>
    <div class="table-wrap">
        <table class="table admin-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Điểm hẹn</th>
                    <th>Loại</th>
                    <th>Trường</th>
                    <th>Tọa độ</th>
                    <th>Giao dịch</th>
                    <th>Trạng thái</th>
                    <th>Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $row): ?>
                    <?php $pointId = (int) $row['point_id']; ?>
                    <tr>
                        <td data-label="ID">#<?php echo $pointId; ?></td>
                        <td data-label="Điểm hẹn">
                            <?php echo e((string) $row['name']); ?>
                            <?php if (trim((string) ($row['address'] ?? '')) !== ''): ?>
                                <span class="cell-sub"><?php echo e((string) $row['address']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Loại">
                            <?php echo e(MeetPoint::TYPE_LABELS[$row['point_type']] ?? (string) $row['point_type']); ?>
                            <?php if ((int) $row['is_suggested'] === 1): ?>
                                <span class="badge badge-info">Trường gợi ý</span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Trường"><?php echo e(trim((string) ($row['university_name'] ?? '')) === '' ? 'Không thuộc trường' : (string) $row['university_name']); ?></td>
                        <td data-label="Tọa độ">
                            <?php echo e(number_format((float) $row['latitude'], 6, '.', '')); ?>,
                            <?php echo e(number_format((float) $row['longitude'], 6, '.', '')); ?>
                        </td>
                        <td data-label="Giao dịch"><?php echo e(number_format((int) $row['usage_count'], 0, ',', '.')); ?></td>
                        <td data-label="Trạng thái">
                            <span class="badge <?php echo (int) $row['is_active'] === 1 ? 'badge-success' : 'badge-muted'; ?>">
                                <?php echo (int) $row['is_active'] === 1 ? 'Đang mở' : 'Đã ẩn'; ?>
                            </span>
                            <span class="cell-sub">Tạo bởi <?php echo e(trim((string) ($row['creator_name'] ?? '')) === '' ? 'hệ thống' : (string) $row['creator_name']); ?></span>
                        </td>
                        <td data-label="Thao tác">
                            <div class="admin-actions">
                                <a class="btn btn-sm btn-secondary"
                                   href="<?php echo e(url('/admin/meet-points?edit=' . $pointId . ($domainFilter > 0 ? '&domain=' . $domainFilter : ''))); ?>">Sửa</a>
                                <form class="admin-inline-form" method="post" action="<?php echo e(url('/admin/meet-points/' . $pointId . '/delete')); ?>">
                                    <?php echo csrf_field(); ?>
                                    <button class="btn btn-sm btn-danger" type="submit"
                                            data-confirm="Xóa điểm hẹn &quot;<?php echo e((string) $row['name']); ?>&quot;?">Xóa</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
