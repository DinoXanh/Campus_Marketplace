<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\DatabaseException;
use App\Core\Request;
use App\Core\Response;
use App\Models\UniversityDomain;

/**
 * /admin/domains - danh sách tên miền email trường được phép đăng ký.
 *
 * Thêm/sửa/xóa ghi trực tiếp (DB không có sp_* cho bảng này) và ghi admin_logs bằng sp_admin_log.
 * Các CHECK của DB vẫn là cổng cuối: chk_domain_format (định dạng miền), chk_domain_coords (phải nhập
 * đủ cặp tọa độ hoặc để trống), chk_domain_zoom (1..21). Xóa bị RESTRICT bởi users.domain_id, còn
 * meeting_points thì CASCADE nên Model chặn khi trường vẫn còn điểm hẹn.
 */
final class DomainController extends AdminController
{
    public function index(Request $request): Response
    {
        return $this->adminView('admin/domains/index', $this->mapAssets() + [
            'pageTitle' => 'Tên miền trường',
            'items' => UniversityDomain::adminList(),
            'editing' => $request->int('edit') > 0 ? UniversityDomain::find($request->int('edit')) : null,
        ]);
    }

    /** POST /admin/domains */
    public function store(Request $request): Response
    {
        $data = $this->formData($request);

        try {
            $domainId = UniversityDomain::create($this->adminId(), $data, $this->clientIp());
        } catch (DatabaseException $e) {
            return $this->backWithFlash('error', $this->explain($e));
        }

        return $this->redirectWithFlash('/admin/domains', 'success', 'Đã thêm trường #' . $domainId . ' với miền ' . $data['email_domain'] . '.');
    }

    /** POST /admin/domains/{id} */
    public function update(Request $request): Response
    {
        $domainId = $request->int('id');

        if (UniversityDomain::find($domainId) === null) {
            $this->abort(404, 'Trường không tồn tại.');
        }

        $data = $this->formData($request);

        try {
            UniversityDomain::update($this->adminId(), $domainId, $data, $this->clientIp());
        } catch (DatabaseException $e) {
            return $this->backWithFlash('error', $this->explain($e));
        }

        return $this->redirectWithFlash('/admin/domains', 'success', 'Đã cập nhật thông tin trường.');
    }

    /** POST /admin/domains/{id}/delete */
    public function destroy(Request $request): Response
    {
        UniversityDomain::delete($this->adminId(), $request->int('id'), $this->clientIp());

        return $this->redirectWithFlash('/admin/domains', 'success', 'Đã xóa trường và ghi nhật ký quản trị.');
    }

    /** @return array<string, mixed> */
    private function formData(Request $request): array
    {
        $data = $this->validate([
            'university_name' => 'required|max:150',
            'short_name' => 'nullable|max:30',
            'email_domain' => 'required|max:190',
            'campus_latitude' => 'nullable|numeric|between:-90,90',
            'campus_longitude' => 'nullable|numeric|between:-180,180',
            'default_map_zoom' => 'integer|between:1,21',
        ], [
            'university_name' => 'tên trường',
            'short_name' => 'tên viết tắt',
            'email_domain' => 'miền email',
            'campus_latitude' => 'vĩ độ',
            'campus_longitude' => 'kinh độ',
            'default_map_zoom' => 'mức zoom mặc định',
        ]);

        return [
            'university_name' => (string) $data['university_name'],
            'short_name' => (string) ($data['short_name'] ?? ''),
            'email_domain' => (string) $data['email_domain'],
            'campus_latitude' => (string) ($data['campus_latitude'] ?? ''),
            'campus_longitude' => (string) ($data['campus_longitude'] ?? ''),
            'default_map_zoom' => (int) ($data['default_map_zoom'] ?? 16),
            'is_active' => $request->input('is_active') !== null,
        ];
    }

    private function explain(DatabaseException $e): string
    {
        if (Database::isUniqueViolation($e)) {
            return 'Miền email này đã có trong danh sách trường.';
        }

        return $e->getMessage();
    }
}
