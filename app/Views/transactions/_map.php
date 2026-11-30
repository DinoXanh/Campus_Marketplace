<?php

use App\Models\MeetPoint;

/**
 * Bộ chọn điểm hẹn trên bản đồ (Leaflet + OpenStreetMap), nhúng trong form xác nhận và form
 * điều khoản của trang chi tiết giao dịch.
 *
 * Ba đường chọn điểm đều ghi vào cùng ba input ẩn trong form:
 *  - bấm marker / bấm nút trong danh sách  => meeting_point_id của một điểm trường gợi ý;
 *  - bấm trên nền bản đồ (tùy chọn)        => free_latitude + free_longitude, point_id bị xóa;
 *  - nút "Gần tôi"                          => chỉ lấy vị trí một lần để căn bản đồ, không lưu,
 *    không theo dõi GPS nền (đề bài yêu cầu vậy nên JS không gọi watchPosition).
 *
 * Bán kính quanh trường chỉ là gợi ý trên giao diện; Controller kiểm tra lại bằng Haversine trước
 * khi tạo điểm CUSTOM, và trg_transactions_bu vẫn chặn point_id không hợp lệ lần cuối.
 *
 * @var array<int, array<string, mixed>> $points
 * @var array<string, mixed>|null        $campus
 * @var int|null                         $selectedPointId
 * @var string|null                      $selectedLatitude
 * @var string|null                      $selectedLongitude
 */
$points = is_array($points ?? null) ? $points : [];
$campus = is_array($campus ?? null) ? $campus : null;
$selectedPointId = isset($selectedPointId) ? (int) $selectedPointId : 0;
$selectedLatitude = trim((string) ($selectedLatitude ?? ''));
$selectedLongitude = trim((string) ($selectedLongitude ?? ''));
$radius = (int) config('map.free_radius', 1500);
?>
<div class="map-picker" data-map
     data-campus-lat="<?php echo e((string) ($campus['campus_latitude'] ?? '')); ?>"
     data-campus-lng="<?php echo e((string) ($campus['campus_longitude'] ?? '')); ?>"
     data-zoom="<?php echo (int) ($campus['default_map_zoom'] ?? 16); ?>"
     data-radius="<?php echo $radius; ?>"
     data-tile="<?php echo e((string) config('map.tile_url')); ?>"
     data-attribution="<?php echo e((string) config('map.attribution')); ?>"
     data-selected-point="<?php echo $selectedPointId > 0 ? $selectedPointId : ''; ?>"
     data-selected-lat="<?php echo e($selectedLatitude); ?>"
     data-selected-lng="<?php echo e($selectedLongitude); ?>">

    <div class="map-canvas" data-map-canvas role="application"
         aria-label="Bản đồ điểm hẹn trong trường"></div>

    <p class="map-status" data-map-status aria-live="polite">
        <?php if ($campus === null): ?>
            Trường chưa có tọa độ nên bản đồ tạm ẩn; hãy chọn một điểm hẹn gợi ý bên dưới.
        <?php else: ?>
            Bấm vào một marker vuông để xem tên, mô tả và loại điểm hẹn. Bạn cũng có thể bấm trên bản đồ
            để chọn vị trí tự do trong bán kính <?php echo e(number_format($radius, 0, ',', '.')); ?> m quanh trường.
        <?php endif; ?>
    </p>

    <div class="map-tools">
        <button type="button" class="btn btn-sm btn-ghost" data-map-near>Vị trí của tôi (một lần)</button>
        <button type="button" class="btn btn-sm btn-ghost" data-map-recenter>Về tâm trường</button>
    </div>

    <?php if ($points !== []): ?>
        <ul class="map-list" aria-label="Điểm hẹn nhà trường gợi ý">
            <?php foreach ($points as $point): ?>
                <?php $type = (string) $point['point_type']; ?>
                <li>
                    <button type="button" class="map-point"
                            data-map-point="<?php echo (int) $point['point_id']; ?>"
                            data-lat="<?php echo e((string) $point['latitude']); ?>"
                            data-lng="<?php echo e((string) $point['longitude']); ?>"
                            data-name="<?php echo e((string) $point['name']); ?>"
                            data-type="<?php echo e(MeetPoint::TYPE_LABELS[$type] ?? $type); ?>"
                            data-desc="<?php echo e(trim((string) ($point['description'] ?? ''))); ?>">
                        <span class="map-point-name"><?php echo e((string) $point['name']); ?></span>
                        <span class="map-point-type"><?php echo e(MeetPoint::TYPE_LABELS[$type] ?? $type); ?></span>
                    </button>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="map-empty">Chưa có điểm hẹn nào trường gợi ý; chỉ còn cách bấm chọn vị trí tự do.</p>
    <?php endif; ?>

    <input type="hidden" name="meeting_point_id" value="<?php echo $selectedPointId > 0 ? $selectedPointId : ''; ?>" data-map-point-input>
    <input type="hidden" name="free_latitude" value="<?php echo e($selectedPointId > 0 ? '' : $selectedLatitude); ?>" data-map-free-lat>
    <input type="hidden" name="free_longitude" value="<?php echo e($selectedPointId > 0 ? '' : $selectedLongitude); ?>" data-map-free-lng>

    <p class="map-selected" data-map-selected<?php echo ($selectedPointId > 0 || $selectedLatitude === '') ? ' hidden' : ''; ?>>
        <?php /* JS viết lại dòng này: "Đã chọn: <tên hoặc điểm tự do>". */ ?>
    </p>
</div>
