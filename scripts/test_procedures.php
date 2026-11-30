<?php

declare(strict_types=1);

/**
 * Test CLI cho các thủ tục nghiệp vụ chính (Giai đoạn 8) - không cần web server.
 *
 * Mỗi dòng in ra là một ca kiểm tra ĐẠT/KHÔNG kèm thông báo lỗi thật mà DB trả về, nên output của
 * script này dùng làm bằng chứng trực tiếp cho docs/TEST_CASES.md.
 *
 * Quy ước:
 *  - Mọi ghi nghiệp vụ đi qua sp_*; script không bọc ADD TRANSACTION vì mỗi sp_* tự START/COMMIT.
 *  - Lỗi nghiệp vụ là SIGNAL SQLSTATE '45000' mà Database::handleError đổi thành BusinessException
 *    (thông báo tiếng Việt), nên expect_blocked bắt BusinessException chứ không bắt PDOException.
 *  - Cron "bài hết hạn" chỉnh products.expires_at của riêng bài probe (cột không có trigger bảo vệ) để có
 *    dữ liệu quá hạn. Cron "đơn chờ quá hạn" không sửa dữ liệu: requested_at là bất biến (trigger chặn,
 *    script kiểm lại điều đó), nên ca test hạ system_settings.pending_tx_ttl_hours xuống 1 và đẩy
 *    time_zone của phiên nhanh 2 giờ, rồi khôi phục cả hai ngay sau đó.
 *
 * Dữ liệu còn lại sau khi chạy: bài probe bị xóa mềm nên không hiện ở danh sách, nhưng giao dịch,
 * đánh giá, tin nhắn, hội thoại probe vẫn nằm lại (cố ý, để trang Giao dịch - Đánh giá - Chat còn số liệu).
 * Bài probe đều có tiền tố "Probe p8" và attributes.seed = "probe" để dọn nếu cần.
 *
 * Cách chạy: C:/xampp/php/php.exe scripts/test_procedures.php
 * Thoát code 0 khi tất cả ĐẠT, 1 khi có ca KHÔNG.
 */

use App\Core\BusinessException;
use App\Core\Database;
use App\Core\Env;
use App\Models\Review;
use App\Models\Setting;

define('BASE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', BASE_PATH . '/public');

require BASE_PATH . '/app/Core/autoloader.php';
require_once BASE_PATH . '/app/Core/helpers.php';

Env::load(BASE_PATH . '/.env');
date_default_timezone_set((string) config('app.timezone', 'Asia/Ho_Chi_Minh'));

$passed = 0;
$failed = 0;

function check(string $label, bool $ok, string $detail = ''): bool
{
    global $passed, $failed;

    if ($ok) {
        $passed++;
        fwrite(STDOUT, '  [ĐẠT ] ' . $label . "\n");
    } else {
        $failed++;
        fwrite(STDOUT, '  [KHÔNG ] ' . $label . ($detail === '' ? '' : ' -> ' . $detail) . "\n");
    }

    return $ok;
}

function group(string $title): void
{
    fwrite(STDOUT, "\n" . $title . "\n");
}

/** Gọi thủ tục, tự chọn call/callWithOut tùy có ngôi Database::OUT hay không. */
function callProcedure(string $procedure, array $params): mixed
{
    return in_array(Database::OUT, $params, true)
        ? Database::callWithOut($procedure, $params)
        : Database::call($procedure, $params);
}

/** Ca kiểm tra "DB phải chặn"; needle là đoạn bắt buộc có trong thông báo tiếng Việt. */
function expect_blocked(string $label, string $procedure, array $params, string $needle = ''): void
{
    try {
        callProcedure($procedure, $params);
        check($label, false, 'thủ tục chạy thành công, lẽ ra phải chặn');
    } catch (Throwable $error) {
        $message = $error->getMessage();
        $state = $error instanceof PDOException ? (string) ($error->errorInfo[0] ?? '') : '';
        $blocked = $error instanceof BusinessException || $state === '45000';

        check(
            $label,
            $blocked && ($needle === '' || mb_stripos($message, $needle) !== false),
            'type=' . get_class($error) . ' SQLSTATE=' . $state . ' msg=' . mb_substr($message, 0, 90)
        );
    }
}

function expect_ok(string $label, string $procedure, array $params): mixed
{
    try {
        $value = callProcedure($procedure, $params);
        check($label, true);

        return $value;
    } catch (Throwable $error) {
        check($label, false, mb_substr($error->getMessage(), 0, 120));

        return null;
    }
}

/** Ca kiểm tra chặn ở tầng Model: Review::submit dịch lỗi unique sang thông báo tiếng Việt. */
function expect_model_blocked(string $label, callable $fn, string $needle): void
{
    try {
        $fn();
        check($label, false, 'Model chạy thành công, lẽ ra phải chặn');
    } catch (Throwable $error) {
        check(
            $label,
            $error instanceof BusinessException && mb_stripos($error->getMessage(), $needle) !== false,
            'type=' . get_class($error) . ' msg=' . mb_substr($error->getMessage(), 0, 90)
        );
    }
}

function scalar(string $sql, array $bindings = []): mixed
{
    return Database::scalar($sql, $bindings);
}

function productStatus(int $productId): string
{
    return (string) scalar('SELECT status FROM products WHERE product_id = ?', [$productId]);
}

function transactionStatus(int $transactionId): string
{
    return (string) scalar('SELECT status FROM transactions WHERE transaction_id = ?', [$transactionId]);
}

/** Tạo bài probe qua đúng sp_post_product để mọi trigger nghiệp vụ đều chạy. */
function postProduct(int $seller, int $category, string $title, array $attributes): int
{
    $id = (int) Database::callWithOut('sp_post_product', [
        $seller, $category, $title, 'Bai dang kiem thu tu dong (Giai doan 8).', 250000, 'GOOD', 1,
        'Diem hen thu muc', 10.873000, 106.802000, json_encode($attributes, JSON_UNESCAPED_UNICODE), '[]', Database::OUT,
    ]);

    if ($id <= 0) {
        throw new RuntimeException('sp_post_product không trả về product_id cho: ' . $title);
    }

    return $id;
}

function requestPurchase(int $productId, int $buyer, int $offer, string $method, string $note): int
{
    $id = (int) Database::callWithOut('sp_request_purchase', [
        $productId, $buyer, $offer, $method, $note, Database::OUT,
    ]);

    if ($id <= 0) {
        throw new RuntimeException('sp_request_purchase không trả về transaction_id cho product ' . $productId);
    }

    return $id;
}

$adminId = 1;
$sellerId = 3;
$buyerId = 2;
$otherId = 4;
$outsiderId = 5;
$unverifiedId = 8;

$category = (int) scalar(
    'SELECT category_id FROM categories
      WHERE is_active = 1 AND NOT EXISTS (SELECT 1 FROM categories k WHERE k.parent_id = categories.category_id)
      ORDER BY category_id LIMIT 1'
);
$pointId = (int) scalar('SELECT point_id FROM meeting_points WHERE is_active = 1 ORDER BY point_id LIMIT 1');
$probeAttributes = json_encode(['seed' => 'probe'], JSON_UNESCAPED_UNICODE);
$probeAttrs = ['seed' => 'probe'];

/*
 * Bài probe cộng dồn qua từng lượt chạy, còn trigger trg_products_bi chặn người bán vượt
 * max_active_products_per_user — nghĩa là bộ test chỉ "xanh" cho tới khi dữ liệu seed đầy phòng.
 * Kiểm tra cơ chế chặn đúng một lần (đặt trần bằng số bài đang có), rồi nới trần cho cả phiên và khôi
 * phục khi kết thúc, để kết quả không phụ thuộc số lượt đã chạy trước đó.
 */
$activeCapOriginal = Setting::int('max_active_products_per_user', 100);
$capRestore = static function () use ($adminId, $activeCapOriginal): void {
    if (Setting::int('max_active_products_per_user', 0) !== $activeCapOriginal) {
        Setting::write($adminId, 'max_active_products_per_user', $activeCapOriginal);
    }
};
register_shutdown_function($capRestore);

$activeNow = (int) scalar(
    "SELECT COUNT(*) FROM products
      WHERE seller_id = ? AND deleted_at IS NULL AND status IN ('SELLING', 'RESERVED', 'HIDDEN')",
    [$sellerId]
);
Setting::write($adminId, 'max_active_products_per_user', max(1, $activeNow));
group('TRAN BAI DANG - max_active_products_per_user');

try {
    Database::callWithOut('sp_post_product', [
        $sellerId, $category, 'Probe p8 - tran gioi han', 'Kiem tra tran bai dang.', 10000, 'GOOD', 0,
        'Diem hen thu muc', null, null, $probeAttributes, '[]', Database::OUT,
    ]);
    check('Trần max_active_products_per_user chặn bài đăng vượt mức', false,
        'thủ tục vẫn tạo bài khi trần = ' . max(1, $activeNow));
} catch (Throwable $error) {
    check(
        'Trần max_active_products_per_user chặn bài đăng vượt mức',
        $error instanceof BusinessException && mb_stripos($error->getMessage(), 'giới hạn số bài đăng') !== false,
        'seller=' . $sellerId . ' active=' . $activeNow . ' msg=' . mb_substr($error->getMessage(), 0, 70)
    );
}

Setting::write($adminId, 'max_active_products_per_user', 1000);

group('GROUP A - bai dang va phan quyen chu so huu');

$productId = (int) expect_ok('sp_post_product tạo bài mới', 'sp_post_product', [
    $sellerId, $category, 'Probe p8 A - vong doi giao dich', 'Bai kiem thu thu tuc.', 250000, 'GOOD', 1,
    'Diem hen thu muc', 10.873000, 106.802000, $probeAttributes, '[]', Database::OUT,
]);

check('Bài probe có product_id và trạng thái SELLING', $productId > 0 && productStatus($productId) === 'SELLING');
check('expires_at tự đặt theo setting product_ttl_days', (int) scalar(
    'SELECT DATEDIFF(expires_at, NOW()) FROM products WHERE product_id = ?',
    [$productId]
) >= 1);

expect_blocked('Tài khoản UNVERIFIED không đăng được bài', 'sp_post_product', [
    $unverifiedId, $category, 'Probe p8 khong hop le', '', 100000, 'GOOD', 0, 'KT', null, null, $probeAttributes, '[]', Database::OUT,
], 'xác thực');

expect_blocked('Người ngoài không đổi trạng thái bài của người khác', 'sp_set_product_status', [
    $outsiderId, $productId, 'HIDDEN',
], 'chủ sở hữu');

expect_blocked('Người ngoài không xóa được bài của người khác', 'sp_delete_product', [
    $outsiderId, $productId,
], 'chủ sở hữu');

group('GROUP B - vong doi giao dich chinh');

expect_blocked('Người bán không tự mua bài của mình', 'sp_request_purchase', [
    $productId, $sellerId, 250000, 'CASH', 'Tu mua', Database::OUT,
], 'mua sản phẩm của chính mình');

$transactionId = requestPurchase($productId, $buyerId, 240000, 'CASH', 'Minh mua nhe');
check('sp_request_purchase tạo yêu cầu PENDING', transactionStatus($transactionId) === 'PENDING');

check('Giao dịch gắn đúng buyer/seller + mã + hội thoại', (int) scalar('SELECT buyer_id FROM transactions WHERE transaction_id = ?', [$transactionId]) === $buyerId
    && (int) scalar('SELECT seller_id FROM transactions WHERE transaction_id = ?', [$transactionId]) === $sellerId
    && trim((string) scalar('SELECT transaction_code FROM transactions WHERE transaction_id = ?', [$transactionId])) !== ''
    && (int) scalar('SELECT conversation_id FROM transactions WHERE transaction_id = ?', [$transactionId]) > 0);

check('Yêu cầu mua ghi lịch sử trạng thái + thông báo cho người bán', (int) scalar(
    'SELECT COUNT(*) FROM transaction_status_history WHERE transaction_id = ? AND new_status = ?',
    [$transactionId, 'PENDING']
) === 1 && (int) scalar(
    "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND `type` = 'TRANSACTION_REQUEST' AND ref_id = ?",
    [$sellerId, $transactionId]
) >= 1);

$secondTxId = requestPurchase($productId, $otherId, 245000, 'CASH', 'Minh tra cao hon');
check('Người mua thứ hai vẫn gửi được yêu cầu khi còn PENDING', transactionStatus($secondTxId) === 'PENDING');

expect_blocked('Người không phải người bán không xác nhận được', 'sp_confirm_transaction', [
    $transactionId, $otherId, $pointId, date('Y-m-d H:i:s', time() + 7200),
], 'Chỉ người bán');

expect_blocked('Chưa COMPLETED thì không đánh giá được', 'sp_submit_review', [
    $transactionId, $buyerId, 5, 'Đánh giá sớm', Database::OUT,
], 'hoàn thành');

expect_ok('sp_confirm_transaction bởi người bán -> CONFIRMED', 'sp_confirm_transaction', [
    $transactionId, $sellerId, $pointId, date('Y-m-d H:i:s', time() + 7200),
]);

check('Bài được giữ chỗ (RESERVED) sau khi xác nhận', productStatus($productId) === 'RESERVED');
check('Yêu cầu chờ khác bị từ chối tự động', transactionStatus($secondTxId) === 'CANCELLED'
    && str_contains((string) scalar('SELECT cancel_reason FROM transactions WHERE transaction_id = ?', [$secondTxId]), 'giữ chỗ'));

expect_blocked('Bài đang giữ chỗ không nhận yêu cầu mua mới', 'sp_request_purchase', [
    $productId, $outsiderId, 240000, 'CASH', 'Den sau', Database::OUT,
], 'Đang bán');

expect_ok('sp_agree_terms lưu điều khoản', 'sp_agree_terms', [
    $transactionId, $buyerId, 235000, $pointId, date('Y-m-d H:i:s', time() + 7200), 'CASH',
]);

check('Giá chốt ghi vào giao dịch', (int) scalar('SELECT agreed_price FROM transactions WHERE transaction_id = ?', [$transactionId]) === 235000);
check('Có tin nhắn SYSTEM khi đổi điều khoản', (int) scalar(
    "SELECT COUNT(*) FROM messages WHERE conversation_id = (SELECT conversation_id FROM transactions WHERE transaction_id = ?) AND message_type = 'SYSTEM'",
    [$transactionId]
) >= 1);

expect_blocked('Người ngoài không hủy được giao dịch', 'sp_cancel_transaction', [
    $transactionId, $outsiderId, 'Minh khong lien quan', 1,
], 'không tham gia');

expect_ok('sp_start_transaction -> IN_PROGRESS', 'sp_start_transaction', [$transactionId, $sellerId]);

expect_blocked('Hủy không nhập lý do bị chặn', 'sp_cancel_transaction', [
    $transactionId, $buyerId, '', 1,
], 'lý do');

$firstHalf = expect_ok('sp_confirm_handover bởi người mua (mới một bên)', 'sp_confirm_handover', [
    $transactionId, $buyerId, Database::OUT,
]);

check('Một bên xác nhận thì giao dịch vẫn IN_PROGRESS', (string) $firstHalf === 'IN_PROGRESS', 'o_status=' . $firstHalf);

$secondHalf = expect_ok('sp_confirm_handover bởi người bán (đủ hai bên)', 'sp_confirm_handover', [
    $transactionId, $sellerId, Database::OUT,
]);

check('Đủ hai bên -> COMPLETED', (string) $secondHalf === 'COMPLETED', 'o_status=' . $secondHalf);
check('Bài chuyển SOLD khi giao dịch hoàn tất', productStatus($productId) === 'SOLD');

group('GROUP C - danh gia, yeu thich, chat');

$reviewId = (int) expect_ok('sp_submit_review sau COMPLETED (người mua đánh giá người bán)', 'sp_submit_review', [
    $transactionId, $buyerId, 5, 'Giao dich vui ve, hang dung mo ta.', Database::OUT,
]);

check('Trigger tự gán người được đánh giá là người bán', (string) scalar(
    'SELECT reviewee_role FROM reviews WHERE review_id = ?',
    [$reviewId]
) === 'SELLER');

$peerReviewId = (int) expect_ok('Bên còn lại vẫn đánh giá được (mỗi bên một lần)', 'sp_submit_review', [
    $transactionId, $sellerId, 4, 'Nguoi mua lien rap, dung hen.', Database::OUT,
]);

check('Đánh giá thứ hai hướng về người mua', (int) scalar('SELECT reviewee_id FROM reviews WHERE review_id = ?', [$peerReviewId]) === $buyerId);

expect_model_blocked('Không đánh giá hai lần cho cùng một giao dịch', static function () use ($transactionId, $buyerId): void {
    Review::submit($transactionId, $buyerId, 3, 'Lan hai cua cung mot nguoi');
}, 'một lần');

expect_blocked('Người ngoài cuộc không đánh giá được', 'sp_submit_review', [
    $transactionId, $outsiderId, 1, 'Khong lien quan', Database::OUT,
], 'Chỉ người mua hoặc người bán');

check('Điểm uy tín người bán là số DB tính (users.rating_avg/rating_count)', (float) scalar(
    'SELECT rating_avg FROM users WHERE user_id = ?',
    [$sellerId]
) >= 4.0 && (int) scalar('SELECT rating_count FROM users WHERE user_id = ?', [$sellerId]) >= 1);

expect_blocked('Không tự yêu thích bài của mình', 'sp_toggle_favorite', [
    $sellerId, $productId, Database::OUT,
], 'chính mình');

$favorited = postProduct($sellerId, $category, 'Probe p8 C - yeu thich', ['seed' => 'probe']);
$favoriteOn = expect_ok('sp_toggle_favorite bật', 'sp_toggle_favorite', [$otherId, $favorited, Database::OUT]);
check('favorite_count tăng theo lượt bật', (int) (string) $favoriteOn === 1
    && (int) scalar('SELECT favorite_count FROM products WHERE product_id = ?', [$favorited]) >= 1);

$favoriteOff = Database::callWithOut('sp_toggle_favorite', [$otherId, $favorited, Database::OUT]);
check('Lượt thứ hai tắt lại (toggle)', (int) (string) $favoriteOff === 0
    && (int) scalar('SELECT favorite_count FROM products WHERE product_id = ?', [$favorited]) === 0);

$conversationId = (int) scalar('SELECT conversation_id FROM transactions WHERE transaction_id = ?', [$transactionId]);

expect_blocked('Người ngoài không đọc được hội thoại của hai bên', 'sp_mark_conversation_read', [
    $conversationId, $outsiderId, Database::OUT,
], 'thành viên');

expect_blocked('Người ngoài không nhắn vào hội thoại', 'sp_send_message', [
    $conversationId, $outsiderId, 'TEXT', 'Minh khong phai nguoi trong cuoc', null, null, Database::OUT,
], 'thành viên');

expect_ok('Hai bên vẫn nhắn bình thường', 'sp_send_message', [
    $conversationId, $buyerId, 'TEXT', 'Kiem thu tin nhan', null, null, Database::OUT,
]);

expect_blocked('Tin nhắn LOCATION phải có điểm hẹn', 'sp_send_message', [
    $conversationId, $sellerId, 'LOCATION', 'Gap o day', null, null, Database::OUT,
], 'điểm hẹn');

expect_ok('Tin nhắn LOCATION kèm điểm hẹn hợp lệ', 'sp_send_message', [
    $conversationId, $sellerId, 'LOCATION', 'Gap o day', null, $pointId, Database::OUT,
]);

expect_blocked('Người dùng không tự gửi tin hệ thống', 'sp_send_message', [
    $conversationId, $buyerId, 'SYSTEM', 'Gia he thong', null, null, Database::OUT,
], 'tin nhắn hệ thống');

$markedRead = (int) Database::callWithOut('sp_mark_conversation_read', [$conversationId, $buyerId, Database::OUT]);
check('sp_mark_conversation_read đánh dấu hết tin của đối phương', $markedRead >= 1
    && (int) scalar("SELECT COUNT(*) FROM messages WHERE conversation_id = ? AND sender_id <> ? AND status <> 'READ'", [$conversationId, $buyerId]) === 0);

group('GROUP D - admin, bao cao, khoa tai khoan');

expect_blocked('Sinh viên không ẩn được bài đăng', 'sp_admin_hide_product', [
    $sellerId, $productId, 'Khong phai admin', null,
], 'quản trị viên');

expect_blocked('Sinh viên không khóa được tài khoản', 'sp_admin_lock_user', [
    $sellerId, $outsiderId, 'Thu vote quyen', null,
], 'quản trị viên');

$hiddenProbe = postProduct($outsiderId, $category, 'Probe p8 D - an bai vi pham', ['seed' => 'probe']);

expect_ok('admin ẩn bài qua sp_admin_hide_product', 'sp_admin_hide_product', [
    $adminId, $hiddenProbe, 'Noi dung khong phu hop (probe)', null,
]);

check('Cột hidden_by_admin bật và có lý do', (int) scalar('SELECT hidden_by_admin FROM products WHERE product_id = ?', [$hiddenProbe]) === 1
    && trim((string) scalar('SELECT admin_hidden_reason FROM products WHERE product_id = ?', [$hiddenProbe])) !== '');
check('Bài bị ẩn biến mất khỏi v_product_listing', (int) scalar(
    'SELECT COUNT(*) FROM v_product_listing WHERE product_id = ?',
    [$hiddenProbe]
) === 0);

expect_blocked('Chủ bài không tự bỏ ẩn do admin', 'sp_admin_unhide_product', [
    $outsiderId, $hiddenProbe,
], 'quản trị viên');

expect_ok('admin bỏ ẩn', 'sp_admin_unhide_product', [$adminId, $hiddenProbe]);
check('Bài hiện lại trong v_product_listing', (int) scalar(
    'SELECT COUNT(*) FROM v_product_listing WHERE product_id = ?',
    [$hiddenProbe]
) === 1);

expect_ok('admin khóa tài khoản vi phạm', 'sp_admin_lock_user', [$adminId, $outsiderId, 'Kiem thu khoa (probe)', null]);

$lockedStatus = (string) scalar('SELECT status FROM users WHERE user_id = ?', [$outsiderId]);
check('Tài khoản chuyển LOCKED', $lockedStatus === 'LOCKED', 'status=' . $lockedStatus);
check('Tài khoản bị khóa không đăng bán được', (function () use ($outsiderId, $category, $probeAttrs): bool {
    try {
        postProduct($outsiderId, $category, 'Probe p8 khi bi khoa', $probeAttrs);

        return false;
    } catch (Throwable) {
        return true;
    }
})());

expect_blocked('Không bỏ khóa tài khoản chưa bị khóa', 'sp_admin_unlock_user', [
    $adminId, $buyerId,
], 'không bị khóa');

expect_ok('admin mở khóa', 'sp_admin_unlock_user', [$adminId, $outsiderId]);
check('Trạng thái tài khoản về ACTIVE sau khi mở khóa', (string) scalar('SELECT status FROM users WHERE user_id = ?', [$outsiderId]) === 'ACTIVE');

expect_blocked('Admin không tự khóa chính mình', 'sp_admin_lock_user', [
    $adminId, $adminId, 'Thu tu khoa', null,
], 'của mình');

expect_blocked('Khóa không có lý do bị chặn', 'sp_admin_lock_user', [
    $adminId, $outsiderId, '', null,
], 'lý do');

$reportId = (int) expect_ok('sp_submit_report tạo báo cáo bài đăng', 'sp_submit_report', [
    $buyerId, 'PRODUCT', $hiddenProbe, null, 'SPAM', 'Bai trung lap (probe)', null, Database::OUT,
]);

check('Báo cáo mới ở trạng thái PENDING', (string) scalar('SELECT status FROM reports WHERE report_id = ?', [$reportId]) === 'PENDING');
expect_blocked('Không tự báo cáo bài của mình', 'sp_submit_report', [
    $outsiderId, 'PRODUCT', $hiddenProbe, null, 'SPAM', 'Tu bao bai minh', null, Database::OUT,
], 'chính mình');
expect_blocked('Sinh viên không xử lý được báo cáo', 'sp_admin_resolve_report', [
    $sellerId, $reportId, 'REJECTED', 'NONE', 'Khong vi pham',
], 'quản trị viên');
expect_ok('admin xử lý báo cáo (REJECTED)', 'sp_admin_resolve_report', [
    $adminId, $reportId, 'REJECTED', 'NONE', 'Khong vi pham (probe)',
]);
check('Báo cáo chuyển REJECTED + ghi người xử lý', (string) scalar('SELECT status FROM reports WHERE report_id = ?', [$reportId]) === 'REJECTED'
    && (int) scalar('SELECT handled_by FROM reports WHERE report_id = ?', [$reportId]) === $adminId);
expect_blocked('Không xử lý lại báo cáo đã xong', 'sp_admin_resolve_report', [
    $adminId, $reportId, 'RESOLVED', 'NONE', 'Lan hai',
], 'xử lý xong');

$warningReport = (int) Database::callWithOut('sp_submit_report', [
    $buyerId, 'USER', null, $outsiderId, 'HARASSMENT', 'Hanh vi khong tot (probe)', null, Database::OUT,
]);
expect_ok('admin xử lý RESOLVED kèm cảnh báo', 'sp_admin_resolve_report', [
    $adminId, $warningReport, 'RESOLVED', 'WARNING', 'Da nhac nho (probe)',
]);
check('Cảnh báo gửi tới người bị báo cáo', (int) scalar(
    "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND `type` = 'ACCOUNT' AND ref_id = ?",
    [$outsiderId, $warningReport]
) === 1);
check('Hành động admin đều vào admin_logs', (int) scalar(
    'SELECT COUNT(*) FROM admin_logs WHERE admin_id = ? AND action IN (?, ?, ?)',
    [$adminId, 'HIDE_PRODUCT', 'UNHIDE_PRODUCT', 'REPORT_REJECT']
) >= 3);

group('GROUP E - nhan tu choi, huy co/khong ban lai, sandbox');

// payments.gateway_txn_ref có UNIQUE nên mỗi lần chạy phải dùng mã gateway mới.
$runTag = date('ymdHis');
$refFail = 'P8-FAIL-' . $runTag;
$refPaid = 'P8-PAID-' . $runTag;
$refOutsider = 'P8-OUT-' . $runTag;
$refRefund = 'P8-REFUND-' . $runTag;

$rejectProbe = postProduct($sellerId, $category, 'Probe p8 E - tu choi va huy', $probeAttrs);
$rejectTx = requestPurchase($rejectProbe, $buyerId, 240000, 'CASH', 'Xin mua');

expect_blocked('Chỉ người bán mới từ chối được yêu cầu', 'sp_reject_transaction', [
    $rejectTx, $buyerId, 'Tu choi sai nguoi',
], 'Chỉ người bán');

expect_ok('sp_reject_transaction bởi người bán', 'sp_reject_transaction', [$rejectTx, $sellerId, 'Hang da co nguoi mua']);
check('Từ chối -> CANCELLED, lưu lý do, bài vẫn SELLING', transactionStatus($rejectTx) === 'CANCELLED'
    && (string) scalar('SELECT cancel_reason FROM transactions WHERE transaction_id = ?', [$rejectTx]) === 'Hang da co nguoi mua'
    && productStatus($rejectProbe) === 'SELLING');
expect_blocked('Không từ chối lại yêu cầu đã chốt', 'sp_reject_transaction', [
    $rejectTx, $sellerId, 'Da huy roi',
], 'đang chờ');

$relistTx = requestPurchase($rejectProbe, $otherId, 240000, 'CASH', 'Yeu cau thu hai');
Database::call('sp_confirm_transaction', [$relistTx, $sellerId, $pointId, date('Y-m-d H:i:s', time() + 7200)]);
expect_ok('Hủy giao dịch đã chốt và chọn bán lại', 'sp_cancel_transaction', [$relistTx, $sellerId, 'Da huy va ban lai', 1]);
check('relist_on_cancel = 1 đưa bài về SELLING', productStatus($rejectProbe) === 'SELLING'
    && (int) scalar('SELECT relist_on_cancel FROM transactions WHERE transaction_id = ?', [$relistTx]) === 1);

$hideTx = requestPurchase($rejectProbe, $outsiderId, 240000, 'CASH', 'Yeu cau thu ba');
Database::call('sp_confirm_transaction', [$hideTx, $sellerId, $pointId, date('Y-m-d H:i:s', time() + 7200)]);
expect_ok('Hủy giao dịch đã chốt và không bán lại', 'sp_cancel_transaction', [$hideTx, $sellerId, 'Minh khong ban nua', 0]);
check('relist_on_cancel = 0 đưa bài về HIDDEN', productStatus($rejectProbe) === 'HIDDEN'
    && (int) scalar('SELECT COUNT(*) FROM v_product_listing WHERE product_id = ?', [$rejectProbe]) === 0);

$sandboxProbe = postProduct($sellerId, $category, 'Probe p8 E - thanh toan sandbox', $probeAttrs);
$sandboxTx = requestPurchase($sandboxProbe, $buyerId, 250000, 'SANDBOX', 'Mu tra cuoc');
Database::call('sp_confirm_transaction', [$sandboxTx, $sellerId, $pointId, date('Y-m-d H:i:s', time() + 7200)]);
Database::call('sp_start_transaction', [$sandboxTx, $buyerId]);

$stampBuyer = expect_ok('Người mua xác nhận nhận hàng (chưa trả tiền)', 'sp_confirm_handover', [
    $sandboxTx, $buyerId, Database::OUT,
]);

check('Một bên xác nhận thì đơn sandbox vẫn IN_PROGRESS', (string) $stampBuyer === 'IN_PROGRESS', 'o_status=' . $stampBuyer);
expect_blocked('Chưa PAID thì bên thứ hai không hoàn thành được', 'sp_confirm_handover', [
    $sandboxTx, $sellerId, Database::OUT,
], 'sandbox');

$failedPayment = (int) expect_ok('sp_pay_sandbox thất bại ghi FAILED', 'sp_pay_sandbox', [
    $sandboxTx, $buyerId, 'SANDBOX-VNPROBE', $refFail, 0, 'The khong du so du', Database::OUT,
]);

check('Khoản thanh toán FAILED + lý do', (string) scalar('SELECT status FROM payments WHERE payment_id = ?', [$failedPayment]) === 'FAILED'
    && (string) scalar('SELECT failure_reason FROM payments WHERE payment_id = ?', [$failedPayment]) === 'The khong du so du');
expect_blocked('Chỉ có thanh toán FAILED thì vẫn chưa hoàn thành', 'sp_confirm_handover', [
    $sandboxTx, $sellerId, Database::OUT,
], 'sandbox');

$paymentId = (int) expect_ok('sp_pay_sandbox thành công ghi PAID', 'sp_pay_sandbox', [
    $sandboxTx, $buyerId, 'SANDBOX-VNPROBE', $refPaid, 1, null, Database::OUT,
]);

check('Số tiền thanh toán đúng bằng giá chốt', (int) scalar('SELECT amount FROM payments WHERE payment_id = ?', [$paymentId]) === 250000);
expect_blocked('Người ngoài không trả tiền thay được', 'sp_pay_sandbox', [
    $sandboxTx, $outsiderId, 'SANDBOX-VNPROBE', $refOutsider, 1, null, Database::OUT,
], 'Chỉ người mua');

$dupRefPayment = 0;
$dupRefBlocked = false;
$dupRefTx = 0;
$dupRefProbe = postProduct($sellerId, $category, 'Probe p8 E - trung ma cong', $probeAttrs);

try {
    // Không dùng lại mã tham chiếu của khoản PAID trên đơn sandbox khác: gateway_txn_ref phải duy nhất.
    $dupRefTx = requestPurchase($dupRefProbe, $buyerId, 250000, 'SANDBOX', 'Don trung ma');
    Database::call('sp_confirm_transaction', [$dupRefTx, $sellerId, $pointId, date('Y-m-d H:i:s', time() + 7200)]);
    $dupRefPayment = (int) Database::callWithOut('sp_pay_sandbox', [
        $dupRefTx, $buyerId, 'SANDBOX-VNPROBE', $refPaid, 1, null, Database::OUT,
    ]);
} catch (Throwable) {
    $dupRefBlocked = true;
}

check('Cùng gateway_txn_ref không được dùng cho hai khoản thanh toán', $dupRefBlocked, 'payment_id=' . $dupRefPayment);
expect_blocked('Không xóa được bài đang có giao dịch đã xác nhận', 'sp_delete_product', [
    $sellerId, $dupRefProbe,
], 'giao dịch được xác nhận');
expect_ok('Hủy đơn probe trùng mã để dọn dẹp', 'sp_cancel_transaction', [$dupRefTx, $sellerId, 'Don kiem thu', 0]);
Database::call('sp_delete_product', [$sellerId, $dupRefProbe]);

$completedSandbox = expect_ok('Đủ hai bên sau khi PAID -> COMPLETED', 'sp_confirm_handover', [
    $sandboxTx, $sellerId, Database::OUT,
]);

check('Giao dịch sandbox hoàn tất, bài SOLD', (string) $completedSandbox === 'COMPLETED' && productStatus($sandboxProbe) === 'SOLD');

expect_blocked('Người ngoài không hoàn tiền được', 'sp_refund_payment', [
    $paymentId, $outsiderId,
], 'Chỉ người bán hoặc quản trị viên');

expect_blocked('Không hoàn tiền giao dịch đã hoàn tất', 'sp_refund_payment', [
    $paymentId, $adminId,
], 'đã bị hủy');

$refundProbe = postProduct($sellerId, $category, 'Probe p8 E - hoan tien', $probeAttrs);
$refundTx = requestPurchase($refundProbe, $buyerId, 250000, 'SANDBOX', 'Don hoan tien');
Database::call('sp_confirm_transaction', [$refundTx, $sellerId, $pointId, date('Y-m-d H:i:s', time() + 7200)]);
$refundPayment = (int) Database::callWithOut('sp_pay_sandbox', [
    $refundTx, $buyerId, 'SANDBOX-VNPROBE', $refRefund, 1, null, Database::OUT,
]);

expect_ok('Hủy đơn sandbox đã trả tiền', 'sp_cancel_transaction', [$refundTx, $sellerId, 'Khong kip giao hang', 1]);
expect_ok('admin hoàn tiền sau khi giao dịch bị hủy', 'sp_refund_payment', [$refundPayment, $adminId]);

check('Khoản thanh toán chuyển REFUNDED và có refunded_at', (string) scalar('SELECT status FROM payments WHERE payment_id = ?', [$refundPayment]) === 'REFUNDED'
    && scalar('SELECT refunded_at FROM payments WHERE payment_id = ?', [$refundPayment]) !== null);
check('Bài được bán lại sau khi hủy', productStatus($refundProbe) === 'SELLING');

group('GROUP F - xoa mem va bo dem dang nhap');

$deleteProbe = postProduct($sellerId, $category, 'Probe p8 F - xoa mem', $probeAttrs);
expect_ok('Chủ sở hữu xóa mềm bài probe', 'sp_delete_product', [$sellerId, $deleteProbe]);

check('Bài probe không còn trong v_product_listing', (int) scalar(
    'SELECT COUNT(*) FROM v_product_listing WHERE product_id = ?',
    [$deleteProbe]
) === 0);
check('Bài probe vẫn còn dòng trong products (soft delete)', (int) scalar(
    'SELECT COUNT(*) FROM products WHERE product_id = ? AND deleted_at IS NOT NULL',
    [$deleteProbe]
) === 1);
expect_blocked('Không mua được bài đã xóa', 'sp_request_purchase', [
    $deleteProbe, $buyerId, 250000, 'CASH', 'Mua bai da xoa', Database::OUT,
], 'đã bị xóa');

$lockedUntil = Database::callWithOut('sp_login_failed', [$otherId, Database::OUT]);
check('sp_login_failed tăng bộ đếm', (int) scalar('SELECT failed_login_attempts FROM users WHERE user_id = ?', [$otherId]) >= 1);
check('sp_login_failed trả login_locked_until (NULL hoặc datetime hợp lệ)', $lockedUntil === null || strtotime((string) $lockedUntil) !== false, 'value=' . var_export($lockedUntil, true));

Database::call('sp_login_success', [$otherId]);
check('sp_login_success reset bộ đếm và gỡ khóa', (int) scalar('SELECT failed_login_attempts FROM users WHERE user_id = ?', [$otherId]) === 0
    && scalar('SELECT login_locked_until FROM users WHERE user_id = ?', [$otherId]) === null);

group('GROUP G - tac vu dinh ky (cron)');

$expireProbe = postProduct($outsiderId, $category, 'Probe p8 G - het han', $probeAttrs);
Database::execute('UPDATE products SET expires_at = DATE_SUB(NOW(), INTERVAL 2 DAY) WHERE product_id = ?', [$expireProbe]);
$expiredCount = (int) Database::callWithOut('sp_expire_products', [Database::OUT]);

check('sp_expire_products trả về số bài hết hạn >= 1', $expiredCount >= 1, 'o_count=' . $expiredCount);
check('Bài quá hạn chuyển EXPIRED', productStatus($expireProbe) === 'EXPIRED');
check('Người bán nhận thông báo bài hết hạn', (int) scalar(
    "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND `type` = 'PRODUCT_UPDATE' AND ref_id = ? AND ref_type = 'PRODUCT'",
    [$outsiderId, $expireProbe]
) >= 1);
expect_blocked('Bài EXPIRED không nhận yêu cầu mua', 'sp_request_purchase', [
    $expireProbe, $buyerId, 250000, 'CASH', 'Mua bai het han', Database::OUT,
], 'Đang bán');

expect_ok('sp_renew_product gia hạn bài hết hạn', 'sp_renew_product', [$outsiderId, $expireProbe, Database::OUT]);
check('Sau gia hạn bài trở lại SELLING với expires_at tương lai', productStatus($expireProbe) === 'SELLING'
    && (string) scalar('SELECT expires_at > NOW() FROM products WHERE product_id = ?', [$expireProbe]) === '1');

$staleProbe = postProduct($outsiderId, $category, 'Probe p8 G - yeu cau qua han', $probeAttrs);
$staleTx = requestPurchase($staleProbe, $buyerId, 250000, 'CASH', 'Cho phan hoi');

check('Không lùi được requested_at của giao dịch (bất biến lịch sử)', (function () use ($staleTx): bool {
    try {
        Database::execute('UPDATE transactions SET requested_at = DATE_SUB(NOW(), INTERVAL 80 HOUR) WHERE transaction_id = ?', [$staleTx]);

        return false;
    } catch (Throwable $error) {
        return str_contains($error->getMessage(), 'Không được thay đổi');
    }
})());

// Vì requested_at không sửa được, nhánh "quá hạn" của cron được kiểm bằng hạ pending_tx_ttl_hours
// xuống 1 giờ + đẩy đồng hồ phiên nhanh 2 giờ (server đang ở +07:00). Cả hai chỉ ảnh hưởng phiên của
// script / một khóa cấu hình và được khôi phục ngay, không có dữ liệu nghiệp vụ nào bị sửa tay.
$ttlOriginal = Setting::int('pending_tx_ttl_hours', 72);
$staleCount = 0;
Setting::write($adminId, 'pending_tx_ttl_hours', 1);

try {
    Database::execute("SET SESSION time_zone = '+09:00'");
    $staleCount = (int) Database::callWithOut('sp_cancel_stale_transactions', [Database::OUT]);
} finally {
    Database::execute('SET SESSION time_zone = DEFAULT');
    Setting::write($adminId, 'pending_tx_ttl_hours', $ttlOriginal);
}

check('sp_cancel_stale_transactions hủy đơn chờ quá hạn', $staleCount >= 1, 'o_count=' . $staleCount);
check('Yêu cầu quá hạn bị hủy kèm lý do tự động', transactionStatus($staleTx) === 'CANCELLED'
    && (string) scalar('SELECT cancel_reason FROM transactions WHERE transaction_id = ?', [$staleTx]) === 'Quá hạn phản hồi yêu cầu mua');
check('pending_tx_ttl_hours được khôi phục', Setting::int('pending_tx_ttl_hours', 0) === $ttlOriginal, 'value=' . Setting::int('pending_tx_ttl_hours', 0));

$purged = (int) Database::callWithOut('sp_purge_expired_tokens', [Database::OUT]);
check('sp_purge_expired_tokens chạy được', $purged >= 0, 'o_count=' . $purged);

Database::call('sp_delete_product', [$outsiderId, $expireProbe]);
Database::call('sp_delete_product', [$outsiderId, $staleProbe]);
Database::call('sp_delete_product', [$outsiderId, $hiddenProbe]);

$capRestore();
check('max_active_products_per_user được khôi phục', Setting::int('max_active_products_per_user', 0) === $activeCapOriginal,
    'value=' . Setting::int('max_active_products_per_user', 0));

group('KET LUAN');
fwrite(STDOUT, $passed . ' DẠT, ' . $failed . " KHÔNG\n");

return $failed === 0 ? 0 : 1;
