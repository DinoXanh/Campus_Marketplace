<?php

/** Footer toàn site: liên kết, thông tin trường, bản quyền. */
$year = (int) date('Y');
?>
<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <div>
                <p class="footer-title">Campus Marketplace</p>
                <p>
                    Nền tảng trao đổi, mua bán đồ cũ dành cho sinh viên trong cùng trường.
                    Chỉ thành viên có email trường mới được đăng bài và chat.
                </p>
                <p class="text-small">
                    Mẹo an toàn: hẹn ở điểm công cộng trong trường, kiểm tra đồ trước khi xác nhận giao dịch.
                </p>
            </div>
            <div>
                <p class="footer-title">Mua bán</p>
                <ul class="footer-list">
                    <li><a href="<?php echo e(url('products')); ?>">Sản phẩm đang bán</a></li>
                    <li><a href="<?php echo e(url('categories')); ?>">Danh mục</a></li>
                    <li><a href="<?php echo e(url('products/create')); ?>">Đăng bán</a></li>
                    <li><a href="<?php echo e(url('my/favorites')); ?>">Bài đã lưu</a></li>
                </ul>
            </div>
            <div>
                <p class="footer-title">Trợ giúp</p>
                <ul class="footer-list">
                    <li><a href="<?php echo e(url('help/safety')); ?>">An toàn giao dịch</a></li>
                    <li><a href="<?php echo e(url('help/faq')); ?>">Câu hỏi thường gặp</a></li>
                    <li><a href="<?php echo e(url('my/reports')); ?>">Báo cáo vi phạm của tôi</a></li>
                    <li><a href="<?php echo e(url('meet-points')); ?>">Điểm hẹn trong trường</a></li>
                </ul>
            </div>
            <div>
                <p class="footer-title">Học vụ</p>
                <ul class="footer-list">
                    <li><a href="<?php echo e(url('about')); ?>">Giới thiệu</a></li>
                    <li><a href="<?php echo e(url('terms')); ?>">Điều khoản sử dụng</a></li>
                    <li><a href="<?php echo e(url('privacy')); ?>">Quyền riêng tư</a></li>
                    <li><a href="<?php echo e(url('contact')); ?>">Liên hệ</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <span>© <?php echo $year; ?> Campus Marketplace · Sàn đồ cũ dành cho sinh viên.</span>
            <span>Chỉ thành viên dùng email trường mới được đăng bài và chat.</span>
        </div>
    </div>
</footer>
