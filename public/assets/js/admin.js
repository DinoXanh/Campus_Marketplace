/**
 * JavaScript phụ trợ cho khu vực quản trị. Mọi trang admin đều dùng được không cần JS:
 * sắp xếp/phân trang là link, hoàn tiền - khóa - ẩn bài là form POST thật.
 * Hai hành động dưới đây chỉ khiến thao tác lặp nhanh hơn.
 */
(function () {
    'use strict';

    // Xác nhận trước những ghi có ảnh hưởng tới người dùng khác (khóa tài khoản, ẩn bài, xóa danh mục).
    // Một form có thể chứa nhiều nút (ví dụ bảng danh mục vừa lưu thứ tự vừa xóa), nên ưu tiên
    // data-confirm của nút vừa bấm, rồi mới tới data-confirm của form.
    document.addEventListener('submit', function (event) {
        var form = event.target.closest('form');
        var trigger = event.submitter;

        if (!form || form.dataset.confirmBusy === '1') {
            return;
        }

        var message = '';

        if (trigger && trigger.dataset.confirm) {
            message = trigger.dataset.confirm;
        } else if (form.dataset.confirm) {
            message = form.dataset.confirm;
        } else {
            return;
        }

        if (!window.confirm(message || 'Xác nhận hành động này?')) {
            event.preventDefault();
            return;
        }

        // Sau khi người dùng đồng ý thì cho phép submit chạy tiếp một lần, rồi hoàn lại trạng thái
        form.dataset.confirmBusy = '1';
        window.setTimeout(function () { form.dataset.confirmBusy = '0'; }, 0);
    });

    // Bộ lọc dạng select: đổi giá trị là gửi form ngay, khỏi bấm "Áp dụng"
    document.addEventListener('change', function (event) {
        var control = event.target.closest('[data-auto-submit]');

        if (!control) {
            return;
        }

        var form = control.closest('form');

        if (form) {
            form.submit();
        }
    });

    /**
     * Form kết luận báo cáo: "Không xử lý" luôn đi với hành động NONE, nên chọn xong kết luận thì khóa
     * các hành động khác lại. DB đã tự ép về NONE trong sp_admin_resolve_report nên người dùng tắt JS
     * vẫn gửi form hợp lệ - đây chỉ là tránh để admin chọn nhầm rồi nhận lỗi từ MySQL.
     */
    function syncResolveForm(form) {
        var status = form.querySelector('[data-resolve-status]');
        var action = form.querySelector('[data-resolve-action]');

        if (!status || !action) {
            return;
        }

        var mustSkipAction = status.value === 'REJECTED';

        Array.prototype.forEach.call(action.options, function (option) {
            if (option.value !== 'NONE') {
                option.disabled = mustSkipAction;
            }
        });

        if (mustSkipAction) {
            action.value = 'NONE';
        }
    }

    document.addEventListener('change', function (event) {
        var status = event.target.closest('[data-resolve-status]');

        if (status) {
            var form = status.closest('form');

            if (form) {
                syncResolveForm(form);
            }
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        Array.prototype.forEach.call(document.querySelectorAll('[data-resolve-form]'), syncResolveForm);
    });
})();
