<?php

namespace App\Controllers\Auth;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\Response;
use App\Services\AuthService;

/**
 * Đăng nhập / đăng xuất.
 *
 * Toàn bộ kiểm tra (khóa tạm vì nhập sai, trạng thái UNVERIFIED/LOCKED, bcrypt, sp_login_failed,
 * sp_login_success) nằm trong AuthService; thông báo lỗi cố ý không tiết lộ email có tồn tại hay không.
 */
final class LoginController extends Controller
{
    public function show(): Response
    {
        $next = $this->safeNext((string) $this->request->query('next'));

        return $this->view('auth/login', [
            'title' => 'Đăng nhập',
            'next' => $next,
        ]);
    }

    public function store(): Response
    {
        $data = $this->validate([
            'email' => 'required|email|max:190',
            'password' => 'required|max:72',
        ]);

        $user = AuthService::attempt((string) $data['email'], (string) $data['password']);

        Flash::success('Chào mừng ' . (string) ($user['full_name'] ?? 'bạn') . ' trở lại Campus Marketplace.');

        $next = $this->safeNext((string) $this->request->str('next'));

        if ($next !== '') {
            return $this->redirect($next);
        }

        return $this->redirect(Auth::isAdmin() ? '/admin' : '/');
    }

    /** Đăng xuất chỉ chấp nhận POST có CSRF token hợp lệ. */
    public function logout(): Response
    {
        Auth::logout();
        Flash::info('Bạn đã đăng xuất.');

        return $this->redirect('/');
    }

    /**
     * Chỉ cho quay lại đường dẫn nội bộ, chặn open redirect (//host, http://host, \host).
     */
    private function safeNext(string $next): string
    {
        $next = trim(html_entity_decode($next, ENT_QUOTES, 'UTF-8'));

        if ($next === '' || $next[0] !== '/' || str_starts_with($next, '//') || str_contains($next, "\\")) {
            return '';
        }

        if (preg_match('#^/(login|register|logout|forgot-password|reset-password)([/?]|$)#i', $next) === 1) {
            return '';
        }

        return mb_substr($next, 0, 500);
    }
}
