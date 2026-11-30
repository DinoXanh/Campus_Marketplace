<?php

use App\Core\View;

/**
 * Style guide: liệt kê toàn bộ thành phần của design system để kiểm tra "vuông + xanh nhạt".
 * Chỉ hiển thị khi APP_ENV=local (kiểm tra trong StyleguideController).
 */
$radiusAudit = <<<'AUDIT'
function cmAuditRadius() {
    const bad = [];
    document.querySelectorAll('*').forEach((el) => {
        const cs = getComputedStyle(el);
        for (const prop of ['borderTopLeftRadius','borderTopRightRadius','borderBottomLeftRadius','borderBottomRightRadius']) {
            const value = parseFloat(cs[prop]);
            if (value > 0) { bad.push(el.tagName + '.' + (el.className || '-') + ' ' + prop + '=' + cs[prop]); break; }
        }
    });
    console.log('Số phần tử có border-radius khác 0:', bad.length);
    if (bad.length) console.table(bad);
    return bad.length;
}
AUDIT;
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Style guide</h1>
        <p class="page-head-sub">Design system vuông, phẳng, viền 1px, chủ đạo xanh dương nhạt. Trang này chỉ bật khi <code>APP_ENV=local</code>.</p>
    </div>
    <div class="btn-group">
        <a class="btn btn-secondary" href="<?php echo e(url('_styleguide/db')); ?>">Kiểm tra DB</a>
        <a class="btn btn-ghost" href="<?php echo e(url('/')); ?>">Về trang chủ</a>
    </div>
</div>

<ol class="breadcrumb">
    <li><a href="<?php echo e(url('/')); ?>">Trang chủ</a></li>
    <li class="breadcrumb-sep">›</li>
    <li>Style guide</li>
</ol>

<section class="card mb-5" id="audit">
    <div class="card-header">
        <h2 class="card-title">0. Tự kiểm tra border-radius</h2>
    </div>
    <div class="card-body">
        <p class="text-muted">
            Nút dưới đây quét toàn bộ DOM và đếm phần tử có góc bo (computed style của 4 góc &gt; 0).
            Kết quả cũng được in ra Console trình duyệt.
        </p>
        <button type="button" class="btn btn-primary" id="run-audit">Chạy kiểm tra border-radius</button>
        <span class="chip mt-0" id="audit-result" style="margin-left:12px">Chưa chạy</span>
        <script nonce="<?php echo e(csp_nonce()); ?>"><?php echo $radiusAudit; ?>
        document.getElementById('run-audit').addEventListener('click', function () {
            const count = cmAuditRadius();
            const box = document.getElementById('audit-result');
            box.textContent = count === 0
                ? 'Kết luận: 0 phần tử vi phạm (tất cả góc vuông)'
                : 'Kết luận: ' + count + ' phần tử có border-radius khác 0';
            box.classList.add(count === 0 ? 'is-active' : 'text-danger');
        });
        </script>
    </div>
</section>

<section class="card mb-5">
    <div class="card-header"><h2 class="card-title">1. Màu và token</h2></div>
    <div class="card-body">
        <div class="swatches">
            <?php foreach ([
                'blue-50' => '#F0F8FF', 'blue-100' => '#E3F2FD', 'blue-200' => '#BBDEFB', 'blue-300' => '#90CAF9',
                'blue-400' => '#64B5F6', 'blue-500' => '#42A5F5', 'blue-600' => '#1E88E5', 'blue-700' => '#1565C0',
                'ink' => '#1B2A3A', 'muted' => '#5B6B7B', 'line' => '#CFE3F5', 'bg' => '#F7FBFF',
                'success' => '#2E9E6B', 'warning' => '#E8A317', 'danger' => '#D64545',
            ] as $token => $hex): ?>
                <div class="swatch">
                    <span class="swatch-chip swatch-<?php echo e($token); ?>" aria-hidden="true"></span>
                    <span class="text-small text-strong">--<?php echo e($token); ?></span>
                    <span class="text-small text-muted mono"><?php echo e($hex); ?></span>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="text-small text-muted mb-0">
            Chữ trắng trên nền --blue-500 chỉ dùng cho chữ đậm/cỡ lớn; chữ nhỏ trên nền xanh nhạt dùng --blue-700 hoặc --ink
            để đạt tương phản ≥ 4.5:1. Khoảng cách theo lưới 8px, container tối đa 1200px, <code>--radius: 0</code>.
        </p>
    </div>
</section>

<section class="card mb-5">
    <div class="card-header"><h2 class="card-title">2. Chữ</h2></div>
    <div class="card-body">
        <h1>H1 tiêu đề trang</h1>
        <h2>H2 khối nội dung</h2>
        <h3>H3 nhóm nhỏ</h3>
        <h4>H4 nhãn biểu mẫu</h4>
        <p>
            Đoạn văn mẫu: Bán chiếc <strong>xe đạp điện</strong> còn 90%, chính chủ sinh viên dùng,
            <a href="<?php echo e(url('_styleguide')); ?>">link mẫu</a>, mã <code>TX-2026-000123</code>.
        </p>
        <p class="text-muted text-small">Chữ phụ, ghi chú, thời gian — dùng --muted, 13px.</p>
    </div>
</section>

<section class="card mb-5">
    <div class="card-header"><h2 class="card-title">3. Nút</h2></div>
    <div class="card-body">
        <div class="btn-group">
            <button class="btn btn-primary">Primary</button>
            <button class="btn btn-secondary">Secondary</button>
            <button class="btn btn-ghost">Ghost</button>
            <button class="btn btn-danger">Danger</button>
            <button class="btn btn-primary" disabled>Disabled</button>
        </div>
        <div class="btn-group mt-4">
            <button class="btn btn-primary btn-sm">Small</button>
            <button class="btn btn-primary">Default</button>
            <button class="btn btn-primary btn-lg">Large</button>
            <a class="btn btn-secondary" href="<?php echo e(url('products/create')); ?>">
                <?php echo View::partial('partials/icon', ['name' => 'plus', 'size' => 16]); ?> Nút có icon
            </a>
        </div>
        <button class="btn btn-primary btn-block btn-lg mt-4">Nút chiếm toàn hàng</button>
    </div>
</section>

<section class="card mb-5">
    <div class="card-header"><h2 class="card-title">4. Biểu mẫu</h2></div>
    <div class="card-body">
        <form class="form-grid" method="get" action="<?php echo e(url('_styleguide')); ?>">
            <div class="field">
                <label class="label" for="sg-title">Tiêu đề sản phẩm</label>
                <input class="input" id="sg-title" type="text" placeholder="Sách Giải tích 1, 80% mới">
                <p class="hint">Tối đa 200 ký tự, không ghi số điện thoại trong tiêu đề.</p>
            </div>
            <div class="field">
                <label class="label" for="sg-price">Giá (VND)</label>
                <div class="input-group">
                    <input class="input" id="sg-price" type="text" inputmode="numeric" value="120000">
                    <span class="addon">₫</span>
                </div>
            </div>
            <div class="field">
                <label class="label" for="sg-category">Danh mục</label>
                <select class="select" id="sg-category">
                    <option>Sách &amp; giáo trình</option>
                    <option> Xe đạp &amp; linh kiện</option>
                    <option>Laptop &amp; phụ kiện</option>
                </select>
            </div>
            <div class="field">
                <label class="label" for="sg-condition">Tình trạng</label>
                <select class="select" id="sg-condition">
                    <option>Còn mới ≥ 90%</option>
                    <option>Dùng tốt 70–90%</option>
                    <option>Cần sửa nhẹ</option>
                </select>
            </div>
            <div class="field field-full">
                <label class="label" for="sg-desc">Mô tả</label>
                <textarea class="textarea" id="sg-desc" placeholder="Tình trạng thực tế, lý do bán, thời gian hẹn..."></textarea>
            </div>
            <div class="field">
                <label class="label" for="sg-email">Email trường</label>
                <input class="input is-invalid" id="sg-email" type="text" value="sinhvien@truong.edu">
                <p class="error-text">Trường email phải thuộc tên miền email trường được duyệt.</p>
            </div>
            <div class="field">
                <label class="label" for="sg-search">Tìm nhanh</label>
                <div class="input-group">
                    <input class="input" id="sg-search" type="search" placeholder="Từ khóa">
                    <button class="btn btn-primary" type="button">
                        <?php echo View::partial('partials/icon', ['name' => 'search', 'size' => 16]); ?>
                    </button>
                </div>
            </div>
            <div class="field field-full">
                <label class="check"><input type="checkbox" checked> Chấp nhận điều khoản giao dịch trong trường</label><br>
                <label class="check mt-0"><input type="radio" name="sg-notify" checked> Thông báo qua email</label>
                <label class="check mt-0"><input type="radio" name="sg-notify"> Chỉ thông báo trong ứng dụng</label>
            </div>
            <div class="field-full">
                <button class="btn btn-primary" type="submit">Lưu bản nháp</button>
                <button class="btn btn-ghost" type="reset">Làm lại</button>
            </div>
        </form>
    </div>
</section>

<section class="card mb-5">
    <div class="card-header"><h2 class="card-title">5. Nhãn trạng thái</h2></div>
    <div class="card-body">
        <div class="btn-group">
            <span class="badge badge-success">ĐANG BÁN</span>
            <span class="badge badge-info">CHỜ DUYỆT</span>
            <span class="badge badge-warning">SẮP HẾT HẠN</span>
            <span class="badge badge-danger">BỊ ẨN</span>
            <span class="badge badge-muted">ĐÃ BÁN</span>
            <span class="badge">MẶC ĐỊNH</span>
        </div>
        <div class="btn-group mt-4">
            <span class="chip is-active">Lọc: còn hàng</span>
            <span class="chip">Giá &lt; 200.000 ₫</span>
            <span class="chip">Gần ký túc xá</span>
            <span class="tag-demo">item_condition = NEW_90</span>
        </div>
    </div>
</section>

<section class="card mb-5">
    <div class="card-header"><h2 class="card-title">6. Card và lưới sản phẩm</h2></div>
    <div class="card-body">
        <div class="grid">
            <?php for ($i = 1; $i <= 4; $i++): ?>
                <article class="product-card">
                    <div class="product-thumb" aria-hidden="true">
                        <span class="thumb-label">ẢNH <?= $i ?></span>
                    </div>
                    <div class="product-body">
                        <h3 class="product-title">Sách Giải tích 1 tập 2, còn <?= 95 - $i * 5 ?>%</h3>
                        <p class="product-price mb-0"><?php echo e(money(120000 - $i * 15000)); ?></p>
                        <p class="product-meta mb-0">
                            <span>CV <?= $i ?>.000 · đã xem 12</span>
                            <span>KTX A</span>
                        </p>
                        <div class="btn-group">
                            <button class="btn btn-secondary btn-sm">Lưu tin</button>
                            <button class="btn btn-primary btn-sm">Chat với người bán</button>
                        </div>
                    </div>
                </article>
            <?php endfor; ?>
        </div>
    </div>
</section>

<section class="card mb-5">
    <div class="card-header"><h2 class="card-title">7. Bảng</h2></div>
    <div class="card-body">
        <div class="table-wrap">
            <table class="table table-striped">
                <thead>
                <tr>
                    <th>Mã giao dịch</th>
                    <th>Sản phẩm</th>
                    <th>Người mua</th>
                    <th>Giá chốt</th>
                    <th>Trạng thái</th>
                    <th>Thao tác</th>
                </tr>
                </thead>
                <tbody>
                <?php for ($i = 1; $i <= 4; $i++): ?>
                    <tr>
                        <td data-label="Mã">TX-2026-00010<?= $i ?></td>
                        <td data-label="Sản phẩm">Xe đạp điện Nijia</td>
                        <td data-label="Người mua">Nguyễn Văn A</td>
                        <td data-label="Giá chốt"><?php echo e(money(2500000 + $i * 50000)); ?></td>
                        <td data-label="Trạng thái">
                            <span class="badge <?= $i % 2 === 0 ? 'badge-success' : 'badge-warning' ?>">
                                <?= $i % 2 === 0 ? 'HOÀN THÀNH' : 'CHỜ XÁC NHẬN' ?>
                            </span>
                        </td>
                        <td data-label="Thao tác"><a href="<?php echo e(url('_styleguide')); ?>">Chi tiết</a></td>
                    </tr>
                <?php endfor; ?>
                </tbody>
            </table>
        </div>
        <p class="text-small text-muted mt-4">Ở màn hình &lt; 640px, mỗi dòng trở thành một thẻ và tên cột lấy từ <code>data-label</code>.</p>
    </div>
</section>

<section class="card mb-5">
    <div class="card-header"><h2 class="card-title">8. Tab, phân trang, breadcrumb, avatar</h2></div>
    <div class="card-body">
        <div class="tabs mb-4">
            <a class="tab is-active" href="<?php echo e(url('_styleguide')); ?>">Đang bán</a>
            <a class="tab" href="<?php echo e(url('_styleguide/db')); ?>">Chờ duyệt</a>
            <a class="tab" href="<?php echo e(url('_styleguide')); ?>">Đã bán</a>
            <a class="tab" href="<?php echo e(url('_styleguide')); ?>">Đã ẩn</a>
        </div>

        <h4>Avatar vuông</h4>
        <div class="btn-group">
            <span class="avatar avatar-sm">VA</span>
            <span class="avatar">NB</span>
            <span class="avatar avatar-lg">MC</span>
        </div>

        <h4 class="mt-4">Phân trang mẫu (12 trang)</h4>
        <?php echo View::partial('partials/pagination', [
            'paginator' => App\Services\PaginationService::make(143, 12, 4, '_styleguide', ['sort' => 'newest'], 1),
            'label' => 'sản phẩm',
        ]); ?>
    </div>
</section>

<section class="card mb-5">
    <div class="card-header"><h2 class="card-title">9. Alert, toast, dropdown, modal</h2></div>
    <div class="card-body">
        <div class="alert alert-success"><?php echo View::partial('partials/icon', ['name' => 'check', 'size' => 18]); ?><span>Giao dịch đã hoàn thành. Hãy đánh giá người bán.</span></div>
        <div class="alert alert-warning"><?php echo View::partial('partials/icon', ['name' => 'alert', 'size' => 18]); ?><span>Bài đăng còn 2 ngày hết hạn, gia hạn để tiếp tục hiển thị.</span></div>
        <div class="alert alert-danger"><?php echo View::partial('partials/icon', ['name' => 'alert', 'size' => 18]); ?><span>Bạn không thể chat về sản phẩm của chính mình.</span></div>
        <div class="alert"><?php echo View::partial('partials/icon', ['name' => 'bell', 'size' => 18]); ?><span>Alert mặc định (info) trên nền --blue-100.</span></div>

        <div class="btn-group">
            <button class="btn btn-secondary" data-toast-demo="success">Toast thành công</button>
            <button class="btn btn-secondary" data-toast-demo="error">Toast lỗi</button>
            <button class="btn btn-secondary" data-modal-open="sg-modal">Mở modal</button>
            <div class="dropdown" data-dropdown>
                <button class="btn btn-ghost" data-dropdown-toggle aria-expanded="false">Dropdown</button>
                <ul class="dropdown-menu" data-dropdown-menu hidden>
                    <li><a class="dropdown-item" href="<?php echo e(url('_styleguide')); ?>">Gia hạn bài đăng</a></li>
                    <li><a class="dropdown-item" href="<?php echo e(url('_styleguide')); ?>">Chuyển sang nháp</a></li>
                    <li><div class="dropdown-divider"></div></li>
                    <li><a class="dropdown-item text-danger" href="<?php echo e(url('_styleguide')); ?>">Xóa bài</a></li>
                </ul>
            </div>
        </div>

        <div class="modal-backdrop" id="sg-modal" hidden>
            <div class="modal" role="dialog" aria-modal="true" aria-labelledby="sg-modal-title">
                <div class="modal-header">
                    <h3 class="modal-title" id="sg-modal-title">Xác nhận hoàn tất giao dịch</h3>
                    <button type="button" class="toast-close" data-modal-close aria-label="Đóng">&times;</button>
                </div>
                <div class="modal-body">
                    <p>Xác nhận bạn đã nhận đủ tiền và đã giao đồ cho người mua. Sau khi xác nhận, bài đăng chuyển sang trạng thái ĐÃ BÁN.</p>
                    <p class="text-small text-muted mb-0">Thao tác này gọi <code>sp_confirm_handover</code> ở giai đoạn giao dịch.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-ghost" data-modal-close>Hủy</button>
                    <button type="button" class="btn btn-primary" data-modal-close>Xác nhận</button>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="card mb-5">
    <div class="card-header"><h2 class="card-title">10. Loading, empty, error</h2></div>
    <div class="card-body">
        <div class="btn-group mb-4">
            <span class="spinner" aria-hidden="true"></span> <span class="text-small text-muted">Đang tải tin nhắn mới (polling 2–3s)...</span>
        </div>
        <div class="grid grid-3 mb-4">
            <div class="skeleton skeleton-card"></div>
            <div class="skeleton skeleton-card"></div>
            <div class="skeleton skeleton-card"></div>
        </div>
        <p class="text-small text-muted">Trạng thái rỗng (empty state):</p>
        <?php echo View::partial('partials/empty_state', [
            'emptyIcon' => 'heart',
            'emptyTitle' => 'Chưa có sản phẩm yêu thích',
            'emptyText' => 'Bấm "Lưu tin" trên bất kỳ card nào để lưu lại và so sánh giá sau.',
        ]); ?>
        <div class="error-state mt-4">
            <strong>Lỗi:</strong> Không lưu được ảnh. Định dạng cho phép là JPG/PNG/WebP, mỗi file tối đa 5&nbsp;MB.
        </div>
    </div>
</section>

<section class="card mb-5">
    <div class="card-header"><h2 class="card-title">11. CSRF: form hợp lệ và form thiếu token</h2></div>
    <div class="card-body">
        <p class="text-muted">Form thứ nhất có <code>csrf_field()</code> → chạy về <code>POST /_styleguide/flash</code> và hiển thị toast.
            Form thứ hai cố tình xóa token → phải nhận HTTP 419.</p>

        <form method="post" action="<?php echo e(url('_styleguide/flash')); ?>" class="btn-group" data-disable-on-submit>
            <?php echo csrf_field(); ?>
            <input type="text" name="demo" class="input" style="max-width:260px" value="Có token">
            <button class="btn btn-primary" type="submit">Gửi form có CSRF</button>
        </form>

        <form method="post" action="<?php echo e(url('_styleguide/flash')); ?>" class="btn-group mt-4">
            <input type="hidden" name="_token" value="token-gia-mao">
            <button class="btn btn-danger" type="submit">Gửi form thiếu/sai CSRF (mong đợi 419)</button>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header"><h2 class="card-title">12. RESPONSIVE</h2></div>
    <div class="card-body">
        <p class="text-muted mb-0">
            Thu nhỏ cửa sổ trình duyệt để thấy: ≥1024px 4 cột · 640–1023px 2–3 cột · &lt;640px menu hamburger,
            lưới 1–2 cột, bảng chuyển thành thẻ.
        </p>
    </div>
</section>

<script nonce="<?php echo e(csp_nonce()); ?>">
    // Toast demo từ JS (không dùng flash session)
    document.querySelectorAll('[data-toast-demo]').forEach(function (button) {
        button.addEventListener('click', function () {
            var type = button.getAttribute('data-toast-demo');
            var stack = document.querySelector('[data-toast-stack]');

            if (!stack) {
                stack = document.createElement('div');
                stack.className = 'toast-stack';
                stack.setAttribute('data-toast-stack', '');
                document.body.appendChild(stack);
            }

            var toast = document.createElement('div');
            toast.className = 'toast toast-' + type;
            toast.innerHTML = '<span>Demo toast ' + type + ': thao tác xử lý xong sau 2 giây.</span>'
                + '<button type="button" class="toast-close" data-toast-close aria-label="Đóng">&times;</button>';
            stack.appendChild(toast);

            toast.querySelector('[data-toast-close]').addEventListener('click', function () {
                toast.remove();
            });

            setTimeout(function () { toast.remove(); }, 5000);
        });
    });
</script>
