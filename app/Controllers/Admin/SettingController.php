<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Models\Setting;

/**
 * /admin/settings - tám khóa cấu hình trong system_settings.
 *
 * Cột setting_value là JSON có CHECK json_valid nên Setting::write luôn ghi json_encode($value);
 * fn_setting_int đọc lại bằng CAST(JSON_UNQUOTE(...)) nên PHP và thủ tục dùng chung một nguồn.
 * Mỗi lần đổi đều ghi admin_logs action SETTING_UPDATE kèm giá trị trước/sau.
 */
final class SettingController extends AdminController
{
    public function index(Request $request): Response
    {
        $rows = Setting::all();
        $current = [];

        foreach ($rows as $row) {
            $decoded = json_decode((string) $row['setting_value'], true);
            $current[(string) $row['setting_key']] = is_numeric($decoded) ? (int) $decoded : null;
        }

        return $this->adminView('admin/settings/index', [
            'pageTitle' => 'Cấu hình hệ thống',
            'rows' => $rows,
            'current' => $current,
            'definitions' => Setting::DEFINITIONS,
        ]);
    }

    /**
     * POST /admin/settings - lưu cả cụm, chỉ nhận số nguyên trong khoảng của từng khóa.
     *
     * Validate ở form rồi Setting::write kiểm lại khoảng một lần nữa: nếu có khóa nào ngoài khoảng thì
     * toàn bộ request bị từ chối trước khi ghi, tránh tình trạng nửa số khóa đã đổi, nửa chưa.
     */
    public function update(Request $request): Response
    {
        $rules = [];
        $labels = [];

        foreach (Setting::DEFINITIONS as $key => $definition) {
            $rules[$key] = 'required|integer|between:' . $definition['min'] . ',' . $definition['max'];
            $labels[$key] = $definition['label'];
        }

        $data = $this->validate($rules, $labels);

        foreach ($rules as $key => $rule) {
            $value = (int) $data[$key];
            $stored = Setting::int($key, 0);

            if ($value === $stored) {
                continue;
            }

            Setting::write($this->adminId(), $key, $value, $this->clientIp());
        }

        return $this->redirectWithFlash('/admin/settings', 'success', 'Đã lưu cấu hình hệ thống và ghi nhật ký quản trị.');
    }
}
