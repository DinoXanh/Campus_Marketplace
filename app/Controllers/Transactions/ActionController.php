<?php

namespace App\Controllers\Transactions;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\MeetPoint;
use App\Models\Transaction;
use App\Models\UniversityDomain;
use App\Services\TransactionAccess;
use App\Services\TransactionForm;

/**
 * Sáu hành động nghiệp vụ trên một giao dịch, mỗi hành động một route POST:
 * /transactions/{id}/confirm|reject|terms|start|handover|cancel.
 *
 * Controller chỉ làm hai việc: chặn người ngoài xem đơn (assertVisible) rồi gọi đúng thủ tục
 * sp_*, và chuẩn bị dữ liệu hình thức (giá, giờ, điểm hẹn). Tư cách người thao tác, máy trạng
 * thái, quy tắc "bài còn đang bán", "phải có điểm hẹn", "phải có thanh toán sandbox"... đều do
 * trigger và thủ tục trong DB quyết; Handler biến SQLSTATE 45000 thành flash tiếng Việt.
 */
final class ActionController extends Controller
{
    /** Độ dài cột transactions.cancel_reason và tham số p_reason của thủ tục. */
    private const REASON_MAX = 255;

    /** Người bán chấp nhận yêu cầu mua, đồng thời chốt điểm hẹn + giờ hẹn. */
    public function confirm(Request $request): Response
    {
        $transaction = $this->visible();
        $id = (int) $transaction['transaction_id'];

        Transaction::confirm($id, (int) Auth::id(), $this->pointFromRequest($request), TransactionForm::meetTime($request->str('meet_time')));

        Flash::success('Đã xác nhận yêu cầu mua. Bài đăng chuyển sang "Đang giữ chỗ" và các yêu cầu chờ khác bị hủy.');

        return $this->redirect('transactions/' . $id);
    }

    /** Người bán từ chối: DB tự đặt lý do mặc định nếu để trống. */
    public function reject(Request $request): Response
    {
        $transaction = $this->visible();
        $id = (int) $transaction['transaction_id'];

        Transaction::reject($id, (int) Auth::id(), $this->reason($request->str('reason')));

        Flash::success('Đã từ chối yêu cầu mua. Bài đăng vẫn ở trạng thái "Đang bán".');

        return $this->redirect('transactions/' . $id);
    }

    /**
     * Hai bên thống nhất lại điều khoản. Trường để trống được truyền NULL nghĩa là "giữ nguyên",
     * đúng cách sp_agree_terms dùng IFNULL.
     */
    public function terms(Request $request): Response
    {
        $transaction = $this->visible();
        $id = (int) $transaction['transaction_id'];

        Transaction::agreeTerms(
            $id,
            (int) Auth::id(),
            TransactionForm::price($request->str('price'), 'giá thỏa thuận'),
            $this->pointFromRequest($request),
            TransactionForm::meetTime($request->str('meet_time')),
            TransactionForm::method($request->str('payment_method'), true)
        );

        Flash::success('Đã cập nhật điều khoản giao dịch và tin hệ thống vào khung chat.');

        return $this->redirect('transactions/' . $id);
    }

    /** Bắt đầu giao dịch tại điểm hẹn đã chốt. */
    public function start(Request $request): Response
    {
        $transaction = $this->visible();
        $id = (int) $transaction['transaction_id'];

        Transaction::start($id, (int) Auth::id());

        Flash::success('Giao dịch đang diễn ra. Hai bên gặp nhau tại điểm hẹn đã chốt.');

        return $this->redirect('transactions/' . $id);
    }

    /**
     * Mỗi bên tự xác nhận đã giao/nhận hàng. sp_confirm_handover trả trạng thái mới qua OUT nên
     * thông báo ở đây nói đúng việc vừa xảy ra: chờ bên kia, hay cả hai đã xác nhận => hoàn thành.
     */
    public function handover(Request $request): Response
    {
        $transaction = $this->visible();
        $id = (int) $transaction['transaction_id'];
        $isBuyer = TransactionAccess::role($transaction, (int) Auth::id()) === TransactionAccess::ROLE_BUYER;

        $status = Transaction::confirmHandover($id, (int) Auth::id());

        Flash::success($status === 'COMPLETED'
            ? 'Cả hai bên đã xác nhận, giao dịch hoàn thành và bài đăng chuyển sang "Đã bán".'
            : ($isBuyer ? 'Đã ghi nhận bạn xác nhận nhận hàng, chờ người bán xác nhận giao hàng.'
                        : 'Đã ghi nhận bạn xác nhận giao hàng, chờ người mua xác nhận nhận hàng.'));

        return $this->redirect('transactions/' . $id);
    }

    /**
     * Hủy đơn kèm lý do và lựa chọn bán lại. relist_on_cancel chỉ có tác dụng khi hủy sau bước
     * xác nhận: 1 = bài về "Đang bán", 0 = DB ẩn bài (sp_i_product_release).
     */
    public function cancel(Request $request): Response
    {
        $transaction = $this->visible();
        $id = (int) $transaction['transaction_id'];

        Transaction::cancel(
            $id,
            (int) Auth::id(),
            $this->reason($request->str('reason'), 'lý do hủy') ?? '',
            TransactionForm::relist($request->input('relist'))
        );

        Flash::success('Đã hủy giao dịch. Trạng thái bài đăng được cập nhật theo lựa chọn bán lại.');

        return $this->redirect('transactions/' . $id);
    }

    /** Đọc đơn theo id trên URL và chặn người ngoài (404 khi không có đơn, 403 khi không liên quan). */
    private function visible(): array
    {
        return TransactionAccess::assertVisible((int) $this->request->param('id', 0));
    }

    /** Chuỗi rỗng -> NULL để thủ tục tự chọn lý do mặc định; quá dài -> báo lỗi tiếng Việt. */
    private function reason(string $raw, string $label = 'lý do'): ?string
    {
        $text = trim($raw);

        if ($text === '') {
            return null;
        }

        if (mb_strlen($text) > self::REASON_MAX) {
            throw new BusinessException($label . ' tối đa ' . self::REASON_MAX . ' ký tự.');
        }

        return $text;
    }

    /**
     * Điểm hẹn từ form: hoặc point_id của một điểm gợi ý đã chọn trên bản đồ, hoặc tọa độ tự do
     * người dùng bấm. Bán kính cho phép kiểm tra ở server (JS chỉ là gợi ý trên giao diện) và
     * điểm tự do được ghi thành một dòng meeting_points point_type = CUSTOM.
     */
    private function pointFromRequest(Request $request): ?int
    {
        $pointId = TransactionForm::pointId($request->input('meeting_point_id'));

        if ($pointId !== null) {
            return $pointId;
        }

        $latitude = $request->str('free_latitude');
        $longitude = $request->str('free_longitude');

        if ($latitude === '' && $longitude === '') {
            return null;
        }

        if (!is_numeric($latitude) || !is_numeric($longitude)) {
            throw new BusinessException('Tọa độ điểm hẹn tự chọn không hợp lệ.');
        }

        $lat = (float) $latitude;
        $lng = (float) $longitude;

        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw new BusinessException('Vị trí bạn chọn ngoài phạm vi tọa độ hợp lệ.');
        }

        $this->assertInsideCampus($lat, $lng);

        return MeetPoint::createCustom((int) Auth::id(), (int) (Auth::user()['domain_id'] ?? 0), $lat, $lng);
    }

    /** Điểm tự do phải nằm trong config(map.free_radius) tính từ tâm trường của người dùng. */
    private function assertInsideCampus(float $latitude, float $longitude): void
    {
        $domainId = (int) (Auth::user()['domain_id'] ?? 0);
        $campus = UniversityDomain::campus($domainId > 0 ? $domainId : null);

        if ($campus === null) {
            throw new BusinessException('Trường của bạn chưa có tọa độ nên chưa dùng được điểm tự chọn, hãy chọn điểm gợi ý.');
        }

        $radius = (int) config('map.free_radius', 1500);
        $distance = MeetPoint::distanceMeters(
            (float) $campus['campus_latitude'],
            (float) $campus['campus_longitude'],
            $latitude,
            $longitude
        );

        if ($distance > $radius) {
            throw new BusinessException(sprintf(
                'Điểm tự chọn phải nằm trong bán kính %s m quanh trường (bạn đang chọn cách trường %s m).',
                number_format($radius, 0, ',', '.'),
                number_format($distance, 0, ',', '.')
            ));
        }
    }
}
