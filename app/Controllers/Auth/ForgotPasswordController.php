<?php

namespace App\Controllers\Auth;

use App\Core\Controller;
use App\Core\Flash;
use App\Core\Response;
use App\Core\Token;
use App\Models\Setting;
use App\Models\User;
use App\Models\VerificationToken;
use App\Services\AccountEmail;

/**
 * Quên mật khẩu: sinh mã RESET_PASSWORD (chỉ lưu bản băm) và gửi liên kết qua email.
 * Trả lời giống nhau cho mọi email để không tiết lộ email nào có tài khoản.
 */
final class ForgotPasswordController extends Controller
{
    public function show(): Response
    {
        return $this->view('auth/forgot-password', ['title' => 'Quên mật khẩu']);
    }

    public function store(): Response
    {
        $data = $this->validate([
            'email' => 'required|email|max:190',
        ], ['email' => 'email']);

        $email = strtolower((string) $data['email']);
        $user = User::findByEmail($email);
        $cooldown = max(10, Setting::int('verification_resend_seconds', 60));

        if ($user !== null && (string) $user['status'] !== 'LOCKED') {
            $wait = VerificationToken::secondsUntilNextIssue(
                (int) $user['user_id'],
                VerificationToken::TYPE_RESET_PASSWORD,
                $cooldown
            );

            if ($wait > 0) {
                Flash::warning('Bạn vừa yêu cầu đặt lại mật khẩu. Vui lòng chờ ' . $wait . ' giây rồi thử lại.');

                return $this->redirect('/forgot-password');
            }

            $token = Token::generate();
            VerificationToken::issue((int) $user['user_id'], VerificationToken::TYPE_RESET_PASSWORD, $token['hash']);
            AccountEmail::sendPasswordReset($email, (string) $user['full_name'], $token['plain']);

            $this->showDemoLink(AccountEmail::resetLink($token['plain']));
        }

        Flash::info('Nếu email thuộc tài khoản trong hệ thống, chúng tôi đã gửi liên kết đặt lại mật khẩu.');

        return $this->redirect('/forgot-password');
    }
}
