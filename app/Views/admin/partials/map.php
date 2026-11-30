<?php

/**
 * Bản đồ vuông (Leaflet + OpenStreetMap) để chọn tọa độ trong form admin.
 *
 * Phải đặt BÊN TRONG form vì JS ghi vào input theo name. Không có JS thì hai ô vĩ độ/kinh độ vẫn gõ
 * được bình thường, Controller vẫn validate khoảng -90..90 / -180..180.
 *
 * @var string $latName  tên input vĩ độ
 * @var string $lngName  tên input kinh độ
 * @var string $lat      giá trị hiện tại
 * @var string $lng      giá trị hiện tại
 * @var string|null $centerLat tọa độ tâm trường (gợi ý, không ghi vào form)
 * @var string|null $centerLng
 * @var int $zoom
 * @var int $radius      bán kính vòng gợi ý quanh trường (mét); 0 = không vẽ
 * @var array<int, array<string, mixed>> $points điểm đã có để đối chiếu
 * @var array<int, array<string, mixed>> $centers tâm từng trường: domain_id => [lat, lng, zoom]
 * @var string $domainField tên select trường điều khiển tâm bản đồ (rỗng = không có)
 * @var string $label
 */
$latName = (string) ($latName ?? 'latitude');
$lngName = (string) ($lngName ?? 'longitude');
$lat = trim((string) ($lat ?? ''));
$lng = trim((string) ($lng ?? ''));
$centerLat = trim((string) ($centerLat ?? ''));
$centerLng = trim((string) ($centerLng ?? ''));
$zoom = (int) ($zoom ?? 16);
$radius = (int) ($radius ?? 0);
$points = is_array($points ?? null) ? $points : [];
$centers = is_array($centers ?? null) ? $centers : [];
$domainField = (string) ($domainField ?? '');
$label = (string) ($label ?? 'Tọa độ trên bản đồ');

$centerList = [];

foreach ($centers as $domainId => $center) {
    $domainLat = (float) ($center['lat'] ?? 0);
    $domainLng = (float) ($center['lng'] ?? 0);

    if ($domainLat === 0.0 || $domainLng === 0.0) {
        continue;
    }

    $centerList[(int) $domainId] = [
        'lat' => $domainLat,
        'lng' => $domainLng,
        'zoom' => (int) ($center['zoom'] ?? 16),
    ];
}

$pin = static function (array $point): array {
    return [
        'lat' => (float) $point['lat'],
        'lng' => (float) $point['lng'],
        'name' => (string) ($point['name'] ?? 'Điểm hẹn'),
    ];
};
?>
<div class="map-picker admin-map" data-admin-map
     data-lat-name="<?php echo e($latName); ?>"
     data-lng-name="<?php echo e($lngName); ?>"
     data-center-lat="<?php echo e($centerLat); ?>"
     data-center-lng="<?php echo e($centerLng); ?>"
     data-zoom="<?php echo $zoom > 0 ? $zoom : 16; ?>"
     data-radius="<?php echo $radius; ?>"
     data-tile="<?php echo e((string) config('map.tile_url')); ?>"
     data-attribution="<?php echo e((string) config('map.attribution')); ?>"
     data-domain-field="<?php echo e($domainField); ?>"
     data-centers="<?php echo e(json_encode($centerList, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>"
     data-points="<?php echo e(json_encode(array_map($pin, $points), JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>">

    <p class="map-status" data-admin-map-status aria-live="polite">
        <?php echo e($label); ?>: bấm lên bản đồ để đặt marker, kéo marker để tinh chỉnh, hoặc gõ trực tiếp vào hai ô bên dưới.
    </p>

    <div class="map-canvas" data-admin-map-canvas role="application" aria-label="<?php echo e($label); ?>"></div>

    <div class="map-tools">
        <?php if ($centerLat !== '' && $centerLng !== ''): ?>
            <button type="button" class="btn btn-sm btn-ghost" data-admin-map-center>Về tâm trường</button>
        <?php endif; ?>
        <button type="button" class="btn btn-sm btn-ghost" data-admin-map-locate>Vị trí của tôi (một lần)</button>
    </div>

    <div class="grid-2 mt-4">
        <label class="field mb-0">
            <span>Vĩ độ (*)</span>
            <input class="input" type="text" inputmode="decimal" name="<?php echo e($latName); ?>"
                   value="<?php echo e($lat); ?>" placeholder="vd: 10.762622">
        </label>
        <label class="field mb-0">
            <span>Kinh độ (*)</span>
            <input class="input" type="text" inputmode="decimal" name="<?php echo e($lngName); ?>"
                   value="<?php echo e($lng); ?>" placeholder="vd: 106.660172">
        </label>
    </div>
</div>
