<?php

/**
 * Trang giới thiệu sản phẩm (footer cột "Học vụ").
 *
 * @var array{name: string, short: string, domain: string} $school
 * @var int                                                  $sellingCount
 * @var array<string, int>                                   $rules
 */
$school = is_array($school ?? null) ? $school : ['name' => 'nhà trường', 'short' => 'trường', 'domain' => 'email trường'];
$rules = is_array($rules ?? null) ? $rules : [];
$sellingCount = (int) ($sellingCount ?? 0);
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Giới thiệu Campus Marketplace</h1>
        <p class="page-head-sub">
            Sàn trao đổi đồ cũ dành riêng cho sinh viên <?php echo e($school['name']); ?>.
        </p>
    </div>
    <a class="btn btn-primary" href="<?php echo e(url('register')); ?>">Tạo tài khoản</a>
</div>

<section class="card">
    <div class="card-header">
        <h2 class="card-title">Chúng tôi giải quyết vấn đề gì</h2>
    </div>
    <div class="card-body">
        <p>
            Đầu mỗi học kỳ, giáo trình, xe đạp, laptop và đồ dùng ký túc xá bị bỏ đi rất nhiều chỉ vì
            chủ nhân ra trường mà không tìm được người mua ngay trong khuôn viên. Campus Marketplace
            gom việc mua bán ấy vào một nơi: người bán đăng bài trong hai phút, người mua lọc theo giá
            và tình trạng, hai bên hẹn nhau ở một điểm công cộng do trường gợi ý rồi tự chốt giao dịch.
        </p>
        <p class="mb-0">
            <?php echo $sellingCount > 0 ? e((string) $sellingCount) . ' bài đang bán còn hạn' : 'Sàn đang chờ bài đăng đầu tiên'; ?>
            là dữ liệu thật do thành viên tạo ra, không phải ảnh minh họa.
        </p>
    </div>
</section>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">Vì sao chỉ dành cho sinh viên cùng trường</h2>
    </div>
    <div class="card-body">
        <ul class="list-group mb-0">
            <li class="list-item">
                Đăng ký chỉ chấp nhận email thuộc miền <code>@<?php echo e($school['domain']); ?></code>,
                nên người bạn gặp trên sàn là người thật trong cùng khuôn viên.
            </li>
            <li class="list-item">Tài khoản phải bấm liên kết xác thực trong email mới được đăng bài.</li>
            <li class="list-item">Giao dịch chốt tại điểm hẹn công cộng: cổng trường, thư viện, căn tin, khu sinh hoạt.</li>
            <li class="list-item">Mọi bài đăng và mọi thành viên đều có nút báo cáo; quản trị viên xử lý trong hàng đợi riêng.</li>
        </ul>
    </div>
</section>

<div class="page-head mt-5">
    <div>
        <h2 class="page-head-title">Những gì bạn làm được trên sàn</h2>
    </div>
</div>
<div class="grid grid-auto">
    <?php foreach ([
        ['Tìm và lọc', 'Từ khóa không cần dấu, lọc theo danh mục, khoảng giá, tình trạng và khoảng cách tới điểm hẹn.'],
        ['Đăng bán', 'Tối đa ' . (int) ($rules['max_images'] ?? 10) . ' ảnh mỗi bài, danh mục hai cấp, tình trạng và giá; bài tự hết hạn sau ' . (int) ($rules['ttl_days'] ?? 30) . ' ngày và bấm gia hạn được.'],
        ['Lưu và theo dõi', 'Tim yêu thích cho bài, theo dõi người bán để thấy bài mới của họ ngay trên trang chủ.'],
        ['Nhắn tin', 'Cuộc trò chuyện gắn với từng bài đăng; tin nhắn và thông báo mới hiện trong vòng vài giây.'],
        ['Giao dịch', 'Gửi yêu cầu mua, người bán xác nhận, hai bên gặp nhau rồi xác nhận bàn giao; có hoàn tiền khi hủy.'],
        ['Đánh giá', 'Chấm sao trong ' . (int) ($rules['review_days'] ?? 30) . ' ngày sau khi đơn hoàn tất, điểm trung bình hiện trên hồ sơ người bán.'],
    ] as $feature): ?>
        <article class="card">
            <div class="card-body">
                <h3 class="card-title"><?php echo e($feature[0]); ?></h3>
                <p class="text-small text-muted mb-0"><?php echo e($feature[1]); ?></p>
            </div>
        </article>
    <?php endforeach; ?>
</div>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">Nguyên tắc thiết kế</h2>
    </div>
    <div class="card-body">
        <p>
            Giao diện theo hệ thống thiết kế góc vuông, phẳng, nền xanh dương nhạt, mọi khoảng cách theo
            lưới 8 px và nội dung giới hạn trong khung 1200 px. Không đổ bóng, không bo góc: thông tin
            quan trọng phải đọc được trong một giây, kể cả trên điện thoại.
        </p>
        <p class="mb-0">
            Quyền hạn được kiểm tra ngay ở tầng database, nên bài đăng của người khác không thể sửa, ẩn
            hay xóa dù ai đó đoán đúng đường dẫn.
        </p>
    </div>
</section>

<section class="mt-5">
    <div class="btn-group">
        <a class="btn btn-primary" href="<?php echo e(url('products')); ?>">Khám phá bài đang bán</a>
        <a class="btn btn-secondary" href="<?php echo e(url('categories')); ?>">Xem danh mục</a>
        <a class="btn btn-secondary" href="<?php echo e(url('help/safety')); ?>">Mẹo an toàn giao dịch</a>
    </div>
</section>
