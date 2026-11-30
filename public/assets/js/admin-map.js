/**
 * Bản đồ chọn tọa độ trong khu vực quản trị (Giai đoạn 7): tâm trường và điểm hẹn.
 *
 * Mỗi khối [data-admin-map] nằm trong một form; JS chỉ ghi vào hai input theo tên
 * data-lat-name / data-lng-name, nên trang dùng được hoàn toàn khi tắt JS hoặc CDN Leaflet chết:
 * admin gõ trực tiếp vĩ độ/kinh độ, server vẫn kiểm tra giữa -90..90 / -180..180.
 *
 * scrollWheelZoom tắt vì form dài, cuộn chuột ngang bản đồ sẽ làm lạc vị trí đọc; phóng to vẫn có
 * bằng nút +/-, click_double hoặc nút "Về tâm trường". Vị trí của tôi dùng getCurrentPosition MỘT
 * LẦN (không watchPosition, không lưu tọa độ người dùng).
 */
(function () {
    'use strict';

    var MIN_MAP_SIZE = 160;
    var FALLBACK_CENTER = [10.762622, 106.660172];

    function toNumber(value) {
        var n = parseFloat(value);
        return Number.isFinite(n) ? n : null;
    }

    function squareIcon(active) {
        return L.divIcon({
            className: 'map-marker' + (active ? ' is-active' : ''),
            html: '<span class="map-marker-box"></span>',
            iconSize: [18, 18],
            iconAnchor: [9, 9],
            popupAnchor: [0, -12]
        });
    }

    function AdminMap(root) {
        this.root = root;
        this.canvas = root.querySelector('[data-admin-map-canvas]');
        this.status = root.querySelector('[data-admin-map-status]');

        var form = root.closest('form') || document;
        this.form = form;
        this.latInput = form.querySelector('[name="' + (root.dataset.latName || 'latitude') + '"]');
        this.lngInput = form.querySelector('[name="' + (root.dataset.lngName || 'longitude') + '"]');

        this.centerLat = toNumber(root.dataset.centerLat);
        this.centerLng = toNumber(root.dataset.centerLng);
        this.zoom = parseInt(root.dataset.zoom || '16', 10);
        this.radius = parseInt(root.dataset.radius || '0', 10);
        this.domainField = root.dataset.domainField || '';
        this.centers = readJson(root.dataset.centers, {});
        this.points = readJson(root.dataset.points, []);
        this.circle = null;
        this.ready = false;
    }

    /** data-* chứa JSON do PHP_encode; hỏng thì coi như không có, form vẫn dùng được. */
    function readJson(raw, fallback) {
        if (!raw) { return fallback; }

        try {
            var parsed = JSON.parse(raw);
            return parsed && typeof parsed === 'object' ? parsed : fallback;
        } catch (error) {
            return fallback;
        }
    }

    AdminMap.prototype.message = function (text) {
        if (this.status) { this.status.textContent = text; }
    };

    /** Ô vĩ độ/kinh độ luôn là nguồn sự thật; bản đồ chỉ vẽ lại theo giá trị trong form. */
    AdminMap.prototype.readForm = function () {
        var lat = this.latInput ? toNumber(this.latInput.value) : null;
        var lng = this.lngInput ? toNumber(this.lngInput.value) : null;

        return lat === null || lng === null ? null : [lat, lng];
    };

    AdminMap.prototype.write = function (lat, lng) {
        var rounded = [Math.round(lat * 1e6) / 1e6, Math.round(lng * 1e6) / 1e6];

        if (this.latInput) { this.latInput.value = rounded[0]; }
        if (this.lngInput) { this.lngInput.value = rounded[1]; }

        return rounded;
    };

    AdminMap.prototype.place = function (lat, lng, note) {
        var point = this.write(lat, lng);
        var self = this;

        if (!this.ready) { return; }

        if (this.marker) { this.map.removeLayer(this.marker); }

        this.marker = L.marker(point, { icon: squareIcon(true), draggable: true, title: note || 'Tọa độ đã chọn' })
            .addTo(this.map);
        this.marker.on('dragend', function () {
            var position = self.marker.getLatLng();
            self.write(position.lat, position.lng);
            self.message('Đã cập nhật tọa độ theo marker: ' + position.lat.toFixed(5) + ', ' + position.lng.toFixed(5));
        });

        this.message((note || 'Đã chọn tọa độ') + ': ' + point[0] + ', ' + point[1]);
    };

    /** Vòng tròn chỉ là vùng GỢI Ý quanh trường; server vẫn kiểm tra khoảng cách khi lưu. */
    AdminMap.prototype.drawCampus = function (lat, lng, radius, zoom) {
        if (!this.ready) { return; }

        if (this.circle) {
            this.map.removeLayer(this.circle);
            this.circle = null;
        }

        if (radius > 0) {
            this.circle = L.circle([lat, lng], {
                radius: radius,
                color: '#1d4ed8',
                weight: 1,
                fillOpacity: 0.05,
                interactive: false
            }).addTo(this.map);
        }

        this.map.setView([lat, lng], zoom || this.zoom);
    };

    AdminMap.prototype.init = function () {
        if (this.ready || !window.L || !this.canvas) { return; }
        if (this.canvas.offsetWidth < MIN_MAP_SIZE || this.canvas.offsetHeight < MIN_MAP_SIZE) { return; }

        var center = this.centerLat !== null && this.centerLng !== null ? [this.centerLat, this.centerLng] : FALLBACK_CENTER;
        var self = this;

        this.map = L.map(this.canvas, {
            center: center,
            zoom: this.zoom,
            scrollWheelZoom: false,
            worldCopyJump: true
        });

        L.tileLayer(this.root.dataset.tile || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: this.root.dataset.attribution || '',
            maxZoom: 19
        }).addTo(this.map);

        this.map.on('click', function (event) {
            self.place(event.latlng.lat, event.latlng.lng, 'Bấm trên bản đồ');
        });

        /* Điểm đã có của trường: chỉ để đối chiếu, bấm vào sẽ dời marker chọn theo. */
        this.points.forEach(function (item) {
            if (!item || !Number.isFinite(item.lat) || !Number.isFinite(item.lng)) { return; }

            L.marker([item.lat, item.lng], { icon: squareIcon(false), title: item.name || 'Điểm hẹn' })
                .addTo(self.map)
                .on('click', function () { self.place(item.lat, item.lng, item.name || 'Điểm hẹn'); });
        });

        var existing = this.readForm();

        if (existing) {
            this.marker = L.marker(existing, { icon: squareIcon(true), draggable: true }).addTo(this.map);
            this.marker.on('dragend', function () {
                var position = self.marker.getLatLng();
                self.write(position.lat, position.lng);
            });
            this.map.setView(existing, Math.max(this.zoom, 15));
        } else if (this.centerLat !== null && this.centerLng !== null) {
            this.drawCampus(this.centerLat, this.centerLng, this.radius, this.zoom);
        }

        var centerButton = this.root.querySelector('[data-admin-map-center]');

        if (centerButton && this.centerLat !== null && this.centerLng !== null) {
            centerButton.addEventListener('click', function () {
                self.drawCampus(self.centerLat, self.centerLng, self.radius, self.zoom);
            });
        }

        /* Đổi trường trong form: nhảy tới tâm mới và vẽ lại vòng gợi ý, khỏi phải zoom thủ công. */
        if (this.domainField) {
            var select = this.form.querySelector('[name="' + this.domainField + '"]');

            if (select) {
                select.addEventListener('change', function () {
                    var campus = self.centers[select.value];

                    if (!campus) { return; }

                    self.drawCampus(campus.lat, campus.lng, self.radius, campus.zoom);
                    self.message('Đã nhảy tới tâm trường mới; bấm lên bản đồ để đặt điểm hẹn.');
                });
            }
        }

        var locate = this.root.querySelector('[data-admin-map-locate]');

        if (locate) {
            locate.addEventListener('click', function () {
                if (!navigator.geolocation) {
                    self.message('Trình duyệt không hỗ trợ lấy vị trí; hãy tự bấm trên bản đồ.');
                    return;
                }

                navigator.geolocation.getCurrentPosition(function (pos) {
                    self.map.setView([pos.coords.latitude, pos.coords.longitude], Math.max(self.zoom, 16));
                    self.place(pos.coords.latitude, pos.coords.longitude, 'Vị trí của bạn');
                }, function () {
                    self.message('Không lấy được vị trí; hãy bấm trực tiếp trên bản đồ.');
                }, { enableHighAccuracy: false, timeout: 8000, maximumAge: 600000 });
            });
        }

        this.ready = true;
    };

    document.addEventListener('DOMContentLoaded', function () {
        var roots = document.querySelectorAll('[data-admin-map]');

        if (roots.length === 0) { return; }

        if (!window.L) {
            roots.forEach(function (root) {
                var status = root.querySelector('[data-admin-map-status]');

                if (status) {
                    status.textContent = 'Không tải được bản đồ (Leaflet CDN), hãy nhập trực tiếp vĩ độ/kinh độ vào hai ô bên cạnh.';
                }
            });

            return;
        }

        var maps = [];

        roots.forEach(function (root) {
            var instance = new AdminMap(root);
            instance.init();
            maps.push(instance);
        });

        /* Form ẩn/tab có thể khiến Leaflet đo sai kích thước lúc đầu, nên khởi tạo lại khi cần. */
        window.addEventListener('load', function () {
            maps.forEach(function (instance) {
                if (!instance.ready) { instance.init(); }
                if (instance.ready && instance.map) { instance.map.invalidateSize(); }
            });
        });
    });
})();
