<?php

namespace App\Controllers\Auth;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\Response;
use App\Core\ValidationException;
use App\Models\User;
use App\Services\UploadService;

/**
 * Hồ sơ của người đang đăng nhập: sửa họ tên, số điện thoại, ảnh đại diện và đổi mật khẩu.
 *
 * Ghi chú: không có sp_update_profile trong database, nên phần ghi dùng prepared statement;
 * trigger trg_users_bu vẫn chặn mọi ý định tự đổi role/status/điểm uy tín ngay tại tầng DB.
 */
final class ProfileController extends Controller
{
    public function edit(): Response
    {
        $user = User::findById((int) Auth::id());

        if ($user === null) {
            $this->abort(404, 'Không tìm thấy tài khoản của bạn.');
        }

        return $this->view('profile/edit', [
            'title' => 'Hồ sơ của tôi',
            'profile' => $user,
        ]);
    }

    /** Sửa thông tin liên hệ và ảnh đại diện (upload qua UploadService: finfo + đổi tên file). */
    public function update(): Response
    {
        $userId = (int) Auth::id();

        $data = $this->validate([
            'full_name' => 'required|min:2|max:100',
            'phone' => 'nullable|phone|max:20',
        ], [
            'full_name' => 'họ tên',
            'phone' => 'số điện thoại',
        ]);

        $current = User::findById($userId) ?? [];
        $avatarPath = (string) ($current['avatar_url'] ?? '');
        $file = $this->request->file('avatar');

        if ($file !== null) {
            $avatarPath = UploadService::storeImage($file, 'avatars');
        }

        try {
            User::updateProfile($userId, [
                'full_name' => (string) $data['full_name'],
                'phone' => ($data['phone'] ?? '') === '' ? null : (string) $data['phone'],
            ]);

            User::updateAvatar($userId, $avatarPath === '' ? null : $avatarPath);
        } catch (BusinessException $e) {
            // DB từ chối giữa chừng: dọn file vừa lưu để không rác uploads/
            if ($file !== null) {
                UploadService::deleteImage($avatarPath);
            }

            throw $e;
        }

        if ($file !== null && (string) ($current['avatar_url'] ?? '') !== '' && (string) $current['avatar_url'] !== $avatarPath) {
            UploadService::deleteImage((string) $current['avatar_url']);
        }

        $fresh = User::findById($userId);

        if ($fresh !== null) {
            Auth::login($fresh);
        }

        Flash::success('Đã cập nhật hồ sơ.');

        return $this->redirect('/profile');
    }

    /** Đổi mật khẩu khi đang đăng nhập: bắt buộc nhập đúng mật khẩu hiện tại. */
    public function updatePassword(): Response
    {
        $data = $this->validate([
            'current_password' => 'required|max:72',
            'password' => 'required|password|max:72',
            'password_confirmation' => 'required',
        ], [
            'current_password' => 'mật khẩu hiện tại',
            'password' => 'mật khẩu mới',
            'password_confirmation' => 'mật khẩu nhập lại',
        ]);

        $userId = (int) Auth::id();

        if (!password_verify((string) $data['current_password'], User::passwordHash($userId))) {
            throw new ValidationException(['current_password' => 'Trường mật khẩu hiện tại không đúng.'], []);
        }

        if ((string) $data['password'] !== (string) $data['password_confirmation']) {
            throw new ValidationException(['password_confirmation' => 'Trường mật khẩu nhập lại không khớp.'], []);
        }

        if (password_verify((string) $data['password'], User::passwordHash($userId))) {
            throw new ValidationException(['password' => 'Mật khẩu mới không được trùng mật khẩu hiện tại.'], []);
        }

        User::updatePasswordHash($userId, password_hash((string) $data['password'], PASSWORD_BCRYPT));

        Flash::success('Đã đổi mật khẩu.');

        return $this->redirect('/profile');
    }
}
