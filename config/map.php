<?php

use App\Core\Env;

/**
 * Cấu hình bản đồ điểm hẹn (Giai đoạn 5).
 *
 * Leaflet và tile OpenStreetMap lấy từ CDN và ghim đúng một phiên bản, kể cả file CSS, để giao
 * diện không đổi khi thư viện ra bản mới. Muốn đổi phiên bản chỉ sửa MAP_LEAFLET_VERSION trong .env.
 */
$version = (string) Env::get('MAP_LEAFLET_VERSION', '1.9.4');

return [
    'version'     => $version,
    'css'         => 'https://unpkg.com/leaflet@' . $version . '/dist/leaflet.css',
    'js'          => 'https://unpkg.com/leaflet@' . $version . '/dist/leaflet.js',
    'tile_url'    => (string) Env::get('MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
    'attribution' => '© OpenStreetMap contributors',

    // Bán kính (mét) tính từ tâm trường mà một điểm hẹn tự do còn được chấp nhận; kiểm tra ở server.
    'free_radius' => (int) Env::get('MAP_FREE_POINT_RADIUS_M', '1500'),
];
