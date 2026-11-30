<?php

namespace App\Services;

use App\Core\BusinessException;
use App\Models\Product;
use App\Models\Report;
use App\Models\User;

/**
 * Chuẩn bị một báo cáo vi phạm từ biểu mẫu: kiểm đối tượng tồn tại và không phải của mình,
 * nhận ảnh bằng chứng qua UploadService (MIME thật bằng finfo, tên random), rồi gọi sp_submit_report.
 *
 * Đây là tầng "lịch sự": báo sớm bằng tiếng Việt trước khi DB từ chối. trg_reports_bi và hai UNIQUE
 * KEY uq_report_open_* vẫn là cổng thật, kể cả khi ai đó bỏ qua form mà POST thẳng.
 */
final class ReportForm
{
    /** Ảnh bằng chứng lưu riêng để không lẫn vào uploads/products của bài đăng. */
    private const EVIDENCE_DIR = 'reports';

    /**
     * @param array<int, array<string, mixed>> $files mục đã chuẩn hoá của $_FILES['evidence']
     * @return int report_id mới
     */
    public static function submit(
        int $reporterId,
        string $targetType,
        ?int $productId,
        ?int $reportedUserId,
        string $reason,
        string $description,
        array $files = []
    ): int {
        $targetType = strtoupper(trim($targetType));

        if ($targetType === 'PRODUCT') {
            self::assertProduct($reporterId, (int) $productId);
        } elseif ($targetType === 'USER') {
            self::assertUser($reporterId, (int) $reportedUserId);
        } else {
            throw new BusinessException('Đối tượng báo cáo không hợp lệ.');
        }

        $evidence = self::storeEvidence($files);

        return Report::submit($reporterId, $targetType, $productId, $reportedUserId, $reason, $description, $evidence);
    }

    private static function assertProduct(int $reporterId, int $productId): void
    {
        $product = $productId > 0 ? Product::detail($productId) : null;

        if ($product === null) {
            throw new BusinessException('Không tìm thấy bài đăng để báo cáo.');
        }

        if ((int) $product['seller_id'] === $reporterId) {
            throw new BusinessException('Bạn không thể báo cáo bài đăng của chính mình.');
        }
    }

    private static function assertUser(int $reporterId, int $userId): void
    {
        $user = $userId > 0 ? User::findById($userId) : null;

        if ($user === null) {
            throw new BusinessException('Không tìm thấy tài khoản để báo cáo.');
        }

        if ($userId === $reporterId) {
            throw new BusinessException('Bạn không thể tự báo cáo chính mình.');
        }
    }

    /**
     * @param array<int, array<string, mixed>> $files
     * @return array<int, string> đường dẫn tương đối, tối đa Report::MAX_EVIDENCE
     */
    private static function storeEvidence(array $files): array
    {
        $paths = [];

        foreach ($files as $file) {
            if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if (count($paths) >= Report::MAX_EVIDENCE) {
                // Ảnh vượt quá số DB cho phép: bỏ chứ không lưu ra đĩa để không có file mồ côi.
                break;
            }

            $paths[] = UploadService::storeImage($file, self::EVIDENCE_DIR, 'Ảnh bằng chứng');
        }

        return $paths;
    }
}
