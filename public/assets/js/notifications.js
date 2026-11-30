/**
 * Chuông thông báo trên header + trang /notifications (Giai đoạn 4, mở rộng ở Giai đoạn 6).
 *
 * Hai việc:
 * 1. Hỏi số thông báo chưa đọc mỗi 20 giây để chuông trên header cập nhật mà không cần tải lại trang.
 * 2. Bấm vào tiêu đề một dòng thông báo: bắn POST /notifications/{id}/read rồi mở trang nghiệp vụ.
 *    Cú bấm vào nút "Đánh dấu đã đọc" cũng đi qua cùng hàm để trang không nhảy.
 *
 * Tắt JavaScript thì mọi thứ vẫn chạy: tiêu đề thành link thường, nút "Đánh dấu đã đọc" là form POST
 * thật (NotificationController::readOne trả flash + quay lại trang). Vì thế lỗi mạng khi gửi AJAX
 * không được giữ người dùng lại - vẫn chuyển sang trang đích.
 *
 * Ngừng hỏi định kỳ khi tab ẩn để không giữ lock session của người dùng khi họ không nhìn trang.
 * Nút "Đánh dấu tất cả đã đọc" cứ để form POST thường: đường đó đã có flash message và trang
 * tải lại sẽ hiển thị đúng trạng thái mới, không cần thêm lớp AJAX.
 */
(function () {
    'use strict';

    var REFRESH_INTERVAL = 20000;

    function baseUrl() {
        var base = document.querySelector('meta[name="base-url"]');

        return (base ? base.getAttribute('content') : '/').replace(/\/$/, '');
    }

    function tokenId() {
        var meta = document.querySelector('meta[name="csrf-token"]');

        return meta ? meta.getAttribute('content') : '';
    }

    /** Về trang đăng nhập và nhớ đường dẫn cũ để LoginController::safeNext đưa quay lại. */
    function loginAgain() {
        window.location.href = baseUrl() + '/login?next='
            + encodeURIComponent(window.location.pathname + window.location.search);
    }

    document.addEventListener('DOMContentLoaded', function () {
        var badge = document.querySelector('[data-notification-count]');

        // Khách vãng lai không có chuông => cũng không cần polling.
        if (!badge) {
            return;
        }

        var pageUnread = document.querySelector('[data-notification-unread]');
        var bellLink = badge.closest('a');

        function paint(total) {
            badge.textContent = total;
            badge.hidden = total <= 0;

            // aria-label render từ server sẽ đọc số cũ, phải viết lại cùng lúc với con số nhìn thấy.
            if (bellLink) {
                bellLink.setAttribute('aria-label', 'Thông báo' + (total > 0 ? ': ' + total + ' tin chưa đọc' : ''));
            }

            if (pageUnread) {
                pageUnread.textContent = total;
            }
        }

        function refresh() {
            if (document.hidden) {
                return;
            }

            fetch(baseUrl() + '/notifications/count', {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            })
                .then(function (response) {
                    if (response.status === 401 || response.status === 419 || response.redirected) {
                        window.clearInterval(timer);

                        return null;
                    }

                    return response.json();
                })
                .then(function (data) {
                    if (data && data.ok && typeof data.unread === 'number') {
                        paint(data.unread);
                    }
                })
                .catch(function () {
                    /* Mất mạng tạm thời: chu kỳ sau thử lại. */
                });
        }

        var timer = window.setInterval(refresh, REFRESH_INTERVAL);

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                refresh();
            }
        });

        /** Bỏ nhãn "chưa đọc" khỏi một dòng sau khi server xác nhận đã đánh dấu. */
        function settleRow(notificationId) {
            var row = document.querySelector('[data-notification-id="' + notificationId + '"]');

            if (!row) {
                return;
            }

            row.classList.remove('is-unread');

            var dot = row.querySelector('.notif-dot');
            if (dot) { dot.remove(); }

            var form = row.querySelector('.notif-form');
            if (form) { form.remove(); }
        }

        function markRead(notificationId) {
            return fetch(baseUrl() + '/notifications/' + notificationId + '/read', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': tokenId(),
                    'Accept': 'application/json'
                },
                body: new URLSearchParams({ _token: tokenId() })
            })
                .then(function (response) {
                    if (response.status === 401 || response.status === 419) {
                        loginAgain();

                        return null;
                    }

                    return response.json();
                })
                .then(function (data) {
                    if (data && data.ok) {
                        settleRow(notificationId);

                        if (typeof data.unread === 'number') {
                            paint(data.unread);
                        }
                    }

                    return data && data.ok;
                })
                .catch(function () {
                    return false;
                });
        }

        // Bấm vào tiêu đề: đánh dấu hộ rồi đi tới trang liên quan; gửi lỗi vẫn phải đi tiếp.
        document.addEventListener('click', function (event) {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) {
                return;
            }

            var link = event.target.closest('[data-notification-open]');

            if (!link) {
                return;
            }

            event.preventDefault();
            var href = link.getAttribute('href');

            markRead(link.getAttribute('data-notification-open')).then(function () {
                window.location.href = href;
            });
        });

        document.addEventListener('submit', function (event) {
            var form = event.target.closest('.notif-form');

            if (!form) {
                return;
            }

            var row = form.closest('[data-notification-id]');

            if (!row) {
                return;
            }

            event.preventDefault();
            markRead(row.getAttribute('data-notification-id'));
        });
    });
})();
