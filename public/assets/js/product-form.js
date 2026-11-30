/**
 * JS cho form bài đăng (Giai đoạn 2): nạp danh mục con, xem trước ảnh, chọn ảnh đại diện,
 * kiểm tra nhanh giá/ảnh và modal vuông xác nhận xóa.
 *
 * Mọi kiểm tra ở đây chỉ để báo sớm cho người dùng; server vẫn validate lại và database
 * (trigger + stored procedure) mới là nơi quyết định.
 */
(function () {
    'use strict';

    var ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp'];
    var PRICE_PATTERN = /^\d{1,3}([.,]\d{3})*$|^\d+$/;

    function baseUrl() {
        var meta = document.querySelector('meta[name="base-url"]');

        return meta ? (meta.getAttribute('content') || '/') : '/';
    }

    function fieldError(input, message) {
        var field = input.closest('.field');
        if (!field) { return; }

        var box = field.querySelector('[data-js-error]');

        if (message === '') {
            if (box) { box.remove(); }

            return;
        }

        if (!box) {
            box = document.createElement('p');
            box.className = 'error-text';
            box.setAttribute('data-js-error', '');
            field.appendChild(box);
        }

        box.textContent = message;
    }

    /* ------------------------------------------------------------------ */
    /* Danh mục 2 cấp: đổi danh mục cha -> nạp lại <option> danh mục con   */
    /* ------------------------------------------------------------------ */
    function initCategories() {
        var parent = document.querySelector('[data-category-parent]');
        var child = document.querySelector('[data-category-child]');

        if (!parent || !child) { return; }

        parent.addEventListener('change', function () {
            var parentId = parent.value;

            if (parentId === '') {
                child.innerHTML = '<option value="">— Chọn danh mục cha trước —</option>';

                return;
            }

            child.disabled = true;

            fetch(baseUrl() + 'categories/' + encodeURIComponent(parentId) + '/children', {
                headers: { 'Accept': 'text/html' },
                credentials: 'same-origin'
            })
                .then(function (response) { return response.ok ? response.text() : ''; })
                .then(function (html) {
                    child.innerHTML = html;
                    child.disabled = false;
                })
                .catch(function () {
                    child.disabled = false;
                });
        });
    }

    /* ------------------------------------------------------------------ */
    /* Ảnh: xem trước, loại ảnh không hợp lệ, chọn ảnh đại diện            */
    /* ------------------------------------------------------------------ */
    function initImagePicker(form) {
        var input = form.querySelector('[data-image-input]');
        var grid = form.querySelector('[data-image-preview]');

        if (!input || !grid) { return; }

        var emptyHint = form.querySelector('[data-image-empty]');
        var primaryField = form.querySelector('[data-primary-index]');
        var maxFiles = parseInt(input.getAttribute('data-max-files') || '10', 10);
        var maxBytes = parseInt(input.getAttribute('data-max-bytes') || '3145728', 10);
        var primaryIndex = parseInt(primaryField ? primaryField.value : '0', 10) || 0;

        function files() {
            return Array.prototype.slice.call(input.files);
        }

        function setFiles(list) {
            if (typeof DataTransfer === 'undefined') {
                // Trình duyệt cũ không dựng lại được FileList: giữ nguyên, server sẽ chặn
                render();

                return;
            }

            var transfer = new DataTransfer();
            list.forEach(function (file) { transfer.items.add(file); });
            input.files = transfer.files;
            render();
        }

        function tile(file, index, total) {
            var box = document.createElement('div');
            box.className = 'image-tile is-preview' + (index === primaryIndex ? ' is-primary' : '');

            var media = document.createElement('div');
            media.className = 'image-tile-media';

            var image = document.createElement('img');
            image.src = URL.createObjectURL(file);
            image.alt = 'Ảnh xem trước ' + (index + 1);
            media.appendChild(image);

            if (index === primaryIndex) {
                var flag = document.createElement('span');
                flag.className = 'badge badge-info image-tile-flag';
                flag.textContent = 'Ảnh đại diện';
                media.appendChild(flag);
            }

            var caption = document.createElement('p');
            caption.className = 'image-tile-caption text-small text-muted';
            caption.textContent = (index + 1) + '. ' + file.name + ' (' + Math.ceil(file.size / 1024) + ' KB)';

            var actions = document.createElement('div');
            actions.className = 'image-tile-actions';

            if (index !== primaryIndex) {
                var pick = document.createElement('button');
                pick.type = 'button';
                pick.className = 'btn btn-sm btn-secondary';
                pick.textContent = 'Đặt làm ảnh đại diện';
                pick.addEventListener('click', function () {
                    primaryIndex = index;
                    render();
                });
                actions.appendChild(pick);
            }

            if (total > 1) {
                var drop = document.createElement('button');
                drop.type = 'button';
                drop.className = 'btn btn-sm btn-ghost';
                drop.textContent = 'Bỏ ảnh';
                drop.addEventListener('click', function () {
                    var rest = files().filter(function (item) { return item !== file; });
                    primaryIndex = primaryIndex >= rest.length ? 0 : primaryIndex;
                    setFiles(rest);
                });
                actions.appendChild(drop);
            }

            box.appendChild(media);
            box.appendChild(caption);
            box.appendChild(actions);

            return box;
        }

        function render() {
            var list = files();

            if (primaryIndex >= list.length) { primaryIndex = 0; }

            grid.innerHTML = '';
            list.forEach(function (file, index) { grid.appendChild(tile(file, index, list.length)); });
            grid.hidden = list.length === 0;

            if (emptyHint) { emptyHint.hidden = list.length > 0; }
            if (primaryField) { primaryField.value = String(primaryIndex); }
        }

        input.addEventListener('change', function () {
            var rejected = [];
            var accepted = [];

            files().forEach(function (file) {
                if (ALLOWED_MIME.indexOf(file.type) === -1) {
                    rejected.push(file.name + ' không phải JPG/PNG/WebP');
                } else if (file.size > maxBytes) {
                    rejected.push(file.name + ' vượt quá ' + Math.floor(maxBytes / 1024 / 1024) + 'MB');
                } else if (accepted.length >= maxFiles) {
                    rejected.push('chỉ nhận tối đa ' + maxFiles + ' ảnh mỗi lần');
                } else {
                    accepted.push(file);
                }
            });

            fieldError(input, rejected.length > 0
                ? 'Bỏ ' + rejected.length + ' ảnh không hợp lệ: ' + rejected.join('; ') + '.'
                : '');

            setFiles(accepted);
        });

        if (form.hasAttribute('data-require-images')) {
            form.addEventListener('submit', function (event) {
                if (files().length === 0) {
                    event.preventDefault();
                    fieldError(input, 'Bài đăng cần ít nhất một ảnh (JPG, PNG hoặc WebP, tối đa 3MB mỗi ảnh).');
                    input.focus();
                }
            });
        }

        render();
    }

    /* ------------------------------------------------------------------ */
    /* Giá: báo sớm khi người dùng nhập chữ hoặc số âm                      */
    /* ------------------------------------------------------------------ */
    function initPriceCheck(form) {
        var price = form.querySelector('input[name="price"]');
        if (!price) { return; }

        price.addEventListener('blur', function () {
            var value = price.value.replace(/[\s₫đ]/g, '');

            fieldError(price, value !== '' && !PRICE_PATTERN.test(value)
                ? 'Giá bán phải là số nguyên VND không âm, ví dụ 150000 hoặc 150.000.'
                : '');
        });
    }

    /* ------------------------------------------------------------------ */
    /* Modal vuông xác nhận cho các hành động xóa                           */
    /* ------------------------------------------------------------------ */
    function initConfirmModal() {
        var modal = document.getElementById('confirm-modal');

        if (!modal) { return; }

        var body = modal.querySelector('[data-confirm-body]');
        var title = modal.querySelector('.modal-title');
        var submit = modal.querySelector('[data-confirm-submit]');
        var pending = null;

        document.querySelectorAll('form.confirm-form').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (form.getAttribute('data-confirmed') === '1') { return; }

                event.preventDefault();
                pending = form;
                title.textContent = form.getAttribute('data-confirm-title') || 'Xác nhận';
                body.textContent = form.getAttribute('data-confirm-text') || 'Hành động này không hoàn tác được.';
                modal.hidden = false;
            });
        });

        modal.querySelectorAll('[data-modal-close]').forEach(function (button) {
            button.addEventListener('click', function () { pending = null; });
        });

        submit.addEventListener('click', function () {
            modal.hidden = true;

            if (pending) {
                pending.setAttribute('data-confirmed', '1');
                // submit() gốc bỏ qua listener nên không bị hỏi lại lần hai
                pending.submit();
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initCategories();
        initConfirmModal();

        document.querySelectorAll('[data-product-form]').forEach(function (form) {
            initImagePicker(form);
            initPriceCheck(form);
        });
    });
})();
