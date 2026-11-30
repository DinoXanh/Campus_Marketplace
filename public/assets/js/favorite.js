/**
 * Nút tim yêu thích (Giai đoạn 3): bật/tắt qua fetch + CSRF, không tải lại trang.
 *
 * Form POST gốc vẫn gửi bình thường khi trình duyệt tắt JS (FavoriteController trả flash + back),
 * nên đây chỉ là lớp tăng trải nghiệm. Một bài có thể xuất hiện nhiều lần trên cùng trang
 * (trang chủ, kết quả tìm kiếm) nên mọi thẻ cùng product_id đều được cập nhật theo.
 */
(function () {
    'use strict';

    function tokenId() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    /** Về trang đăng nhập và nhớ đường dẫn cũ để LoginController::safeNext đưa quay lại. */
    function loginAgain() {
        var base = document.querySelector('meta[name="base-url"]');
        var root = base ? base.getAttribute('content') : '/';

        window.location.href = root.replace(/\/$/, '') + '/login?next='
            + encodeURIComponent(window.location.pathname + window.location.search);
    }

    function productIdOf(form) {
        var match = /\/products\/(\d+)\/favorite\/?$/.exec(new URL(form.action).pathname);
        return match ? match[1] : '';
    }

    function toast(message, type) {
        var stack = document.querySelector('[data-toast-stack]');

        if (!stack) {
            stack = document.createElement('div');
            stack.className = 'toast-stack';
            stack.setAttribute('data-toast-stack', '');
            document.body.appendChild(stack);
        }

        var box = document.createElement('div');
        box.className = 'toast toast-' + (type || 'success');
        box.setAttribute('role', 'status');
        box.innerHTML = '<span class="toast-message"></span>'
            + '<button type="button" class="toast-close" data-toast-close aria-label="Đóng thông báo">&times;</button>';
        box.querySelector('.toast-message').textContent = message;
        stack.appendChild(box);

        setTimeout(function () {
            box.classList.add('is-hidden');
            setTimeout(function () { box.remove(); }, 250);
        }, 4000);
    }

    function paint(id, isFavorite, count) {
        document.querySelectorAll('[data-product-card="' + id + '"]').forEach(function (card) {
            var button = card.querySelector('[data-favorite-toggle]');

            if (button) {
                button.classList.toggle('is-on', isFavorite);
                button.setAttribute('aria-pressed', isFavorite ? 'true' : 'false');
                button.setAttribute('title', isFavorite ? 'Bỏ yêu thích' : 'Yêu thích');
            }

            var badge = card.querySelector('.fav-count');

            if (badge) {
                badge.textContent = count;
            }

            var meta = card.querySelector('[data-favorite-meta]');

            if (meta) {
                meta.textContent = count + ' yêu thích';
            }
        });

        // Trang chi tiết: nút hành động + số lượt yêu thích nằm ngoài card
        var main = document.querySelector('[data-favorite-main]');

        if (main) {
            var label = main.querySelector('[data-favorite-label]');

            if (label) {
                label.textContent = isFavorite ? 'Đã lưu' : 'Yêu thích';
            }

            main.classList.toggle('btn-primary', isFavorite);
            main.classList.toggle('btn-secondary', !isFavorite);
            main.setAttribute('aria-pressed', isFavorite ? 'true' : 'false');
        }

        var counter = document.querySelector('[data-favorite-count]');

        if (counter) {
            counter.textContent = count;
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-favorite-form]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                var id = productIdOf(form);

                if (id === '') {
                    return;
                }

                event.preventDefault();
                var button = form.querySelector('[data-favorite-toggle]');

                if (button) {
                    button.disabled = true;
                }

                fetch(form.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': tokenId(),
                        'Accept': 'application/json'
                    },
                    body: new URLSearchParams(new FormData(form))
                })
                    .then(function (response) {
                        if (response.status === 401 || response.status === 419) {
                            loginAgain();

                            return null;
                        }

                        // Phiên hết hạn: AuthMiddleware trả 302 về /login?next=..., fetch đi theo
                        // redirect và nhận HTML nên phải chuyển trình theo đúng trang đăng nhập.
                        if (response.redirected) {
                            window.location.href = response.url;

                            return null;
                        }

                        return response.json();
                    })
                    .then(function (data) {
                        if (!data) {
                            return;
                        }

                        if (data.ok) {
                            paint(id, !!data.is_favorite, data.favorite_count);
                            toast(data.message || '', data.is_favorite ? 'success' : 'info');
                        } else {
                            toast(data.message || 'Có lỗi xảy ra.', 'error');
                        }
                    })
                    .catch(function () {
                        toast('Không gửi được yêu thích, vui lòng thử lại.', 'error');
                    })
                    .then(function () {
                        if (button) {
                            button.disabled = false;
                        }
                    });
            });
        });

        document.addEventListener('click', function (event) {
            var closer = event.target.closest('[data-toast-close]');
            if (closer) {
                var box = closer.closest('.toast');
                if (box) { box.remove(); }
            }
        });
    });
})();
