<?php

namespace App\Controllers\Auth;

use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\Response;
use App\Core\Session;
use App\Core\Token;
use App\Models\Setting;
use App\Models\User;
use App\Models\VerificationToken;
use App\Services\AccountEmail;

/**
 * Xác thực email trường sau khi đăng ký và gửi lại email xác thực.
 *
 * Token trong liên kết được băm bằng SHA-256 rồi mới đưa vào sp_verify_email, nên đây là
 * request hợp lệ duy nhất mà hệ thống "ghi" mà không cần CSRF: tính xác thực nằm ở token
 * dùng một lần trong liên kết (thủ tục raise lỗi nếu mã sai/hết hạn/đã dùng).
 */
final class VerifyEmailController extends Controller
{
    /** Số giây chờ giữa hai lần gửi lại email (chống spam, đọc từ system_settings nếu có). */
    private const RESEND_COOLDOWN_KEY = 'verification_resend_seconds';

    public function show(): Response
    {
        $plainToken = Token::fromRequest((string) $this->request->query('token'));

        if ($plainToken === '') {
            return $this->view('auth/verify-email', [
                'title' => 'Xác thực email',
                'pendingEmail' => (string) Session::get('_pending_email', ''),
            ]);
        }

        try {
            $userId = VerificationToken::verifyEmail(Token::hash($plainToken));
        } catch (BusinessException $e) {
            Flash::error($e->getMessage());

            return $this->redirect('/verify-email');
        }

        $user = User::findById($userId);

        Session::forget('_pending_email');
        Flash::success('Email ' . (string) ($user['email'] ?? '') . ' đã được xác thực. Bạn có thể đăng nhập để sử dụng đầy đủ chức năng.');

        return $this->redirect('/login');
    }

    /**
     * Gửi lại email xác thực theo email người dùng nhập.
     * Response luôn giống nhau dù email có tồn tại hay không để không dò được tài khoản.
     */
    public function resend(): Response
    {
        $data = $this->validate([
            'email' => 'required|email|max:190',
        ], ['email' => 'email']);

        $email = strtolower((string) $data['email']);
        $user = User::findByEmail($email);
        $cooldown = max(10, Setting::int(self::RESEND_COOLDOWN_KEY, 60));

        if ($user !== null && (string) $user['status'] === 'UNVERIFIED') {
            $wait = VerificationToken::secondsUntilNextIssue(
                (int) $user['user_id'],
                VerificationToken::TYPE_VERIFY_EMAIL,
                $cooldown
            );

            if ($wait > 0) {
                Flash::warning('Bạn vừa yêu cầu gửi mã xác thực. Vui lòng chờ ' . $wait . ' giây rồi thử lại.');

                return $this->redirect('/verify-email');
            }

            $token = Token::generate();
            VerificationToken::issue((int) $user['user_id'], VerificationToken::TYPE_VERIFY_EMAIL, $token['hash']);
            AccountEmail::sendVerification($email, (string) $user['full_name'], $token['plain']);

            $this->showDemoLink(AccountEmail::verificationLink($token['plain']));
        }

        Session::set('_pending_email', $email);
        Flash::info('Nếu email thuộc tài khoản chưa xác thực, chúng tôi đã gửi lại liên kết xác thực.');

        return $this->redirect('/verify-email');
    }
}
