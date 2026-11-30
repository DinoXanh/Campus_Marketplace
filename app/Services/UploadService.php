<?php

namespace App\Services;

use App\Core\BusinessException;
use App\Core\Logger;
use finfo;

/**
 * Lưu ảnh upload vào public/uploads theo cấu trúc uploads/<thư mục>/<tên ngẫu nhiên>.<ext>.
 *
 * Kiểm tra bắt buộc: kích thước, MIME thật bằng finfo (không tin phần mở rộng trình duyệt gửi),
 * đổi tên file sang chuỗi ngẫu nhiên để chặn đường dẫn trùng và tấn công ẩn file.
 */
final class UploadService
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    /** Ảnh sản phẩm: mỗi ảnh tối đa 3MB (DB còn chặn cứng 5MB trong chk_img_size). */
    private const PRODUCT_MAX_BYTES = 3 * 1024 * 1024;

    /** Cạnh dài nhất của thumbnail JPEG tạo bằng GD. */
    private const THUMB_EDGE = 480;

    /** Ảnh đại diện: định dạng được chấp nhận => phần mở rộng ghi ra đĩa. */
    private const IMAGE_MIME = [
        'image/jpeg' => 'jpg',
        'image/pjpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * @param array<string, mixed> $file Mục trong $_FILES đã chuẩn hoá bởi Request::file()
     * @param string               $label danh từ dùng trong thông báo lỗi tiếng Việt
     * @return string Đường dẫn tương đối lưu vào cột avatar_url, vd "uploads/avatars/a1b2....jpg"
     */
    public static function storeImage(array $file, string $directory = 'avatars', string $label = 'Ảnh đại diện'): string
    {
        self::checkUploadError($file, mb_strtolower($label));

        if ((int) ($file['size'] ?? 0) > self::MAX_BYTES) {
            throw new BusinessException($label . ' tối đa 2MB.');
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');

        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new BusinessException('File upload không hợp lệ.');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
        $extension = self::IMAGE_MIME[strtolower(trim((string) $mime))] ?? null;

        if ($extension === null) {
            throw new BusinessException($label . ' phải là file JPG, PNG hoặc WebP.');
        }

        $directory = preg_replace('/[^a-z0-9_-]/i', '', $directory) ?? 'avatars';
        $targetDir = PUBLIC_PATH . '/uploads/' . $directory;

        if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            Logger::error('Không tạo được thư mục upload: ' . $targetDir);

            throw new BusinessException('Hệ thống chưa sẵn sàng nhận ảnh, vui lòng thử lại sau.');
        }

        $fileName = bin2hex(random_bytes(16)) . '.' . $extension;

        if (!move_uploaded_file($tmpPath, $targetDir . '/' . $fileName)) {
            Logger::error('Không di chuyển được file upload vào ' . $targetDir);

            throw new BusinessException('Không lưu được ảnh, vui lòng thử lại sau.');
        }

        @chmod($targetDir . '/' . $fileName, 0644);

        return 'uploads/' . $directory . '/' . $fileName;
    }

    /**
     * Lưu một ảnh sản phẩm vào uploads/products/{yyyy}/{mm}/ và tạo thumbnail JPEG bằng GD.
     *
     * Mảng trả về dùng trực tiếp cho tham số p_images của sp_post_product và cho
     * INSERT product_images: url, mime, size, width, height, thumb. Mime lưu ra là chuỗi chuẩn
     * (image/pjpeg được đổi thành image/jpeg) để qua được chk_img_mime.
     *
     * @param array<string, mixed> $file mục trong $_FILES đã chuẩn hoá bởi Request::filesList()
     * @return array<string, mixed>
     */
    public static function storeProductImage(array $file): array
    {
        self::checkUploadError($file, 'ảnh sản phẩm');

        $size = (int) ($file['size'] ?? 0);

        if ($size > self::PRODUCT_MAX_BYTES) {
            throw new BusinessException('Mỗi ảnh sản phẩm tối đa 3MB.');
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');

        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new BusinessException('File upload không hợp lệ.');
        }

        $detected = strtolower(trim((string) (new finfo(FILEINFO_MIME_TYPE))->file($tmpPath)));
        $extension = self::IMAGE_MIME[$detected] ?? null;

        if ($extension === null) {
            throw new BusinessException('Ảnh sản phẩm phải là file JPG, PNG hoặc WebP (không chấp nhận file đổi đuôi).');
        }

        $mime = $extension === 'jpg' ? 'image/jpeg' : 'image/' . $extension;
        $dimensions = @getimagesize($tmpPath);

        if ($dimensions === false || (int) $dimensions[0] < 1 || (int) $dimensions[1] < 1) {
            throw new BusinessException('Không đọc được kích thước ảnh, vui lòng chọn ảnh khác.');
        }

        $relativeDir = 'uploads/products/' . date('Y') . '/' . date('m');
        $targetDir = PUBLIC_PATH . '/' . $relativeDir;

        if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            Logger::error('Không tạo được thư mục upload: ' . $targetDir);

            throw new BusinessException('Hệ thống chưa sẵn sàng nhận ảnh, vui lòng thử lại sau.');
        }

        $baseName = bin2hex(random_bytes(16));

        if (!move_uploaded_file($tmpPath, $targetDir . '/' . $baseName . '.' . $extension)) {
            Logger::error('Không di chuyển được file upload vào ' . $targetDir);

            throw new BusinessException('Không lưu được ảnh, vui lòng thử lại sau.');
        }

        $relative = $relativeDir . '/' . $baseName . '.' . $extension;
        @chmod(PUBLIC_PATH . '/' . $relative, 0644);

        return [
            'url' => $relative,
            'mime' => $mime,
            'size' => $size,
            'width' => (int) $dimensions[0],
            'height' => (int) $dimensions[1],
            'thumb' => self::makeThumbnail($relative, $baseName, $relativeDir),
        ];
    }

    /**
     * Thumbnail JPEG cạnh dài nhất THUMB_EDGE px. Nếu môi trường chưa bật extension gd thì
     * dùng lại chính ảnh gốc (thumbnail_url trong DB vốn do trigger đồng bộ từ ảnh chính).
     */
    private static function makeThumbnail(string $relative, string $baseName, string $relativeDir): string
    {
        if (!extension_loaded('gd')) {
            return $relative;
        }

        $sourcePath = PUBLIC_PATH . '/' . $relative;
        $bytes = @file_get_contents($sourcePath);

        if ($bytes === false) {
            return $relative;
        }

        $source = @imagecreatefromstring($bytes);

        if ($source === false) {
            return $relative;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::THUMB_EDGE / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        // Nền trắng để ảnh PNG trong suốt không bị đen khi ép về JPEG
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        $thumbRelative = $relativeDir . '/' . $baseName . '_t.jpg';

        if (imagejpeg($canvas, PUBLIC_PATH . '/' . $thumbRelative, 82)) {
            @chmod(PUBLIC_PATH . '/' . $thumbRelative, 0644);
        } else {
            $thumbRelative = $relative;
        }

        imagedestroy($canvas);
        imagedestroy($source);

        return $thumbRelative;
    }

    /** Xóa ảnh đã lưu (chỉ file nằm trong public/uploads do chính service này tạo ra). */
    public static function deleteImage(?string $relativePath): void
    {
        if (!self::isUploadsPath($relativePath)) {
            return;
        }

        $full = PUBLIC_PATH . '/' . $relativePath;

        if (is_file($full)) {
            @unlink($full);
        }

        // Ảnh sản phẩm luôn có thumbnail đi kèm <base>_t.jpg
        $thumb = preg_replace('/\.[a-z0-9]+$/i', '', (string) $relativePath) . '_t.jpg';

        if ($thumb !== $relativePath && is_file(PUBLIC_PATH . '/' . $thumb)) {
            @unlink(PUBLIC_PATH . '/' . $thumb);
        }
    }

    /**
     * Chặn mọi đường dẫn lạ: chỉ nhận chuỗi "uploads/..." trỏ vào file ảnh trong public/uploads.
     */
    private static function isUploadsPath(?string $relativePath): bool
    {
        if ($relativePath === null || $relativePath === '' || str_contains($relativePath, '..') || str_contains($relativePath, '\\')) {
            return false;
        }

        return preg_match('#^uploads/[a-z0-9_-]+(/[a-z0-9_-]+)*/[a-f0-9]{32}(_t)?\.(jpg|png|webp)$#i', $relativePath) === 1;
    }

    /** @param array<string, mixed> $file */
    private static function checkUploadError(array $file, string $label = 'ảnh đại diện'): void
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        $messages = [
            UPLOAD_ERR_INI_SIZE => 'Kích thước ' . $label . ' vượt quá giới hạn upload của PHP (upload_max_filesize).',
            UPLOAD_ERR_FORM_SIZE => $label . ' vượt quá giới hạn biểu mẫu.',
            UPLOAD_ERR_PARTIAL => $label . ' chỉ được upload một phần, vui lòng thử lại.',
            UPLOAD_ERR_NO_FILE => 'Chưa chọn ' . $label . '.',
            UPLOAD_ERR_NO_TMP_DIR => 'Hệ thống thiếu thư mục tạm cho upload.',
            UPLOAD_ERR_CANT_WRITE => 'Không ghi được file lên máy chủ.',
        ];

        if ($error === UPLOAD_ERR_OK) {
            return;
        }

        throw new BusinessException($messages[$error] ?? 'Không nhận được file ảnh.');
    }
}
