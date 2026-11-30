<?php

namespace App\Controllers\Reports;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\Report;
use App\Services\ReportForm;

/**
 * POST /reports - modal "Báo cáo" trên trang chi tiết bài đăng và trang hồ sơ.
 *
 * Đối tượng (PRODUCT hay USER), lý do trong ENUM, độ dài mô tả và số ảnh bằng chứng đều được kiểm
 * ở ReportForm/Report trước, nhưng cổng thật vẫn là trg_reports_bi cùng hai UNIQUE KEY
 * uq_report_open_product / uq_report_open_user: gửi trùng báo cáo còn mở nhận thông báo tiếng Việt
 * chứ không tạo dòng thứ hai.
 */
final class ReportController extends Controller
{
    public function store(Request $request): Response
    {
        $targetType = strtoupper($request->str('target_type'));

        if (!in_array($targetType, Report::TARGETS, true)) {
            throw new BusinessException('Đối tượng báo cáo không hợp lệ.');
        }

        $productId = $targetType === 'PRODUCT' ? $this->positiveId($request->input('product_id')) : null;
        $reportedUserId = $targetType === 'USER' ? $this->positiveId($request->input('reported_user_id')) : null;

        $reportId = ReportForm::submit(
            (int) Auth::id(),
            $targetType,
            $productId,
            $reportedUserId,
            strtoupper($request->str('reason')),
            $request->str('description'),
            $request->filesList('evidence')
        );

        Flash::success('Đã gửi báo cáo #' . $reportId . '. Quản trị viên sẽ phản hồi trong hàng đợi xử lý.');

        return $this->back();
    }

    /** id đối tượng phải > 0; form ẩn hoặc gõ tay id rỗng bị chặn ngay ở đây. */
    private function positiveId(mixed $value): ?int
    {
        $id = is_numeric($value) ? (int) $value : 0;

        if ($id <= 0) {
            throw new BusinessException('Thiếu đối tượng báo cáo, hãy bấm nút "Báo cáo" từ trang chi tiết.');
        }

        return $id;
    }
}
