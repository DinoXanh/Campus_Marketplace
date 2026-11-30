<?php

namespace App\Controllers\Auth;

use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Database;
use App\Core\DatabaseException;
use App\Core\Logger;
use App\Core\Response;
use App\Core\Session;
use App\Core\Token;
use App\Core\ValidationException;
use App\Models\UniversityDomain;
use App\Models\User;
use App\Models\VerificationToken;
use App\Services\AccountEmail;

/**
 * Đăng ký tài khoản sinh viên.
 *
 * Quy tắc đề tài: chỉ email thuộc tên miền còn hoạt động trong university_domains, không trùng email,
 * mật khẩu bcrypt tối thiểu 8 ký tự gồm chữ và số, tài khoản khởi tạo ở trạng thái UNVERIFIED
 * và chỉ kích hoạt khi xác thực email qua liên kết (sp_verify_email).
 */
final class RegisterController extends Controller
{
    public function show(): Response
    {
        return $this->view('auth/register', [
            'title' => 'Đăng ký tài khoản',
            'domains' => UniversityDomain::active(),
        ]);
    }

    /**
     * @return Response 302 về /verify-email (kèm liên kết demo khi chạy local)
     */
    public function store(): Response
    {
        $data = $this->validate([
            'full_name' => 'required|min:2|max:100',
            'email' => 'required|email|max:190',
            'password' => 'required|password|max:72',
            'password_confirmation' => 'required',
            'student_code' => 'nullable|max:20',
            'faculty' => 'nullable|max:100',
            'phone' => 'nullable|phone|max:20',
        ], $this->labels());

        $email = $this->normalizeEmail((string) $data['email']);
        $errors = [];

        if ((string) $data['password'] !== (string) $data['password_confirmation']) {
            $errors['password_confirmation'] = 'Trường mật khẩu nhập lại không khớp.';
        }

        $domain = UniversityDomain::findByEmail($email);

        if ($domain === null) {
            $errors['email'] = 'Email phải thuộc tên miền trường được phép (' . $this->allowedDomainsHint() . ').';
        } elseif (User::emailExists($email)) {
            $errors['email'] = 'Email này đã có tài khoản. Vui lòng đăng nhập hoặc dùng email khác.';
        }

        if ($domain !== null && !isset($errors['email']) && $this->studentCodeTaken((int) $domain['domain_id'], (string) ($data['student_code'] ?? ''))) {
            $errors['student_code'] = 'Mã sinh viên này đã được dùng trong trường.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors, $this->request->body());
        }

        $userId = $this->createAccount($data, $email, (int) $domain['domain_id']);

        // Token bản rõ chỉ đi qua email/liên kết, database chỉ nhận bản băm SHA-256
        $token = Token::generate();
        VerificationToken::issue($userId, VerificationToken::TYPE_VERIFY_EMAIL, $token['hash']);
        AccountEmail::sendVerification($email, (string) $data['full_name'], $token['plain']);

        $this->showDemoLink(AccountEmail::verificationLink($token['plain']));
        $this->rememberPendingEmail($email);

        return $this->redirect('/verify-email');
    }

    /**
     * Tạo tài khoản UNVERIFIED. Trigger trg_users_bi tiếp tục kiểm tra tên miền ở tầng DB,
     * vì vậy nếu có race condition (đăng ký cùng email) thì DB vẫn từ chối.
     *
     * @param array<string, mixed> $data
     */
    private function createAccount(array $data, string $email, int $domainId): int
    {
        try {
            return User::register([
                'domain_id' => $domainId,
                'email' => $email,
                'password_hash' => password_hash((string) $data['password'], PASSWORD_BCRYPT),
                'full_name' => (string) $data['full_name'],
                'student_code' => ($data['student_code'] ?? '') === '' ? null : (string) $data['student_code'],
                'faculty' => ($data['faculty'] ?? '') === '' ? null : (string) $data['faculty'],
                'phone' => ($data['phone'] ?? '') === '' ? null : (string) $data['phone'],
            ]);
        } catch (DatabaseException $e) {
            // Vi phạm ràng buộc DB (trùng email/mã sinh viên do đăng ký đồng thời): không lộ chi tiết kỹ thuật
            Logger::exception($e, ['scene' => 'register', 'email' => $email]);

            throw new BusinessException('Không tạo được tài khoản, vui lòng kiểm tra lại thông tin và thử lại.');
        }
    }

    /** Lưu email vừa đăng ký để trang "xác thực email" gợi ý sẵn khi gửi lại. */
    private function rememberPendingEmail(string $email): void
    {
        Session::set('_pending_email', $email);
    }

    private function studentCodeTaken(int $domainId, string $studentCode): bool
    {
        if ($studentCode === '') {
            return false;
        }

        return (int) Database::scalar(
            'SELECT COUNT(*) FROM users WHERE domain_id = ? AND student_code = ?',
            [$domainId, $studentCode]
        ) > 0;
    }

    /** Email lưu/đối chiếu theo collation không phân biệt hoa thường: chuẩn hóa về chữ thường. */
    private function normalizeEmail(string $email): string
    {
        return strtolower(preg_replace('/\s+/', '', $email) ?? $email);
    }

    /** Gợi ý tên miền được phép, lấy từ danh sách đang hoạt động. */
    private function allowedDomainsHint(): string
    {
        $domains = array_map(
            static fn (array $domain): string => '@' . (string) $domain['email_domain'],
            UniversityDomain::active()
        );

        return $domains === [] ? 'chưa cấu hình' : implode(', ', $domains);
    }

    /** @param array<string, mixed> $data */
    private function labels(): array
    {
        return [
            'full_name' => 'họ tên',
            'email' => 'email trường',
            'password' => 'mật khẩu',
            'password_confirmation' => 'mật khẩu nhập lại',
            'student_code' => 'mã sinh viên',
            'faculty' => 'khoa',
            'phone' => 'số điện thoại',
        ];
    }
}
