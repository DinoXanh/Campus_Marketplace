<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\MeetPoint;

/**
 * Trang điểm hẹn công khai (/meet-points): bản đồ và danh sách những nơi trường gợi ý để
 * hai bên gặp nhau giao dịch.
 *
 * meeting_points là bảng danh mục tra cứu nên đọc trực tiếp bằng SELECT (Model::suggested());
 * không có thao tác ghi nào ở trang này.
 */
final class MeetPointListController extends Controller
{
    public function index(Request $request): Response
    {
        $points = [];

        try {
            $points = MeetPoint::suggested();
        } catch (\Throwable) {
            // Chưa import database: trang vẫn hiển thị, chỉ còn lời dẫn.
        }

        return $this->view('meetpoints/index', [
            'title' => 'Điểm hẹn trong trường - ' . (string) config('app.name', 'Campus Marketplace'),
            'points' => $points,
            'extraCdnStyles' => [(string) config('map.css')],
            'extraCdnScripts' => [(string) config('map.js')],
            'extraScripts' => ['js/meet-points-map.js'],
        ]);
    }
}
