<?php

namespace App\Services;

use App\Core\BusinessException;
use App\Core\Logger;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Gửi email nghiệp vụ.
 *
 * - MAIL_MAILER=smtp: dùng PHPMailer/SMTP theo .env (cần composer require phpmailer/php-email-use).
 * - MAIL_MAILER=log hoặc APP_ENV=local: ghi toàn bộ nội dung ra storage/mails/ để xem khi demo;
 *   liên kết xác thực còn được hiển thị ngay trên màn hình (xem Controller).
 */
final class MailService
{
    /** @return array{mailer: string, path: string|null} */
    public static function send(string $to, string $subject, string $htmlBody, string $textBody = ''): array
    {
        $textBody = $textBody === '' ? trim(strip_tags($htmlBody)) : $textBody;

        $path = self::shouldWriteFiles() ? self::writeFile($to, $subject, $htmlBody, $textBody) : null;

        if (self::mailer() === 'smtp') {
            self::sendSmtp($to, $subject, $htmlBody, $textBody);

            return ['mailer' => 'smtp', 'path' => $path];
        }

        Logger::info('Email ghi ra file (mailer=log): ' . $subject, ['to' => $to, 'path' => $path]);

        return ['mailer' => 'log', 'path' => $path];
    }

    public static function mailer(): string
    {
        return strtolower((string) config('mail.mailer', 'log'));
    }

    /** Bản local luôn cần xem lại nội dung email nên luôn ghi file, kể cả khi cấu hình smtp. */
    private static function shouldWriteFiles(): bool
    {
        return is_local_env() || self::mailer() === 'log';
    }

    /** @return string Đường dẫn file .eml đã ghi. */
    private static function writeFile(string $to, string $subject, string $htmlBody, string $textBody): string
    {
        $dir = storage_path('mails/' . date('Y-m-d'));

        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            Logger::warning('Không tạo được thư mục storage/mails: ' . $dir);
        }

        $name = date('His') . '-' . substr(hash('sha256', $to . $subject . microtime()), 0, 10) . '.eml';
        $file = $dir . '/' . $name;

        $content = sprintf(
            "Date: %s\r\nFrom: %s\r\nTo: %s\r\nSubject: %s\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n%s\r\n\r\n-- text version --\r\n%s\r\n",
            date('r'),
            (string) config('mail.from_address'),
            $to,
            $subject,
            $htmlBody,
            $textBody
        );

        file_put_contents($file, $content);

        return $file;
    }

    private static function sendSmtp(string $to, string $subject, string $htmlBody, string $textBody): void
    {
        if (!class_exists(PHPMailer::class)) {
            Logger::error('Chưa cài đặt PHPMailer.');

            throw new BusinessException(
              'Hệ thống gửi email chưa được cấu hình đầy đủ.'
            );
        }
        

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host = (string) config('mail.host');
            $mail->Port = (int) config('mail.port');
            $mail->SMTPAuth = (string) config('mail.username') !== '';
            $mail->Username = (string) config('mail.username');
            $mail->Password = (string) config('mail.password');

            $encryption = strtolower((string) config('mail.encryption'));

            if ($encryption === 'ssl' || $encryption === 'tls') {
                $mail->SMTPSecure = $encryption;
            }

            $mail->setFrom((string) config('mail.from_address'), (string) config('mail.from_name'));
            $mail->addAddress($to);
            $mail->CharSet = 'UTF-8';
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $textBody;
            $mail->send();
        } catch (\Throwable $e) {
            // Không để lộ nội dung email hay thông tin SMTP cho người dùng
            Logger::error('Gửi email thất bại: ' . $e->getMessage(), ['to' => $to, 'subject' => $subject]);

            throw new \App\Core\BusinessException('Không gửi được email, vui lòng thử lại sau.');
        }
    }
}
