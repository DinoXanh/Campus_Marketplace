<?php

use App\Core\View;

/**
 * /admin/domains — danh sách tên miền email trường được phép đăng ký, kèm tâm trường và mức zoom.
 *
 * Một form duy nhất dùng cho cả thêm và sửa (?edit=<id>). DB có chk_domain_coords bắt "hoặc nhập đủ
 * cặp tọa độ, hoặc để trống cả hai" nên form để trống chứ không gửi 0; chk_domain_zoom giữ mức 1..21.
 * Xóa bị users.domain_id RESTRICT chặn và Model chặn thêm nếu trường còn điểm hẹn (meeting_points
 * CASCADE sẽ kéo theo nhiều bản ghi).
 *
 * @var array<int, array<string, mixed>> $items
 * @var array<string, mixed>|null $editing
 */
$editingId = $editing === null ? 0 : (int) $editing['domain_id'];
$action = $editingId > 0 ? '/admin/domains/' . $editingId : '/admin/domains';
$hasCoords = $editing !== null && $editing['campus_latitude'] !== null && $editing['campus_longitude'] !== null;
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Tên miền email trường</h1>
        <p class="page-head-sub"><?php echo e((string) count($items)); ?> trường. Chỉ email thuộc miền đang bật mới đăng ký được tài khoản.</p>
    </div>
    <?php if ($editingId > 0): ?>
        <a class="btn btn-secondary" href="<?php echo e(url('/admin/domains')); ?>">Hủy sửa</a>
    <?php endif; ?>
</div>

<div class="admin-panel mb-5">
    <div class="admin-panel-head">
        <h2 class="admin-panel-title"><?php echo $editingId > 0 ? 'Sửa trường #' . $editingId : 'Thêm trường mới'; ?></h2>
        <span class="text-small">Tọa độ và mức zoom dùng để căn bản đồ điểm hẹn cho sinh viên trường này.</span>
    </div>
    <div class="admin-panel-body">
        <form method="post" action="<?php echo e(url($action)); ?>">
            <?php echo csrf_field(); ?>
            <div class="form-grid">
                <div class="field">
                    <label for="dom-name">Tên trường *</label>
                    <input class="input" id="dom-name" name="university_name" maxlength="150" required
                           value="<?php echo e((string) ($editing['university_name'] ?? '')); ?>" placeholder="vd: Trường Đại học Bách khoa">
                </div>
                <div class="field">
                    <label for="dom-short">Tên viết tắt</label>
                    <input class="input" id="dom-short" name="short_name" maxlength="30"
                           value="<?php echo e((string) ($editing['short_name'] ?? '')); ?>" placeholder="vd: ĐHBK">
                </div>
                <div class="field">
                    <label for="dom-mail">Miền email *</label>
                    <input class="input" id="dom-mail" name="email_domain" maxlength="190" required
                           value="<?php echo e((string) ($editing['email_domain'] ?? '')); ?>" placeholder="vd: hcmut.edu.vn">
                    <p class="hint mb-0">Không có @, không hoa; DB kiểm tra định dạng và chặn trùng.</p>
                </div>
                <div class="field">
                    <label for="dom-zoom">Mức zoom mặc định (1-21)</label>
                    <input class="input" id="dom-zoom" type="number" name="default_map_zoom" min="1" max="21"
                           value="<?php echo (int) ($editing['default_map_zoom'] ?? 16); ?>">
                </div>
                <div class="field field-full">
                    <label class="check">
                        <input type="checkbox" name="is_active" value="1"
                            <?php echo $editingId === 0 || (int) ($editing['is_active'] ?? 0) === 1 ? ' checked' : ''; ?>>
                        <span>Cho phép sinh viên dùng miền này để đăng ký</span>
                    </label>
                </div>
            </div>

            <?php echo View::partial('admin/partials/map', [
                'latName' => 'campus_latitude',
                'lngName' => 'campus_longitude',
                'lat' => (string) ($editing['campus_latitude'] ?? ''),
                'lng' => (string) ($editing['campus_longitude'] ?? ''),
                'centerLat' => $hasCoords ? (string) $editing['campus_latitude'] : '',
                'centerLng' => $hasCoords ? (string) $editing['campus_longitude'] : '',
                'zoom' => (int) ($editing['default_map_zoom'] ?? 16),
                'radius' => 0,
                'points' => [],
                'label' => 'Tâm trường',
            ]); ?>

            <div class="admin-actions mt-4">
                <button class="btn btn-primary" type="submit"><?php echo $editingId > 0 ? 'Lưu thay đổi' : 'Thêm trường'; ?></button>
                <span class="text-small">Có thể để trống cả hai ô tọa độ nếu trường chưa có tâm trên bản đồ.</span>
            </div>
        </form>
    </div>
</div>

<div class="table-wrap">
    <table class="table admin-table">
        <thead>
            <tr>
                <th>#</th>
                <th>Trường</th>
                <th>Miền email</th>
                <th>Tọa độ</th>
                <th>Zoom</th>
                <th>Tài khoản</th>
                <th>Điểm hẹn</th>
                <th>Trạng thái</th>
                <th>Thao tác</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $row): ?>
                <?php $domainId = (int) $row['domain_id']; ?>
                <tr>
                    <td data-label="ID">#<?php echo $domainId; ?></td>
                    <td data-label="Trường">
                        <?php echo e((string) $row['university_name']); ?>
                        <?php if (trim((string) ($row['short_name'] ?? '')) !== ''): ?>
                            <span class="cell-sub"><?php echo e((string) $row['short_name']); ?></span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Miền email"><code>@<?php echo e((string) $row['email_domain']); ?></code></td>
                    <td data-label="Tọa độ">
                        <?php if ($row['campus_latitude'] === null || $row['campus_longitude'] === null): ?>
                            <span class="text-muted">Chưa có</span>
                        <?php else: ?>
                            <?php echo e(number_format((float) $row['campus_latitude'], 6, '.', '')); ?>,
                            <?php echo e(number_format((float) $row['campus_longitude'], 6, '.', '')); ?>
                        <?php endif; ?>
                    </td>
                    <td data-label="Zoom"><?php echo (int) $row['default_map_zoom']; ?></td>
                    <td data-label="Tài khoản">
                        <a href="<?php echo e(url('/admin/users?domain=' . $domainId)); ?>"><?php echo e(number_format((int) $row['user_count'], 0, ',', '.')); ?></a>
                    </td>
                    <td data-label="Điểm hẹn">
                        <a href="<?php echo e(url('/admin/meet-points?domain=' . $domainId)); ?>"><?php echo e(number_format((int) $row['point_count'], 0, ',', '.')); ?></a>
                    </td>
                    <td data-label="Trạng thái">
                        <span class="badge <?php echo (int) $row['is_active'] === 1 ? 'badge-success' : 'badge-muted'; ?>">
                            <?php echo (int) $row['is_active'] === 1 ? 'Đang bật' : 'Đã tắt'; ?>
                        </span>
                    </td>
                    <td data-label="Thao tác">
                        <div class="admin-actions">
                            <a class="btn btn-sm btn-secondary" href="<?php echo e(url('/admin/domains?edit=' . $domainId)); ?>">Sửa</a>
                            <form class="admin-inline-form" method="post" action="<?php echo e(url('/admin/domains/' . $domainId . '/delete')); ?>">
                                <?php echo csrf_field(); ?>
                                <button class="btn btn-sm btn-danger" type="submit"
                                        data-confirm="Xóa <?php echo e((string) $row['university_name']); ?>? Hiện có <?php echo e((string) $row['user_count']); ?> tài khoản và <?php echo e((string) $row['point_count']); ?> điểm hẹn thuộc trường này.">Xóa</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
