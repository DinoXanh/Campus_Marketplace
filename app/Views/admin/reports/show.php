<?php

use App\Core\View;
use App\Models\AdminLog;
use App\Models\Report;
use App\Models\User;

/**
 * Hồ sơ một vụ báo cáo trong /admin: nội dung, bằng chứng, các vụ cùng đối tượng và form xử lý.
 *
 * Hai hành động đều đi qua thủ tục - sp_admin_start_review_report (PENDING -> REVIEWING) và
 * sp_admin_resolve_report (RESOLVED/REJECTED). Không có form sửa mô tả hay ảnh bằng chứng: người báo
 * cáo là chủ dữ liệu đó, admin chỉ kết luận. Lựa chọn "hành động" ẩn theo loại đối tượng vì
 * PRODUCT_HIDDEN đòi product_id còn USER_LOCKED đòi reported_user_id - thiếu thì DB báo lỗi tiếng Việt.
 *
 * @var array<string, mixed> $report
 * @var array<int, string> $evidence
 * @var array<int, array<string, mixed>> $siblings
 * @var array<int, array<string, mixed>> $logs
 * @var array<string, mixed>|null $product
 * @var array<string, mixed>|null $reportedUser
 * @var array<string, mixed>|null $reporter
 */
$reportId = (int) $report['report_id'];
$status = (string) $report['status'];
$isOpen = in_array($status, ['PENDING', 'REVIEWING'], true);
$targetType = (string) $report['target_type'];
$productId = (int) ($report['product_id'] ?? 0);
$reportedUserId = (int) ($report['reported_user_id'] ?? 0);
$waitingHours = (int) round((time() - strtotime((string) $report['created_at'])) / 3600);
$n = static fn (mixed $value): string => number_format((int) $value, 0, ',', '.');
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">
            Báo cáo #<?php echo $reportId; ?>
            <span class="badge <?php echo e(Report::STATUS_BADGES[$status] ?? 'badge-muted'); ?>">
                <?php echo e(Report::STATUS_LABELS[$status] ?? $status); ?>
            </span>
        </h1>
        <p class="page-head-sub">
            <?php echo e(Report::TARGET_LABELS[$targetType] ?? $targetType); ?>
            · gửi <?php echo e(format_datetime((string) $report['created_at'])); ?>
            <?php if ($isOpen): ?>
                · đang chờ <?php echo e($waitingHours >= 24 ? number_format($waitingHours / 24, 1, ',', '.') . ' ngày' : $n($waitingHours) . ' giờ'); ?>
            <?php endif; ?>
        </p>
    </div>
    <div class="admin-actions">
        <a class="btn btn-secondary" href="<?php echo e(url('/admin/reports' . ($isOpen ? '' : '?scope=closed'))); ?>">Hàng đợi báo cáo</a>
        <a class="btn btn-ghost" href="<?php echo e(url('/admin/logs?action=REPORT_RESOLVE')); ?>">Nhật ký kết luận</a>
    </div>
</div>

<div class="grid-2 mb-5">
    <div class="admin-panel">
        <div class="admin-panel-head"><h2 class="admin-panel-title">Nội dung vụ việc</h2></div>
        <div class="admin-panel-body">
            <dl class="admin-detail">
                <dt>Lý do</dt>
                <dd><?php echo e(Report::REASON_LABELS[$report['reason']] ?? (string) $report['reason']); ?></dd>
                <dt>Mô tả</dt>
                <dd class="admin-prose"><?php echo e(trim((string) ($report['description'] ?? '')) === '' ? 'Người báo cáo không ghi mô tả.' : (string) $report['description']); ?></dd>
                <dt>Người báo cáo</dt>
                <dd>
                    <?php if ($reporter !== null): ?>
                        <a href="<?php echo e(url('/admin/users/' . (int) $reporter['user_id'])); ?>"><?php echo e((string) $reporter['full_name']); ?></a>
                        <span class="cell-sub">
                            #<?php echo (int) $reporter['user_id']; ?> ·
                            <?php echo e(User::STATUS_LABELS[$reporter['status']] ?? (string) $reporter['status']); ?>
                            · <?php echo e((string) $reporter['email']); ?>
                        </span>
                    <?php else: ?>
                        Tài khoản #<?php echo (int) $report['reporter_id']; ?> (không còn trong bảng users)
                    <?php endif; ?>
                </dd>
                <dt>Đối tượng bị báo cáo</dt>
                <dd>
                    <?php if ($productId > 0): ?>
                        <a href="<?php echo e(url('/admin/products/' . $productId)); ?>"><?php echo e((string) ($report['product_title'] ?? ('Bài #' . $productId))); ?></a>
                        <span class="cell-sub">
                            bài #<?php echo $productId; ?>
                            <?php if ($product !== null): ?>
                                · trạng thái <?php echo e((string) $product['status']); ?>
                                · seller #<?php echo (int) $product['seller_id']; ?>
                            <?php endif; ?>
                        </span>
                    <?php elseif ($reportedUserId > 0): ?>
                        <a href="<?php echo e(url('/admin/users/' . $reportedUserId)); ?>"><?php echo e((string) ($report['reported_user_name'] ?? ('Tài khoản #' . $reportedUserId))); ?></a>
                        <span class="cell-sub">
                            #<?php echo $reportedUserId; ?>
                            <?php if ($reportedUser !== null): ?>
                                · <?php echo e(User::STATUS_LABELS[$reportedUser['status']] ?? (string) $reportedUser['status']); ?>
                            <?php endif; ?>
                        </span>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </dd>
                <?php if ($product !== null && $reportedUserId === 0): ?>
                    <dt>Người bán của bài</dt>
                    <dd>
                        <a href="<?php echo e(url('/admin/users/' . (int) $product['seller_id'])); ?>">
                            <?php echo e((string) ($product['seller_name'] ?? ('#' . (int) $product['seller_id']))); ?>
                        </a>
                        <span class="cell-sub">chỉ khóa được người này nếu báo cáo trỏ thẳng tới tài khoản</span>
                    </dd>
                <?php endif; ?>
                <dt>Gửi lúc</dt><dd><?php echo e(format_datetime((string) $report['created_at'])); ?></dd>
                <?php if ($report['resolved_at'] !== null): ?>
                    <dt>Kết luận lúc</dt><dd><?php echo e(format_datetime((string) $report['resolved_at'])); ?></dd>
                    <dt>Hành động đã áp dụng</dt>
                    <dd><?php echo e(Report::ACTION_LABELS[$report['action_taken'] ?? 'NONE'] ?? '—'); ?></dd>
                    <dt>Ghi chú kết luận</dt>
                    <dd class="admin-prose"><?php echo e(trim((string) ($report['resolution_note'] ?? '')) === '' ? '—' : (string) $report['resolution_note']); ?></dd>
                <?php endif; ?>
            </dl>

            <?php if ($evidence !== []): ?>
                <h3 class="admin-panel-title mt-4">Ảnh bằng chứng (<?php echo e($n(count($evidence))); ?>)</h3>
                <div class="admin-evidence report-evidence">
                    <?php foreach ($evidence as $evidencePath): ?>
                        <a href="<?php echo e(url($evidencePath)); ?>" target="_blank" rel="noopener noreferrer">
                            <img src="<?php echo e(url($evidencePath)); ?>"
                                 alt="Ảnh bằng chứng báo cáo #<?php echo $reportId; ?>" loading="lazy">
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="admin-panel">
        <div class="admin-panel-head">
            <h2 class="admin-panel-title">Xử lý</h2>
            <span class="text-small text-muted">chỉ qua sp_admin_start_review_report / sp_admin_resolve_report</span>
        </div>
        <div class="admin-panel-body">
            <?php if (!$isOpen): ?>
                <p class="text-small">
                    Vụ này đã có kết luận <strong><?php echo e(Report::STATUS_LABELS[$status] ?? $status); ?></strong>
                    và <?php echo e(Report::ACTION_LABELS[$report['action_taken'] ?? 'NONE'] ?? 'không có hành động thêm'); ?>.
                    Thủ tục không cho kết luận lại, nên trang chỉ còn tính tham chiếu.
                </p>
                <p class="text-small text-muted mb-0">
                    Muốn ẩn lại bài hay mở khóa tài khoản, dùng trang
                    <a href="<?php echo e(url('/admin/products' . ($productId > 0 ? '?q=' . urlencode((string) ($report['product_title'] ?? '')) : ''))); ?>">Bài đăng</a>
                    hoặc <a href="<?php echo e(url('/admin/users')); ?>">Tài khoản</a>.
                </p>
            <?php else: ?>
                <?php if ($status === 'PENDING'): ?>
                    <form class="admin-inline-form mb-4" method="post" action="<?php echo e(url('/admin/reports/' . $reportId . '/start')); ?>">
                        <?php echo csrf_field(); ?>
                        <p class="text-small mb-0">Nhận vụ này để tên admin hiện trong danh sách và báo cho người báo cáo rằng vụ đang được xem.</p>
                        <button class="btn btn-secondary" type="submit">Bắt đầu xem xét</button>
                    </form>
                <?php else: ?>
                    <p class="text-small">
                        Đang do
                        <?php if ((int) ($report['handled_by'] ?? 0) > 0): ?>
                            <a href="<?php echo e(url('/admin/users/' . (int) $report['handled_by'])); ?>">tài khoản #<?php echo (int) $report['handled_by']; ?></a>
                        <?php else: ?>
                            một quản trị viên
                        <?php endif; ?>
                        xem xét.
                    </p>
                <?php endif; ?>

                <form method="post" action="<?php echo e(url('/admin/reports/' . $reportId . '/resolve')); ?>" data-resolve-form>
                    <?php echo csrf_field(); ?>
                    <div class="form-grid">
                        <label class="field">
                            <span>Kết luận</span>
                            <select class="select" name="status" required data-resolve-status>
                                <option value="RESOLVED">Đã xử lý - vụ vi phạm thật</option>
                                <option value="REJECTED">Không xử lý - báo cáo không đúng</option>
                            </select>
                        </label>
                        <label class="field">
                            <span>Hành động</span>
                            <select class="select" name="action" data-resolve-action>
                                <option value="NONE">Chỉ kết luận, không hành động thêm</option>
                                <option value="WARNING">Cảnh báo người vi phạm (gửi thông báo)</option>
                                <?php if ($productId > 0): ?>
                                    <option value="PRODUCT_HIDDEN">Ẩn bài đăng vi phạm</option>
                                <?php endif; ?>
                                <?php if ($reportedUserId > 0): ?>
                                    <option value="USER_LOCKED">Khóa tài khoản bị báo cáo</option>
                                <?php endif; ?>
                            </select>
                            <span class="hint">
                                <?php if ($productId > 0 && $reportedUserId > 0): ?>
                                    Ẩn bài và khóa tài khoản đi qua đúng sp_i_hide_product / sp_i_lock_user nên luôn có nhật ký và thông báo.
                                <?php elseif ($productId > 0): ?>
                                    Vụ này trỏ vào bài đăng nên chỉ ẩn được bài; muốn khóa người bán thì báo cáo nhắm vào tài khoản.
                                <?php elseif ($reportedUserId > 0): ?>
                                    Vụ này trỏ vào tài khoản nên không có bài để ẩn.
                                <?php else: ?>
                                    Chỉ để lại ghi chú kết luận.
                                <?php endif; ?>
                            </span>
                        </label>
                        <label class="field field-full">
                            <span>Ghi chú kết luận (tối đa 1000 ký tự)</span>
                            <textarea class="textarea" name="note" rows="4" maxlength="1000"
                                      placeholder="Nêu căn cứ để người báo cáo và người bị báo cáo hiểu quyết định."></textarea>
                            <span class="hint">Bỏ trống với báo cáo "Không xử lý" nếu không muốn giải thích thêm; nội dung này gửi cho người báo cáo qua thông báo.</span>
                        </label>
                    </div>
                    <button class="btn btn-primary" type="submit"
                            data-confirm="Gửi kết luận cho báo cáo #<?php echo $reportId; ?>? Hành động đã chọn (nếu có) sẽ áp dụng ngay và không hoàn tác được.">
                        Kết luận báo cáo
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="grid-2">
    <div class="admin-panel">
        <div class="admin-panel-head">
            <h2 class="admin-panel-title">Báo cáo cùng đối tượng</h2>
            <span class="text-small text-muted"><?php echo e($n(count($siblings))); ?> vụ</span>
        </div>
        <div class="admin-panel-body">
            <?php if ($siblings === []): ?>
                <p class="text-small text-muted mb-0">Đây là vụ duy nhất nhắm vào đối tượng này.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table admin-table">
                        <thead>
                            <tr>
                                <th scope="col">Mã</th>
                                <th scope="col">Người báo cáo</th>
                                <th scope="col">Lý do</th>
                                <th scope="col">Trạng thái</th>
                                <th scope="col">Gửi lúc</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($siblings as $sibling): ?>
                                <?php $siblingId = (int) $sibling['report_id']; ?>
                                <tr>
                                    <td data-label="Mã">
                                        <?php if ($siblingId === $reportId): ?>
                                            <span class="text-strong">#<?php echo $siblingId; ?> (đang xem)</span>
                                        <?php else: ?>
                                            <a href="<?php echo e(url('/admin/reports/' . $siblingId)); ?>">#<?php echo $siblingId; ?></a>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Người báo cáo">
                                        <a href="<?php echo e(url('/admin/users/' . (int) $sibling['reporter_id'])); ?>">#<?php echo (int) $sibling['reporter_id']; ?></a>
                                    </td>
                                    <td data-label="Lý do"><?php echo e(Report::REASON_LABELS[$sibling['reason']] ?? (string) $sibling['reason']); ?></td>
                                    <td data-label="Trạng thái">
                                        <span class="badge <?php echo e(Report::STATUS_BADGES[$sibling['status']] ?? 'badge-muted'); ?>">
                                            <?php echo e(Report::STATUS_LABELS[$sibling['status']] ?? (string) $sibling['status']); ?>
                                        </span>
                                    </td>
                                    <td data-label="Gửi lúc"><?php echo e(format_datetime((string) $sibling['created_at'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (count($siblings) > 1): ?>
                    <p class="text-small text-muted mt-4 mb-0">
                        Nhiều người cùng báo một đối tượng: kết luận một vụ sẽ áp hành động cho bài/tài khoản,
                        các vụ còn vẫn phải kết luận riêng để người báo cáo nhận được thông báo.
                    </p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="admin-panel">
        <div class="admin-panel-head">
            <h2 class="admin-panel-title">Nhật ký quản trị của vụ này</h2>
            <a class="text-small" href="<?php echo e(url('/admin/logs')); ?>">xem toàn bộ nhật ký</a>
        </div>
        <div class="admin-panel-body">
            <?php if ($logs === []): ?>
                <p class="text-small text-muted mb-0">
                    Chưa có dòng nào trong admin_logs trỏ tới báo cáo #<?php echo $reportId; ?>.
                </p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table admin-table">
                        <thead>
                            <tr>
                                <th scope="col">Thời điểm</th>
                                <th scope="col">Hành động</th>
                                <th scope="col">Admin</th>
                                <th scope="col">Chi tiết</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $log): ?>
                                <tr>
                                    <td data-label="Thời điểm"><?php echo e(format_datetime((string) $log['created_at'])); ?></td>
                                    <td data-label="Hành động"><?php echo e(AdminLog::ACTION_LABELS[$log['action']] ?? (string) $log['action']); ?></td>
                                    <td data-label="Admin">
                                        <a href="<?php echo e(url('/admin/users/' . (int) $log['admin_id'])); ?>">
                                            <?php echo e((string) ($log['admin_name'] ?? ('#' . (int) $log['admin_id']))); ?>
                                        </a>
                                    </td>
                                    <td data-label="Chi tiết">
                                        <?php echo e(AdminLog::detailText($log) === '' ? '—' : AdminLog::detailText($log)); ?>
                                        <span class="cell-sub"><?php echo e((string) ($log['ip_address'] ?? '—')); ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
