<?php

namespace App\Services;

use App\Core\Env;

final class AccountEmail
{
    private static function emailLink(string $path): string
    {
        $baseUrl = rtrim(
            (string) Env::get(
                'MAIL_BASE_URL',
                'http://localhost:8080/Campus_Marketplace'
            ),
            '/'
        );

        return $baseUrl . '/' . ltrim($path, '/');
    }

    public static function verificationLink(string $plainToken): string
    {
        return self::emailLink(
            '/verify-email?token=' . rawurlencode($plainToken)
        );
    }

    public static function resetLink(string $plainToken): string
    {
        return self::emailLink(
            '/reset-password?token=' . rawurlencode($plainToken)
        );
    }

    public static function sendVerification(
        string $email,
        string $fullName,
        string $plainToken
    ): array {
        $link = self::verificationLink($plainToken);

        return MailService::send(
            $email,
            'Xác thực email - Campus Marketplace',
            self::wrap(
                'Xin chào ' . $fullName . ',',
                'Cảm ơn bạn đã đăng ký Campus Marketplace. Vui lòng xác thực email sinh viên để kích hoạt tài khoản. Liên kết có thời hạn và chỉ sử dụng được một lần.',
                'Xác thực tài khoản',
                $link
            ),
            "Xác thực email Campus Marketplace.\nVui lòng mở liên kết: {$link}"
        );
    }

    public static function sendPasswordReset(
        string $email,
        string $fullName,
        string $plainToken
    ): array {
        $link = self::resetLink($plainToken);

        return MailService::send(
            $email,
            'Đặt lại mật khẩu - Campus Marketplace',
            self::wrap(
                'Xin chào ' . $fullName . ',',
                'Chúng tôi đã nhận được yêu cầu đặt lại mật khẩu của bạn. Nhấn nút bên dưới để tạo mật khẩu mới. Nếu bạn không thực hiện yêu cầu này, vui lòng bỏ qua email.',
                'Đặt lại mật khẩu',
                $link
            ),
            "Đặt lại mật khẩu Campus Marketplace.\nVui lòng mở liên kết: {$link}"
        );
    }

    private static function wrap(
        string $greeting,
        string $intro,
        string $buttonLabel,
        string $link
    ): string {
        $safeLink = e($link);
        $siteName = e(
            (string) config('app.name', 'Campus Marketplace')
        );

        return '
        <div style="
            background:#F1F5F9;
            padding:30px 12px;
            font-family:Arial,Helvetica,sans-serif;
            color:#0F172A;
            line-height:1.7;
        ">
            <table role="presentation" width="100%"
                cellspacing="0" cellpadding="0"
                style="max-width:600px;margin:auto;
                background:#FFFFFF;border:1px solid #E2E8F0;">

                <tr>
                    <td style="
                        background:#2563EB;
                        padding:28px;
                        text-align:center;
                        color:#FFFFFF;
                    ">
                        <h1 style="margin:0;font-size:24px;">
                            ' . $siteName . '
                        </h1>

                        <p style="margin:8px 0 0;font-size:13px;">
                            Nền tảng mua bán đồ cũ dành cho sinh viên
                        </p>
                    </td>
                </tr>

                <tr>
                    <td style="padding:32px 24px;">

                        <h2 style="margin:0 0 20px;font-size:22px;">
                            ' . e($buttonLabel) . '
                        </h2>

                        <p>' . e($greeting) . '</p>

                        <p>' . e($intro) . '</p>

                        <table role="presentation"
                            cellspacing="0" cellpadding="0"
                            align="center"
                            style="margin:28px auto;">
                            <tr>
                                <td bgcolor="#2563EB"
                                    style="border-radius:8px;">
                                    <a href="' . $safeLink . '"
                                        style="
                                            display:inline-block;
                                            padding:14px 28px;
                                            color:#FFFFFF;
                                            text-decoration:none;
                                            font-weight:bold;
                                        ">
                                        ' . e($buttonLabel) . '
                                    </a>
                                </td>
                            </tr>
                        </table>

                        <p style="font-size:13px;color:#64748B;">
                            Nếu nút trên không hoạt động,
                            hãy sao chép liên kết sau vào trình duyệt:
                        </p>

                        <p style="
                            font-size:12px;
                            background:#F8FAFC;
                            padding:14px;
                            border:1px solid #E2E8F0;
                            word-break:break-all;
                        ">
                            <a href="' . $safeLink . '"
                                style="color:#2563EB;">
                                ' . $safeLink . '
                            </a>
                        </p>

                    </td>
                </tr>

                <tr>
                    <td style="
                        background:#F8FAFC;
                        padding:20px;
                        text-align:center;
                        font-size:12px;
                        color:#64748B;
                    ">
                        <strong>' . $siteName . '</strong>
                        <br>
                        Email được gửi tự động, vui lòng không trả lời.
                    </td>
                </tr>

            </table>
        </div>';
    }
}
