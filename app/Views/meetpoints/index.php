<?php

use App\Models\MeetPoint;

/**
 * Trang điểm hẹn công khai: bản đồ và danh sách những nơi nên chọn khi giao dịch.
 *
 * @var array<int, array<string, mixed>> $points
 */
$points = is_array($points ?? null) ? $points : [];
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Điểm hẹn trong trường</h1>
        <p class="page-head-sub">
            Nơi an toàn để kiểm tra đồ và bàn giao: có camera, đông người qua lại và ai cũng tìm được.
            Bấm một điểm để phóng to bản đồ tới đó.
        </p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('help/safety')); ?>">Mẹo an toàn giao dịch</a>
</div>

<?php if ($points === []): ?>
    <?php echo App\Core\View::partial('partials/empty_state', [
        'emptyIcon' => 'pin',
        'emptyTitle' => 'Chưa có điểm hẹn',
        'emptyText' => 'Quản trị viên chưa khai báo điểm hẹn. Khi hẹn giao dịch, hãy chọn nơi công cộng, sáng sủa trong trường.',
    ]); ?>
<?php else: ?>
    <div class="map-picker" data-meet-map
         data-tile="<?php echo e((string) config('map.tile_url')); ?>"
         data-attribution="<?php echo e((string) config('map.attribution')); ?>"
         data-zoom="<?php echo (int) config('map.default_zoom', 16); ?>">

        <div class="map-canvas" data-meet-canvas role="application"
             aria-label="Bản đồ các điểm hẹn trong trường"></div>

        <p class="map-status" data-meet-status aria-live="polite">
            Bản đồ dùng dữ liệu OpenStreetMap. Nếu không tải được ảnh vệ tinh, danh sách bên dưới vẫn đủ
            thông tin để bạn hẹn gặp.
        </p>

        <ul class="map-list" aria-label="Danh sách điểm hẹn">
            <?php foreach ($points as $point): ?>
                <?php $type = (string) ($point['point_type'] ?? 'OTHER'); ?>
                <li>
                    <button type="button" class="map-point"
                            data-meet-point="<?php echo (int) $point['point_id']; ?>"
                            data-lat="<?php echo e((string) $point['latitude']); ?>"
                            data-lng="<?php echo e((string) $point['longitude']); ?>"
                            data-name="<?php echo e((string) $point['name']); ?>"
                            data-type="<?php echo e(MeetPoint::TYPE_LABELS[$type] ?? $type); ?>"
                            data-address="<?php echo e(trim((string) ($point['address'] ?? ''))); ?>">
                        <span class="map-point-name"><?php echo e((string) $point['name']); ?></span>
                        <span class="map-point-type">
                            <?php echo e(MeetPoint::TYPE_LABELS[$type] ?? $type); ?>
                            <?php if (trim((string) ($point['address'] ?? '')) !== ''): ?>
                                · <?php echo e(trim((string) $point['address'])); ?>
                            <?php endif; ?>
                        </span>
                    </button>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>

    <section class="card mt-5">
        <div class="card-header">
            <h2 class="card-title">Chọn điểm hẹn nào thì hợp lý</h2>
        </div>
        <div class="card-body">
            <ul class="list-group mb-0">
                <li class="list-item">
                    <span><strong>Cổng chính:</strong> dễ tìm nhất, phù hợp món đồ cồng kềnh như xe đạp.</span>
                </li>
                <li class="list-item">
                    <span><strong>Thư viện trung tâm:</strong> yên tĩnh, hợp kiểm tra laptop, giáo trình, tài liệu.</span>
                </li>
                <li class="list-item">
                    <span><strong>Căn tin:</strong> đông người giờ cao điểm, phù hợp gặp nhanh buổi trưa.</span>
                </li>
                <li class="list-item">
                    <span><strong>Khu sinh hoạt sinh viên:</strong> rộng, có chỗ để xe, hợp trao đổi món đồ lớn.</span>
                </li>
            </ul>
            <p class="text-small text-muted mt-4 mb-0">
                Khi xác nhận một yêu cầu mua, bạn chọn điểm hẹn ngay trên bản đồ của form; hai bên không cần
                nhắn lại địa chỉ. Với món đồ giá trị cao, nên đi cùng một người bạn và kiểm tra kỹ trước khi
                bấm "Đã bàn giao".
            </p>
        </div>
    </section>
<?php endif; ?>
