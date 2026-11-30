/**
 * JS thuần cho giai đoạn 0: menu mobile, toast, dropdown, modal demo.
 * Không phụ thuộc thư viện.
 */
(function () {
    'use strict';

    function on(selector, event, handler) {
        document.querySelectorAll(selector).forEach(function (el) {
            el.addEventListener(event, handler);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var toggle = document.querySelector('[data-nav-toggle]');
        var nav = document.querySelector('[data-main-nav]');

        if (toggle && nav) {
            toggle.addEventListener('click', function () {
                var open = nav.classList.toggle('is-open');
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        }

        // Toast: đóng bằng nút x, tự ẩn sau 5 giây
        document.querySelectorAll('.toast').forEach(function (toast) {
            setTimeout(function () {
                toast.classList.add('is-hidden');
                setTimeout(function () { toast.remove(); }, 250);
            }, 5000);
        });

        on('[data-toast-close]', 'click', function (event) {
            var box = event.currentTarget.closest('.toast');
            if (box) { box.remove(); }
        });

        // Dropdown: click mở, click ngoài hoặc Esc đóng
        document.querySelectorAll('[data-dropdown]').forEach(function (root) {
            var button = root.querySelector('[data-dropdown-toggle]');
            var menu = root.querySelector('[data-dropdown-menu]');

            if (!button || !menu) { return; }

            button.addEventListener('click', function (event) {
                event.stopPropagation();
                menu.hidden = !menu.hidden;
                button.setAttribute('aria-expanded', menu.hidden ? 'false' : 'true');
            });

            document.addEventListener('click', function (event) {
                if (!menu.hidden && !root.contains(event.target)) {
                    menu.hidden = true;
                    button.setAttribute('aria-expanded', 'false');
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && !menu.hidden) {
                    menu.hidden = true;
                    button.setAttribute('aria-expanded', 'false');
                    button.focus();
                }
            });
        });

        // Modal: mở/đóng bằng hidden + đưa focus vào trong dialog rồi trả về nút đã mở.
        var modalOpener = null;

        function openModal(modal) {
            modal.hidden = false;

            var first = modal.querySelector('input:not([type="hidden"]), select, textarea, button, a[href]');
            if (first) {
                first.focus();
            }
        }

        function closeModal(modal) {
            modal.hidden = true;

            if (modalOpener && document.contains(modalOpener)) {
                modalOpener.focus();
            }

            modalOpener = null;
        }

        on('[data-modal-open]', 'click', function (event) {
            var modal = document.getElementById(event.currentTarget.getAttribute('data-modal-open'));
            if (modal) {
                // Chặn nhảy anchor "#modal": trình duyệt sẽ đưa focus về body sau khi handler chạy xong
                event.preventDefault();
                modalOpener = event.currentTarget;
                openModal(modal);
            }
        });

        on('[data-modal-close]', 'click', function (event) {
            var modal = event.currentTarget.closest('.modal-backdrop');
            if (modal) { closeModal(modal); }
        });

        document.querySelectorAll('.modal-backdrop').forEach(function (backdrop) {
            backdrop.addEventListener('click', function (event) {
                if (event.target === backdrop) { closeModal(backdrop); }
            });

            backdrop.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { closeModal(backdrop); }
            });
        });

        // Nút gửi form: đổi nhãn + disable để tránh gửi lặp
        on('form[data-disable-on-submit]', 'submit', function (event) {
            var button = event.currentTarget.querySelector('button[type="submit"], .btn');
            if (button && !button.disabled) {
                button.dataset.originalLabel = button.textContent.trim();
                button.disabled = true;
                button.textContent = 'Đang xử lý...';
                event.currentTarget.setAttribute('data-submitted', '1');
                setTimeout(function () {
                    button.disabled = false;
                    button.textContent = button.dataset.originalLabel;
                    event.currentTarget.removeAttribute('data-submitted');
                }, 3000);
            }
        });

        // Trang 419/403 không được dùng onclick="..." vì CSP chặn script nội tuyến không nonce
        on('[data-back]', 'click', function () {
            history.back();
        });
    });
})();
