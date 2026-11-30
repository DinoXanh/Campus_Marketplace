/**
 * Thư viện ảnh trang chi tiết (Giai đoạn 3): đổi ảnh lớn theo thumbnail và mở ảnh phóng to
 * bằng lightbox tự vẽ, không dùng thư viện ngoài.
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var main = document.querySelector('[data-gallery-main]');
        var thumbs = Array.prototype.slice.call(document.querySelectorAll('[data-gallery-thumb]'));
        var zoom = document.querySelector('[data-lightbox-open]');
        var box = document.querySelector('[data-lightbox]');
        var boxImage = document.querySelector('[data-lightbox-image]');

        thumbs.forEach(function (thumb) {
            thumb.addEventListener('click', function () {
                var src = thumb.getAttribute('data-gallery-thumb');

                if (!src || !main) {
                    return;
                }

                main.src = src;
                thumbs.forEach(function (other) { other.classList.toggle('is-active', other === thumb); });
            });
        });

        if (!box || !boxImage) {
            return;
        }

        function openLightbox() {
            if (!main) {
                return;
            }

            boxImage.src = main.src;
            box.hidden = false;
            document.body.classList.add('is-locked');
        }

        function closeLightbox() {
            box.hidden = true;
            boxImage.removeAttribute('src');
            document.body.classList.remove('is-locked');

            if (zoom) { zoom.focus(); }
        }

        if (zoom) {
            zoom.addEventListener('click', openLightbox);
        }

        box.addEventListener('click', function (event) {
            if (event.target === box || event.target.hasAttribute('data-lightbox-close')) {
                closeLightbox();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !box.hidden) {
                closeLightbox();
            }
        });
    });
})();
