/**
 * Bản đồ điểm hẹn ở trang /meet-points: chỉ xem, không chọn, không ghi form.
 *
 * Leaflet nạp từ CDN nên phải chờ thư viện có trước khi tạo bản đồ; canvas chỉ được khởi tạo khi
 * đã nhìn thấy (chiều rộng thật > 0) để không dính lỗi kích thước 0 của Leaflet.
 */
(function () {
    'use strict';

    var MIN_SIZE = 80;

    function toNumber(value) {
        var parsed = parseFloat(value);

        return isFinite(parsed) ? parsed : null;
    }

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function (ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }

    function init(root) {
        var canvas = root.querySelector('[data-meet-canvas]');

        if (!canvas || canvas.offsetWidth < MIN_SIZE || canvas.offsetHeight < MIN_SIZE) {
            return false;
        }

        var buttons = Array.prototype.slice.call(root.querySelectorAll('[data-meet-point]'));
        var positions = [];
        var map = L.map(canvas, { scrollWheelZoom: false, worldCopyJump: true });

        L.tileLayer(root.dataset.tile || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: root.dataset.attribution || '',
            maxZoom: 19
        }).addTo(map);

        buttons.forEach(function (button) {
            var lat = toNumber(button.dataset.lat);
            var lng = toNumber(button.dataset.lng);

            if (lat === null || lng === null) {
                return;
            }

            var position = [lat, lng];
            var name = button.dataset.name || 'Điểm hẹn';
            var lines = ['<strong>' + escapeHtml(name) + '</strong>'];

            if (button.dataset.type) {
                lines.push('<span class="map-popup-type">' + escapeHtml(button.dataset.type) + '</span>');
            }

            if (button.dataset.address) {
                lines.push('<span class="map-popup-desc">' + escapeHtml(button.dataset.address) + '</span>');
            }

            var marker = L.marker(position, {
                icon: L.divIcon({
                    className: 'map-marker',
                    html: '<span class="map-marker-box"></span>',
                    iconSize: [18, 18],
                    iconAnchor: [9, 9],
                    popupAnchor: [0, -12]
                }),
                title: name
            }).addTo(map).bindPopup(lines.join('<br>'));

            positions.push(position);
            button.marker = marker;
            button.position = position;

            button.addEventListener('click', function () {
                buttons.forEach(function (other) { other.classList.remove('is-picked'); });
                button.classList.add('is-picked');
                map.setView(position, Math.max(parseInt(root.dataset.zoom || '16', 10), 17));
                marker.openPopup();
            });
        });

        if (positions.length > 0) {
            map.fitBounds(positions, { padding: [30, 30], maxZoom: 17 });
        }

        var status = root.querySelector('[data-meet-status]');

        if (status && positions.length > 0) {
            status.textContent = positions.length + ' điểm hẹn đang hiển thị. Bấm một dòng bên dưới để phóng to.';
        }

        // Leaflet chỉ tính đúng ô bản đồ sau khi layout ổn định.
        window.setTimeout(function () { map.invalidateSize(); }, 120);

        return true;
    }

    function boot() {
        var root = document.querySelector('[data-meet-map]');

        if (!root || root.dataset.meetMapReady === '1') {
            return;
        }

        if (!window.L) {
            window.setTimeout(boot, 200);

            return;
        }

        if (init(root)) {
            root.dataset.meetMapReady = '1';
        } else {
            window.setTimeout(boot, 200);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
