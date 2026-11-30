<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Product;
use App\Models\Setting;
use App\Models\UniversityDomain;

/**
 * Các trang tĩnh mà footer liên kết tới: giới thiệu, điều khoản, quyền riêng tư, liên hệ,
 * an toàn giao dịch và câu hỏi thường gặp.
 *
 * Trang chỉ đọc, không thao tác nghiệp vụ nên không đi qua thủ tục sp_*. Tên trường, miền email
 * và các ngưỡng lấy từ DB (university_domains, system_settings) để câu chữ không cam kết trái
 * với luật đang chạy trong database.
 */
final class PageController extends Controller
{
    public function about(Request $request): Response
    {
        return $this->view('pages/about', [
            'title' => 'Giới thiệu - ' . $this->siteTitleSuffix(),
            'school' => $this->school(),
            'sellingCount' => $this->safeCount(),
            'rules' => $this->rules(),
        ]);
    }

    public function terms(Request $request): Response
    {
        return $this->view('pages/terms', [
            'title' => 'Điều khoản sử dụng - ' . $this->siteTitleSuffix(),
            'school' => $this->school(),
            'rules' => $this->rules(),
        ]);
    }

    public function privacy(Request $request): Response
    {
        return $this->view('pages/privacy', [
            'title' => 'Quyền riêng tư - ' . $this->siteTitleSuffix(),
            'school' => $this->school(),
            'rules' => $this->rules(),
        ]);
    }

    public function contact(Request $request): Response
    {
        return $this->view('pages/contact', [
            'title' => 'Liên hệ - ' . $this->siteTitleSuffix(),
            'school' => $this->school(),
        ]);
    }

    public function safety(Request $request): Response
    {
        return $this->view('pages/safety', [
            'title' => 'An toàn giao dịch - ' . $this->siteTitleSuffix(),
        ]);
    }

    public function faq(Request $request): Response
    {
        return $this->view('pages/faq', [
            'title' => 'Câu hỏi thường gặp - ' . $this->siteTitleSuffix(),
            'rules' => $this->rules(),
        ]);
    }

    private function siteTitleSuffix(): string
    {
        return (string) config('app.name', 'Campus Marketplace');
    }

    /**
     * @return array{name: string, short: string, domain: string}
     */
    private function school(): array
    {
        try {
            $rows = UniversityDomain::active();
        } catch (\Throwable) {
            $rows = [];
        }

        return [
            'name' => trim((string) ($rows[0]['university_name'] ?? '')) ?: 'nhà trường',
            'short' => trim((string) ($rows[0]['short_name'] ?? '')) ?: 'trường',
            'domain' => trim((string) ($rows[0]['email_domain'] ?? '')) ?: 'email trường',
        ];
    }

    private function safeCount(): int
    {
        try {
            return Product::sellingCount();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Ngưỡng nghiệp vụ đang bật trong system_settings.
     *
     * @return array<string, int>
     */
    private function rules(): array
    {
        try {
            return [
                'max_images' => Setting::int('max_images_per_product', 10),
                'max_active' => Setting::int('max_active_products_per_user', 100),
                'ttl_days' => Setting::int('product_ttl_days', 30),
                'pending_hours' => Setting::int('pending_tx_ttl_hours', 72),
                'review_days' => Setting::int('review_window_days', 30),
                'login_attempts' => Setting::int('login_max_attempts', 5),
                'lock_minutes' => Setting::int('login_lock_minutes', 15),
                'verify_hours' => Setting::int('verification_ttl_hours', 24),
            ];
        } catch (\Throwable) {
            return [
                'max_images' => 10,
                'max_active' => 100,
                'ttl_days' => 30,
                'pending_hours' => 72,
                'review_days' => 30,
                'login_attempts' => 5,
                'lock_minutes' => 15,
                'verify_hours' => 24,
            ];
        }
    }
}
