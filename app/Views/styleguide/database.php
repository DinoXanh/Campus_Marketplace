<?php

use App\Core\View;

/**
 * Kết quả kiểm tra hạ tầng database (chỉ local).
 *
 * @var array<int, array{name: string, ok: bool, detail: string}> $checks
 * @var string $logFile
 */
$failed = count(array_filter($checks, static fn (array $c): bool => !$c['ok']));
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Kiểm tra hạ tầng database</h1>
        <p class="page-head-sub">PDO + view + stored procedure + dịch lỗi nghiệp vụ SQLSTATE 45000.</p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('_styleguide')); ?>">Về Style guide</a>
</div>

<div class="status-strip mb-5">
    <span class="status-dot <?php echo $failed === 0 ? 'is-ok' : ''; ?>" aria-hidden="true"></span>
    <span><?php echo count($checks); ?> kiểm tra, <strong><?php echo $failed; ?></strong> lỗi.</span>
    <span class="text-small text-muted">Log ngày hôm nay: <code><?php echo e($logFile); ?></code></span>
</div>

<div class="table-wrap">
    <table class="table">
        <thead>
        <tr>
            <th style="width:220px">Hạng mục</th>
            <th>Kết quả</th>
            <th>Chi tiết</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($checks as $check): ?>
            <tr>
                <td data-label="Hạng mục"><?php echo e($check['name']); ?></td>
                <td data-label="Kết quả">
                    <span class="badge <?php echo $check['ok'] ? 'badge-success' : 'badge-danger'; ?>">
                        <?php echo $check['ok'] ? 'ĐẠT' : 'LỖI'; ?>
                    </span>
                </td>
                <td data-label="Chi tiết" class="text-small"><?php echo e($check['detail']); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($failed > 0): ?>
    <div class="error-state mt-5">
        <strong>Cần kiểm tra:</strong> MySQL/MariaDB trong XAMPP đã chạy chưa, database <code>campus_marketplace</code>
        đã import <code>CampusMarketplace_MySQL/sql/campus_marketplace.sql</code> chưa, và <code>.env</code>
        có DB_USER/DB_PASS đúng không.
    </div>
<?php endif; ?>

<section class="card mt-5">
    <div class="card-header"><h2 class="card-title">Gợi ý test thêm trong DevTools</h2></div>
    <div class="card-body">
        <p class="mb-4">Dán vào Console để kiểm tra nhanh bằng đúng class Router/Database của dự án:</p>
        <pre><code>// 1) Trang Style guide phải có 0 phần tử bo góc
fetch('<?php echo e(url('_styleguide')); ?>').then(r =&gt; r.text()).then(html =&gt; {
  const doc = new DOMParser().parseFromString(html, 'text/html');
  doc.querySelectorAll('*').forEach(el =&gt; {
    const s = el.getAttribute('style') || '';
    if (s.includes('border-radius')) console.log('Vi phạm inline style:', el.outerHTML.slice(0, 80));
  });
});

// 2)POST thiếu CSRF token phải trả 419
fetch('<?php echo e(url('_styleguide/flash')); ?>', {method: 'POST', headers: {'X-CSRF-Token': 'sai'}})
  .then(r =&gt; console.log('Trạng thái:', r.status));</code></pre>
        <p class="text-small text-muted mb-0">
            Ảnh sản phẩm, danh mục và dữ liệu demo sẽ hiển thị sau khi import <code>campus_marketplace_demo_data.sql</code>.
        </p>
    </div>
</section>
