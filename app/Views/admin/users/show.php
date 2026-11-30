<?php

use App\Core\View;
use App\Models\Product;
use App\Models\Report;
use App\Models\Transaction;
use App\Models\User;

/**
 * Hồ sơ tài khoản trong /admin: thông tin, bài đăng, giao dịch, báo cáo và form khóa/mở khóa.
 *
 * Hai form POST gọi sp_admin_lock_user / sp_admin_unlock_user. Lý do khóa bắt buộc nên form không có
 * nút "chỉ xác nhận": người dùng bấm Enter trong ô trắng cũng bị Validator chặn lại và giữ lại trang.
 * Khi tài khoản đang khóa, form còn cho ghi report_id để liên kết lệnh khóa với vụ việc trong admin_logs.
 *
 * @var array<string, mixed> $user
 * @var array<int, array<string, mixed>> $products
 * @var array<int, array<string, mixed>> $transactions
 * @var array<int, array<string, mixed>> $reports
 * @var array<string, mixed>|null $publicProfile
 */
$userId = (int) $user['user_id'];
$isLocked = (string) $user['status'] === 'LOCKED';
$n = static fn (mixed $value): string => number_format((int) $value, 0, ',', '.');
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title"><?php echo e((string) $user['full_name']); ?></h1>
        <p class="page-head-sub">
            Tài khoản #<?php echo $userId; ?> · <?php echo e((string) $user['email']); ?>
            · <a href="<?php echo e(url('/users/' . $userId)); ?>" target="_blank" rel="noopener noreferrer">xem hồ sơ công khai</a>
        </p>
    </div>
    <div class="admin-actions">
        <a class="btn btn-secondary" href="<?php echo e(url('/admin/users')); ?>">Danh sách tài khoản</a>
        <a class="btn btn-ghost" href="<?php echo e(url('/admin/users?q=' . urlencode((string) $user['email']))); ?>">Người trùng email</a>
    </div>
</div>

<div class="grid-2 mb-5">
    <div class="admin-panel">
        <div class="admin-panel-head"><h2 class="admin-panel-title">Thông tin</h2></div>
        <div class="admin-panel-body">
            <dl class="admin-detail">
                <dt>Trạng thái</dt>
                <dd>
                    <span class="badge <?php echo e(User::STATUS_BADGES[$user['status']] ?? 'badge-muted'); ?>">
                        <?php echo e(User::STATUS_LABELS[$user['status']] ?? (string) $user['status']); ?>
                    </span>
                </dd>
                <dt>Vai trò</dt><dd><?php echo e(User::ROLE_LABELS[$user['role']] ?? (string) $user['role']); ?></dd>
                <dt>Mã sinh viên</dt><dd><?php echo e(trim((string) ($user['student_code'] ?? '')) === '' ? '—' : (string) $user['student_code']); ?></dd>
                <dt>Khoa</dt><dd><?php echo e(trim((string) ($user['faculty'] ?? '')) === '' ? '—' : (string) $user['faculty']); ?></dd>
                <dt>Trường</dt><dd><?php echo e(trim((string) ($user['university_name'] ?? '')) === '' ? 'Chưa gán trường' : (string) $user['university_name']); ?></dd>
                <dt>Điện thoại</dt><dd><?php echo e(trim((string) ($user['phone'] ?? '')) === '' ? '—' : (string) $user['phone']); ?></dd>
                <dt>Đánh giá</dt>
                <dd>
                    <?php echo e(number_format((float) $user['rating_avg'], 1, ',', '.')); ?>/5
                    (<?php echo e($n($user['rating_count'])); ?> lượt)
                </dd>
                <dt>Đã xác minh email</dt>
                <dd><?php echo $user['email_verified_at'] === null ? 'Chưa' : e(format_datetime((string) $user['email_verified_at'])); ?></dd>
                <dt>Đăng nhập cuối</dt>
                <dd><?php echo $user['last_login_at'] === null ? 'Chưa đăng nhập' : e(format_datetime((string) $user['last_login_at'])); ?></dd>
                <dt>Tạo lúc</dt><dd><?php echo e(format_datetime((string) $user['created_at'])); ?></dd>
                <?php if ($publicProfile !== null): ?>
                    <dt>Bài đang bán / đã bán</dt>
                    <dd><?php echo e($n($publicProfile['selling_count']) . ' / ' . $n($publicProfile['sold_count'])); ?></dd>
                    <dt>Đã mua</dt><dd><?php echo e($n($publicProfile['bought_count'])); ?></dd>
                    <dt>Người theo dõi</dt><dd><?php echo e($n($publicProfile['follower_count'])); ?></dd>
                <?php endif; ?>
            </dl>
        </div>
    </div>

    <div class="admin-panel">
        <div class="admin-panel-head">
            <h2 class="admin-panel-title"><?php echo $isLocked ? 'Mở khóa tài khoản' : 'Khóa tài khoản'; ?></h2>
        </div>
        <div class="admin-panel-body">
            <?php if ($isLocked): ?>
                <dl class="admin-detail mb-4">
                    <dt>Khóa lúc</dt><dd><?php echo $user['locked_at'] === null ? '—' : e(format_datetime((string) $user['locked_at'])); ?></dd>
                    <dt>Lý do</dt><dd><?php echo e(trim((string) ($user['locked_reason'] ?? '')) === '' ? '—' : (string) $user['locked_reason']); ?></dd>
                </dl>
                <p class="text-small">Thủ tục sp_admin_unlock_user sẽ mở khóa và tự đăng lại những bài bị ẩn vì "Tài khoản người bán bị khóa".</p>
                <form class="admin-inline-form" method="post" action="<?php echo e(url('/admin/users/' . $userId . '/unlock')); ?>"
                      data-confirm="Mở khóa tài khoản <?php echo e((string) $user['email']); ?>?">
                    <?php echo csrf_field(); ?>
                    <button class="btn btn-primary" type="submit">Mở khóa</button>
                </form>
            <?php else: ?>
                <p class="text-small">Khóa tài khoản khiến người này không đăng nhập, không nhắn tin và không tạo giao dịch mới. Người dùng nhận thông báo và hành động được ghi vào nhật ký quản trị.</p>
                <form method="post" action="<?php echo e(url('/admin/users/' . $userId . '/lock')); ?>"
                      data-confirm="Khóa tài khoản <?php echo e((string) $user['email']); ?>?">
                    <?php echo csrf_field(); ?>
                    <div class="field">
                        <label for="lock-reason">Lý do khóa (bắt buộc, hiển thị cho người dùng)</label>
                        <textarea class="textarea" id="lock-reason" name="reason" rows="3" maxlength="250" required
                                  placeholder="vd: Nhiều báo cáo lừa đảo đã xác minh."></textarea>
                    </div>
                    <?php if ($reports !== []): ?>
                        <div class="field">
                            <label for="lock-report">Gắn với báo cáo (tùy chọn)</label>
                            <select class="select" id="lock-report" name="report_id">
                                <option value="">Không gắn báo cáo</option>
                                <?php foreach ($reports as $report): ?>
                                    <option value="<?php echo (int) $report['report_id']; ?>">
                                        #<?php echo (int) $report['report_id']; ?> ·
                                        <?php echo e(Report::REASON_LABELS[$report['reason']] ?? (string) $report['reason']); ?> ·
                                        <?php echo e(Report::STATUS_LABELS[$report['status']] ?? (string) $report['status']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <button class="btn btn-danger" type="submit">Khóa tài khoản</button>
                </form>
            <?php endif; ?>
            <p class="text-small mt-4">Là quản trị viên nên bạn không thể khóa chính mình, và không thể khóa tài khoản ADMIN khác — DB sẽ trả về thông báo tiếng Việt nếu thử.</p>
        </div>
    </div>
</div>

<div class="admin-panel mb-5">
    <div class="admin-panel-head">
        <h2 class="admin-panel-title">Bài đăng gần đây</h2>
        <a class="btn btn-sm btn-ghost" href="<?php echo e(url('/admin/products?seller=' . $userId)); ?>">Xem tất cả trong /admin/products</a>
    </div>
    <?php if ($products === []): ?>
        <div class="admin-panel-body"><p class="mb-0 text-small">Tài khoản này chưa đăng bài nào.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table admin-table">
                <thead>
                    <tr><th>#</th><th>Tiêu đề</th><th>Giá</th><th>Trạng thái</th><th>Ẩn bởi admin</th><th>Ngày đăng</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $product): ?>
                        <?php $productId = (int) $product['product_id']; ?>
                        <tr>
                            <td data-label="ID">#<?php echo $productId; ?></td>
                            <td data-label="Tiêu đề"><a href="<?php echo e(url('/admin/products/' . $productId)); ?>"><?php echo e((string) $product['title']); ?></a></td>
                            <td data-label="Giá"><?php echo e(money((string) $product['price'])); ?></td>
                            <td data-label="Trạng thái"><?php echo e(Product::STATUS_LABELS[$product['status']] ?? (string) $product['status']); ?></td>
                            <td data-label="Ẩn bởi admin">
                                <?php if ((int) $product['hidden_by_admin'] === 1): ?>
                                    <span class="badge badge-danger">Có</span>
                                    <span class="cell-sub"><?php echo e((string) $product['admin_hidden_reason']); ?></span>
                                <?php else: ?>
                    Không
                                <?php endif; ?>
                            </td>
                            <td data-label="Ngày đăng"><?php echo e(format_datetime((string) $product['created_at'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="admin-panel mb-5">
    <div class="admin-panel-head">
        <h2 class="admin-panel-title">Giao dịch gần đây</h2>
        <span class="text-small">Mua hoặc bán, tối đa 20 dòng. Trang admin không sửa được giao dịch.</span>
    </div>
    <?php if ($transactions === []): ?>
        <div class="admin-panel-body"><p class="mb-0 text-small">Chưa có giao dịch nào.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table admin-table">
                <thead>
                    <tr><th>Mã</th><th>Người kia</th><th>Vai</th><th>Trạng thái</th><th>Giá chốt</th><th>Thanh toán</th><th>Khởi tạo</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $row): ?>
                        <?php
                        $transactionId = (int) $row['transaction_id'];
                        $isBuyer = (int) $row['buyer_id'] === $userId;
                        ?>
                        <tr>
                            <td data-label="Mã"><a href="<?php echo e(url('/admin/transactions/' . $transactionId)); ?>"><?php echo e((string) $row['transaction_code']); ?></a></td>
                            <td data-label="<?php echo $isBuyer ? 'Người bán' : 'Người mua'; ?>">
                                <?php echo e((string) ($isBuyer ? $row['seller_name'] : $row['buyer_name'])); ?>
                            </td>
                            <td data-label="Vai"><?php echo $isBuyer ? 'Người mua' : 'Người bán'; ?></td>
                            <td data-label="Trạng thái">
                                <span class="badge <?php echo e(Transaction::STATUS_BADGES[$row['status']] ?? 'badge-muted'); ?>">
                                    <?php echo e(Transaction::STATUS_LABELS[$row['status']] ?? (string) $row['status']); ?>
                                </span>
                            </td>
                            <td data-label="Giá chốt"><?php echo e(money((string) $row['agreed_price'])); ?></td>
                            <td data-label="Thanh toán"><?php echo e((string) ($row['payment_status'] ?? '—')); ?></td>
                            <td data-label="Khởi tạo"><?php echo e(format_datetime((string) $row['requested_at'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="admin-panel">
    <div class="admin-panel-head">
        <h2 class="admin-panel-title">Báo cáo nhắm vào tài khoản</h2>
        <a class="btn btn-sm btn-ghost" href="<?php echo e(url('/admin/reports')); ?>">Hàng đợi báo cáo</a>
    </div>
    <?php if ($reports === []): ?>
        <div class="admin-panel-body"><p class="mb-0 text-small">Không có báo cáo nào nhắm vào tài khoản này.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table admin-table">
                <thead>
                    <tr><th>#</th><th>Người gửi</th><th>Lý do</th><th>Trạng thái</th><th>Hành động</th><th>Gửi lúc</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($reports as $report): ?>
                        <?php $reportId = (int) $report['report_id']; ?>
                        <tr>
                            <td data-label="Mã">#<?php echo $reportId; ?></td>
                            <td data-label="Người gửi"><a href="<?php echo e(url('/admin/users/' . (int) $report['reporter_id'])); ?>"><?php echo e((string) $report['reporter_name']); ?></a></td>
                            <td data-label="Lý do"><?php echo e(Report::REASON_LABELS[$report['reason']] ?? (string) $report['reason']); ?></td>
                            <td data-label="Trạng thái"><?php echo e(Report::STATUS_LABELS[$report['status']] ?? (string) $report['status']); ?></td>
                            <td data-label="Hành động"><?php echo e(Report::ACTION_LABELS[$report['action_taken']] ?? '—'); ?></td>
                            <td data-label="Gửi lúc"><?php echo e(format_datetime((string) $report['created_at'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
