<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Models\MeetPoint;
use App\Models\UniversityDomain;

/**
 * /admin/meet-points - điểm hẹn gợi ý của từng trường, chọn tọa độ ngay trên bản đồ vuông.
 *
 * DB không có sp_* cho bảng meeting_points nên Model ghi prepared statement; trg_meeting_points_bi/bu
 * vẫn chặn lần cuối ("địa điểm gợi ý phải thuộc một trường", "chỉ quản trị viên mới được tạo", ép
 * point_type = CUSTOM khi is_suggested = 0). Điểm đã dùng trong giao dịch thì Model từ chối xóa.
 */
final class MeetPointController extends AdminController
{
    public function index(Request $request): Response
    {
        $domainId = $request->int('domain');
        $editing = $request->int('edit') > 0 ? MeetPoint::findAny($request->int('edit')) : null;
        $domains = UniversityDomain::adminList();
        $campus = UniversityDomain::campus((int) ($editing['domain_id'] ?? $domainId) ?: null);

        return $this->adminView('admin/meet-points/index', $this->mapAssets() + [
            'pageTitle' => 'Điểm hẹn',
            'items' => MeetPoint::adminList($domainId > 0 ? $domainId : null),
            'domains' => $domains,
            'editing' => $editing,
            'campus' => $campus,
            'filters' => ['domain' => $domainId],
            'types' => MeetPoint::TYPE_LABELS,
        ]);
    }

    /** POST /admin/meet-points */
    public function store(Request $request): Response
    {
        $data = $this->formData($request);
        $pointId = MeetPoint::adminCreate($this->adminId(), $data, $this->clientIp());

        return $this->redirectWithFlash('/admin/meet-points', 'success', 'Đã thêm điểm hẹn "' . $data['name'] . '" (#' . $pointId . ').');
    }

    /** POST /admin/meet-points/{id} */
    public function update(Request $request): Response
    {
        $pointId = $request->int('id');

        if (MeetPoint::findAny($pointId) === null) {
            $this->abort(404, 'Điểm hẹn không tồn tại.');
        }

        $data = $this->formData($request);
        MeetPoint::adminUpdate($this->adminId(), $pointId, $data, $this->clientIp());

        return $this->redirectWithFlash('/admin/meet-points', 'success', 'Đã cập nhật điểm hẹn "' . $data['name'] . '".');
    }

    /** POST /admin/meet-points/{id}/delete */
    public function destroy(Request $request): Response
    {
        MeetPoint::adminDelete($this->adminId(), $request->int('id'), $this->clientIp());

        return $this->redirectWithFlash('/admin/meet-points', 'success', 'Đã xóa điểm hẹn.');
    }

    /** @return array<string, mixed> dữ liệu đã chuẩn hóa cho Model */
    private function formData(Request $request): array
    {
        $data = $this->validate([
            'name' => 'required|max:150',
            'description' => 'nullable|max:255',
            'address' => 'nullable|max:255',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'domain_id' => 'integer',
        ], [
            'name' => 'tên điểm hẹn',
            'latitude' => 'vĩ độ',
            'longitude' => 'kinh độ',
            'domain_id' => 'trường',
        ]);

        return [
            'domain_id' => (int) ($data['domain_id'] ?? 0),
            'name' => (string) $data['name'],
            'description' => (string) ($data['description'] ?? ''),
            'address' => (string) ($data['address'] ?? ''),
            'latitude' => (float) $data['latitude'],
            'longitude' => (float) $data['longitude'],
            'map_place_id' => trim($request->str('map_place_id')),
            'point_type' => strtoupper($request->str('point_type')),
            'is_suggested' => $request->input('is_suggested') !== null,
            'is_active' => $request->input('is_active') !== null,
        ];
    }
}
