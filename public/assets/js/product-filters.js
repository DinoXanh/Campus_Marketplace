/**
 * Ngăn kéo bộ lọc trên mobile (Giai đoạn 3).
 *
 * Desktop (>= 900px) bảng lọc luôn hiện ở cột trái; dưới mốc đó nó ẩn khỏi màn hình và chỉ
 * hiện khi bấm "Bộ lọc", đóng bằng nút x, bấm nền phủ hoặc phím Esc. Form vẫn là GET nên
 * trình duyệt không có JS vẫn lọc được bình thường.
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var panel = document.querySelector('[data-filter-panel]');
        var open = document.querySelector('[data-filter-open]');

        if (!panel || !open) {
            return;
        }

        var close = panel.querySelector('[data-filter-close]');
        var backdrop = document.createElement('div');
        backdrop.className = 'filter-backdrop';
        backdrop.hidden = true;
        document.body.appendChild(backdrop);

        function setOpen(isOpen) {
            panel.classList.toggle('is-open', isOpen);
            backdrop.hidden = !isOpen;
            open.setAttribute('aria-expanded', isOpen ? 'true' : 'false');

            if (isOpen) {
                var first = panel.querySelector('input, select, button');
                if (first) { first.focus(); }
            }
        }

        open.addEventListener('click', function () {
            setOpen(!panel.classList.contains('is-open'));
        });

        if (close) {
            close.addEventListener('click', function () { setOpen(false); });
        }

        backdrop.addEventListener('click', function () { setOpen(false); });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && panel.classList.contains('is-open')) {
                setOpen(false);
                open.focus();
            }
        });

        // Trên desktop không có nút mở nên panel phải luôn hiện; xóa class thừa khi đổi cỡ màn hình
        window.addEventListener('resize', function () {
            if (window.innerWidth >= 1024) {
                setOpen(false);
                panel.classList.remove('is-open');
                backdrop.hidden = true;
            }
        });
    });
})();
