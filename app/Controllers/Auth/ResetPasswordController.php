<?php

namespace App\Controllers\Auth;

use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\Response;
use App\Core\Token;
use App\Core\ValidationException;
use App\Models\VerificationToken;

/**
 * Đặt lại mật khẩu từ liên kết trong email.
 *
 * Liên kết mang theo token bản rõ; server chỉ băm SHA-256 để tra cứu qua sp_reset_password
 * (thủ tục đánh dấu mã đã dùng, đổi hash mật khẩu và thu hồi refresh token của tài khoản).
 */
final class ResetPasswordController extends Controller
{
    public function show(): Response
    {
        $token = $this->tokenFromRequest();

        if ($token === '') {
            Flash::error('Liên kết đặt lại mật khẩu không hợp lệ. Vui lòng yêu cầu lại.');

            return $this->redirect('/forgot-password');
        }

        return $this->view('auth/reset-password', [
            'title' => 'Đặt lại mật khẩu',
            'token' => $token,
        ]);
    }

    public function store(): Response
    {
        $token = $this->tokenFromRequest();

        if ($token === '') {
            Flash::error('Liên kết đặt lại mật khẩu không hợp lệ. Vui lòng yêu cầu lại.');

            return $this->redirect('/forgot-password');
        }

        $data = $this->validate([
            'password' => 'required|password|max:72',
            'password_confirmation' => 'required',
        ], ['password' => 'mật khẩu', 'password_confirmation' => 'mật khẩu nhập lại']);

        if ((string) $data['password'] !== (string) $data['password_confirmation']) {
            throw new ValidationException(
                ['password_confirmation' => 'Trường mật khẩu nhập lại không khớp.'],
                $this->request->body()
            );
        }

        try {
            VerificationToken::resetPassword(
                Token::hash($token),
                password_hash((string) $data['password'], PASSWORD_BCRYPT)
            );
        } catch (BusinessException $e) {
            Flash::error($e->getMessage());

            return $this->redirect('/forgot-password');
        }

        Flash::success('Mật khẩu mới đã được đặt. Vui lòng đăng nhập.');

        return $this->redirect('/login');
    }

    /** Token lấy từ query (lần mở liên kết) hoặc body (lần gửi form), chỉ nhận chuỗi hex 64 ký tự. */
    private function tokenFromRequest(): string
    {
        $raw = (string) ($this->request->query('token') ?? $this->request->str('token'));

        return Token::fromRequest($raw);
    }
}
