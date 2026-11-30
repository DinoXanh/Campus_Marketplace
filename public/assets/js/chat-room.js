/**
 * Khung chat Giai đoạn 4: gửi tin bằng AJAX và nhận tin bằng polling 2,5 giây.
 *
 * Không dùng long-poll vì PHP giữ lock file session suốt request: một request treo 25 giây sẽ chặn
 * luôn các request khác của chính người dùng (chuông thông báo, thao tác trên tab khác). Polling
 * ngắn cho độ trễ dưới 3 giây và dừng hẳn khi tab ẩn để đỡ tải server.
 *
 * Nội dung tin nhắn được server render sẵn thành mảnh HTML đã escape (app/Views/chat/message.php),
 * JS chỉ chèn nguyên mảnh đó — không bao giờ nối chuỗi từ dữ liệu thô, nên không sợ XSS.
 */
(function () {
    'use strict';

    var POLL_INTERVAL = 2500;

    function tokenId() {
        var meta = document.querySelector('meta[name="csrf-token"]');

        return meta ? meta.getAttribute('content') : '';
    }

    function loginAgain() {
        var base = document.querySelector('meta[name="base-url"]');
        var root = base ? base.getAttribute('content') : '/';

        window.location.href = root.replace(/\/$/, '') + '/login?next='
            + encodeURIComponent(window.location.pathname + window.location.search);
    }

    function toast(message, type) {
        if (!message) {
            return;
        }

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

    /** fetch trả HTML khi bị redirect về trang đăng nhập -> nhận diện và chuyển hướng theo. */
    function readJson(response) {
        if (response.status === 401 || response.status === 419) {
            loginAgain();

            return null;
        }

        if (response.redirected) {
            window.location.href = response.url;

            return null;
        }

        return response.json().catch(function () {
            return { ok: false, message: 'Không đọc được phản hồi của máy chủ.' };
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var shell = document.querySelector('[data-chat-shell]');
        var room = document.querySelector('[data-chat-room]');

        if (!room) {
            return;
        }

        var conversationId = room.getAttribute('data-chat-room');
        var log = room.querySelector('[data-chat-log]');
        var list = room.querySelector('[data-chat-messages]');
        var input = room.querySelector('[data-chat-input]');
        var sendUrl = room.getAttribute('data-send-url');
        var pollUrl = room.getAttribute('data-poll-url');
        var readUrl = room.getAttribute('data-read-url');
        var lastId = parseInt(room.getAttribute('data-last-id'), 10) || 0;
        var timer = null;
        var busy = false;

        // Mở phòng là server đã gọi sp_mark_conversation_read, nên huy hiệu của dòng này về 0.
        function clearRowBadge(id) {
            var badge = document.querySelector('[data-unread-for="' + id + '"]');

            if (badge) {
                badge.textContent = '0';
                badge.hidden = true;
            }
        }

        function setUnreadTotal(total) {
            if (typeof total !== 'number') {
                return;
            }

            var page = document.querySelector('[data-message-unread]');

            if (page) {
                page.textContent = total;
            }

            var nav = document.querySelector('[data-message-unread-badge]');

            if (nav) {
                nav.textContent = total;
                nav.hidden = total <= 0;
            }
        }

        /** awaiting_read = 0 nghĩa là đối phương đã mở hội thoại -> mọi bong bóng của mình là "Đã đọc". */
        function setReadState(count) {
            if (count !== 0) {
                return;
            }

            list.querySelectorAll('.msg-out [data-msg-state]').forEach(function (state) {
                state.textContent = 'Đã đọc';
                state.classList.add('is-read');
            });
        }

        function isNearBottom() {
            return log.scrollHeight - log.scrollTop - log.clientHeight < 120;
        }

        function scrollToEnd() {
            log.scrollTop = log.scrollHeight;
        }

        function append(items) {
            var wasNearBottom = isNearBottom();

            (items || []).forEach(function (item) {
                if (!item || !item.html) {
                    return;
                }

                if (list.querySelector('[data-message-id="' + item.id + '"]')) {
                    return;
                }

                var holder = document.createElement('div');
                holder.innerHTML = item.html;

                while (holder.firstChild) {
                    list.appendChild(holder.firstChild);
                }
            });

            if (items && items.length && wasNearBottom) {
                scrollToEnd();
            }
        }

        function applyPayload(data) {
            append(data.messages || (data.message ? [data.message] : []));

            if (typeof data.last_id === 'number' && data.last_id > lastId) {
                lastId = data.last_id;
            }

            setUnreadTotal(data.unread_total);
            setReadState(data.awaiting_read);
        }

        function send(form, field) {
            var button = form.querySelector('button[type="submit"]');

            if (button) {
                // Người dùng cần thấy tin nhắn đang đi, không chỉ thấy nút bị mờ
                button.dataset.originalLabel = button.textContent.trim();
                button.disabled = true;
                button.textContent = 'Đang gửi...';
            }

            fetch(sendUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': tokenId(),
                    'Accept': 'application/json'
                },
                body: new URLSearchParams(new FormData(form))
            })
                .then(readJson)
                .then(function (data) {
                    if (!data) {
                        return;
                    }

                    if (!data.ok) {
                        toast(data.message || 'Không gửi được tin nhắn.', 'error');

                        return;
                    }

                    applyPayload(data);
                    clearRowBadge(conversationId);

                    if (field) {
                        field.value = '';
                        field.focus();
                    }
                })
                .catch(function () {
                    toast('Máy chủ không phản hồi, vui lòng thử lại.', 'error');
                })
                .then(function () {
                    if (button) {
                        button.disabled = false;
                        button.textContent = button.dataset.originalLabel || 'Gửi';
                    }
                });
        }

        function poll() {
            if (busy || document.hidden) {
                return;
            }

            busy = true;

            fetch(pollUrl + '?after_id=' + lastId, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            })
                .then(readJson)
                .then(function (data) {
                    if (!data) {
                        return;
                    }

                    if (!data.ok) {
                        // 403/404: không còn quyền xem hội thoại -> dừng polling, hiện thông báo một lần.
                        stop();
                        toast(data.message || 'Không đọc được tin nhắn mới.', 'error');

                        return;
                    }

                    applyPayload(data);
                })
                .catch(function () {
                    /* Mất mạng tạm thời: giữ nguyên chu kỳ polling kế tiếp. */
                })
                .then(function () {
                    busy = false;
                });
        }

        function start() {
            if (!timer && !document.hidden) {
                timer = window.setInterval(poll, POLL_INTERVAL);
            }
        }

        function stop() {
            window.clearInterval(timer);
            timer = null;
        }

        function markRead() {
            fetch(readUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': tokenId(),
                    'Accept': 'application/json'
                }
            })
                .then(readJson)
                .then(function (data) {
                    if (data && data.ok) {
                        setUnreadTotal(data.unread_total);
                        clearRowBadge(conversationId);
                    }
                })
                .catch(function () {
                    /* Người dùng chỉ cần thấy tin đã đọc ở lần mở lại. */
                });
        }

        room.querySelectorAll('[data-chat-form], [data-chat-offer], [data-chat-place]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                var field = form.querySelector('[data-chat-input]') || form.querySelector('[data-chat-price]');

                if (form.hasAttribute('data-chat-place')) {
                    field = null;
                }

                send(form, field);
            });
        });

        if (input) {
            input.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' && !event.shiftKey) {
                    event.preventDefault();
                    input.closest('[data-chat-form]').dispatchEvent(new Event('submit', { cancelable: true }));
                }
            });
        }

        // Mobile: nút quay lại chỉ lật cột, không tải lại trang.
        if (shell) {
            room.querySelector('[data-chat-back]').addEventListener('click', function () {
                shell.setAttribute('data-chat-open', '0');
            });
        }

        clearRowBadge(conversationId);
        scrollToEnd();
        start();

        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                stop();

                return;
            }

            markRead();
            poll();
            start();
        });
    });
})();
