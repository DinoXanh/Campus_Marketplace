/**
 * Bản đồ điểm hẹn (Giai đoạn 5) - Leaflet + OpenStreetMap, ghim đúng phiên bản qua CDN.
 *
 * Chỉ chạy khi modal chứa bộ chọn được mở (Leaflet cần invalidateSize khi container vừa thoát
 * khỏi display:none). Ba đường chọn điểm đều ghi vào cùng bộ input ẩn trong form:
 *  - điểm gợi ý  => meeting_point_id;
 *  - bấm tự do   => free_latitude/free_longitude, meeting_point_id bị xóa;
 *  - "Gần tôi"   => getCurrentPosition MỘT LẦN để căn giữa bản đồ, không lưu, không watchPosition.
 *
 * Bán kính quanh trường chỉ dùng để báo sớm trên giao diện; Controller kiểm tra lại bằng Haversine
 * trước khi tạo điểm CUSTOM.
 */
(function () {
    'use strict';

    var MIN_MAP_SIZE = 200;

    function toNumber(value) {
        var n = parseFloat(value);
        return Number.isFinite(n) ? n : null;
    }

    /** Haversine tính khoảng cách hai tọa độ (mét) - cùng công thức phía server dùng. */
    function distanceMeters(lat1, lng1, lat2, lng2) {
        var rad = Math.PI / 180;
        var dLat = (lat2 - lat1) * rad;
        var dLng = (lng2 - lng1) * rad;
        var a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
            Math.cos(lat1 * rad) * Math.cos(lat2 * rad) *
            Math.sin(dLng / 2) * Math.sin(dLng / 2);

        return 6371000 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function field(root, name) {
        return root.querySelector('[data-map-' + name + ']');
    }

    /**
     * Escape ký tự HTML. Tên và mô tả điểm hẹn do quản trị viên nhập, đi qua dataset rồi vào
     * popup của Leaflet bằng innerHTML, nên phải escape tại chỗ chứ không tin dữ liệu từ DB.
     */
    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function SquarePicker(root) {
        this.root = root;
        this.canvas = field(root, 'canvas');
        this.status = field(root, 'status');
        this.selectedLine = field(root, 'selected');
        this.pointInput = field(root, 'point-input');
        this.freeLat = field(root, 'free-lat');
        this.freeLng = field(root, 'free-lng');

        this.campusLat = toNumber(root.dataset.campusLat);
        this.campusLng = toNumber(root.dataset.campusLng);
        this.zoom = parseInt(root.dataset.zoom || '16', 10);
        this.radius = parseInt(root.dataset.radius || '1500', 10);
        this.markers = {};
        this.freeMarker = null;
        this.ready = false;
    }

    /** Marker vuông theo design system: nền xanh nhạt, viền xanh, không bo góc. */
    SquarePicker.prototype.icon = function (active) {
        return L.divIcon({
            className: 'map-marker' + (active ? ' is-active' : ''),
            html: '<span class="map-marker-box"></span>',
            iconSize: [18, 18],
            iconAnchor: [9, 9],
            popupAnchor: [0, -12]
        });
    };

    SquarePicker.prototype.message = function (text) {
        if (this.status) { this.status.textContent = text; }
    };

    SquarePicker.prototype.labelSelected = function (text) {
        if (!this.selectedLine) { return; }

        this.selectedLine.textContent = text === null ? '' : ('Đã chọn: ' + text);
        this.selectedLine.hidden = text === null;
    };

    /** Nút trong danh sách bên bản đồ phải sáng lên theo điểm đang chọn, kể khi bấm marker. */
    SquarePicker.prototype.markPicked = function (pointId) {
        this.root.querySelectorAll('[data-map-point]').forEach(function (button) {
            button.classList.toggle('is-picked', String(button.dataset.mapPoint) === String(pointId));
        });
    };

    /** Ghi một điểm gợi ý của trường vào form. */
    SquarePicker.prototype.usePoint = function (point) {
        this.pointInput.value = String(point.pointId);
        this.freeLat.value = '';
        this.freeLng.value = '';

        if (this.freeMarker) {
            this.map.removeLayer(this.freeMarker);
            this.freeMarker = null;
        }

        this.labelSelected(point.name + ' - ' + (point.type || 'điểm trường gợi ý'));

        Object.keys(this.markers).forEach(function (id) {
            this.markers[id].setIcon(this.icon(id === String(point.pointId)));
        }, this);

        this.markPicked(point.pointId);

        this.message('Đã chọn điểm hẹn "' + point.name + '".');
    };

    /** Ghi một vị trí tự do (sẽ thành meeting_points.is_suggested = 0, point_type = CUSTOM). */
    SquarePicker.prototype.useFree = function (lat, lng) {
        this.pointInput.value = '';
        this.freeLat.value = lat.toFixed(6);
        this.freeLng.value = lng.toFixed(6);

        var position = [lat, lng];

        if (this.freeMarker) {
            this.freeMarker.setLatLng(position);
        } else {
            this.freeMarker = L.marker(position, {
                icon: this.icon(true),
                title: 'Điểm hẹn tự chọn'
            }).addTo(this.map).bindPopup('Điểm hẹn tự chọn bạn vừa bấm trên bản đồ.');
        }

        Object.keys(this.markers).forEach(function (id) {
            this.markers[id].setIcon(this.icon(false));
        }, this);

        this.markPicked('');

        var label = lat.toFixed(5) + ', ' + lng.toFixed(5);

        if (this.campusLat === null || this.campusLng === null) {
            this.labelSelected('điểm tự do ' + label);
            return;
        }

        var away = Math.round(distanceMeters(this.campusLat, this.campusLng, lat, lng));

        this.labelSelected('điểm tự do ' + label);

        // Viết số theo kiểu tiếng Việt (dấu chấm phân cách nghìn) cho khớp với thông báo phía server.
        var nf = function (n) { return n.toLocaleString('vi-VN'); };

        this.message(away <= this.radius
            ? 'Điểm tự do cách trường ' + nf(away) + ' m (trong bán kính ' + nf(this.radius) + ' m).'
            : 'Điểm tự do cách trường ' + nf(away) + ' m, vượt bán kính ' + nf(this.radius) +
                ' m - server sẽ yêu cầu chọn điểm khác.');
    };

    SquarePicker.prototype.syncFromForm = function () {
        var pointId = (this.pointInput.value || '').trim();

        if (pointId !== '' && this.markers[pointId]) {
            this.usePoint(this.markers[pointId].cmData);
            return;
        }

        var lat = toNumber(this.freeLat.value);
        var lng = toNumber(this.freeLng.value);

        if (lat !== null && lng !== null) {
            this.useFree(lat, lng);
        }
    };

    SquarePicker.prototype.init = function () {
        if (this.ready || !window.L || !this.canvas) { return; }

        if (this.canvas.offsetWidth < MIN_MAP_SIZE || this.canvas.offsetHeight < MIN_MAP_SIZE) { return; }

        var center = (this.campusLat !== null && this.campusLng !== null)
            ? [this.campusLat, this.campusLng]
            : [10.762622, 106.660172];

        this.map = L.map(this.canvas, {
            center: center,
            zoom: this.zoom,
            // Cuộn chuột qua bản đồ không được làm lạc cả trang (điểm hẹn nằm giữa biểu mẫu),
            // vẫn kéo để di chuyển và phóng to/thu nhỏ bằng nút +/- hoặc bàn phím.
            scrollWheelZoom: false,
            worldCopyJump: true
        });

        L.tileLayer(this.root.dataset.tile || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: this.root.dataset.attribution || '',
            maxZoom: 19
        }).addTo(this.map);

        if (this.campusLat !== null && this.campusLng !== null) {
            L.circle([this.campusLat, this.campusLng], {
                radius: this.radius,
                color: '#1d4ed8',
                weight: 1,
                fillOpacity: 0.05,
                interactive: false
            }).addTo(this.map);
        }

        var self = this;

        this.root.querySelectorAll('[data-map-point]').forEach(function (button) {
            var lat = toNumber(button.dataset.lat);
            var lng = toNumber(button.dataset.lng);

            if (lat === null || lng === null) { return; }

            var data = {
                pointId: button.dataset.mapPoint,
                name: button.dataset.name || 'Điểm hẹn',
                type: button.dataset.type || ''
            };

            var marker = L.marker([lat, lng], { icon: self.icon(false), title: data.name })
                .addTo(self.map)
                .bindPopup(self.popupHtml(data, button.dataset.desc));

            marker.cmData = data;
            marker.on('click', function () { self.usePoint(data); });
            self.markers[data.pointId] = marker;

            button.addEventListener('click', function () {
                self.usePoint(data);
                self.map.setView([lat, lng], Math.max(self.zoom, 16));
                marker.openPopup();
            });
        });

        this.map.on('click', function (event) {
            self.useFree(event.latlng.lat, event.latlng.lng);
        });

        var near = field(self.root, 'near');

        if (near) {
            near.addEventListener('click', function () {
                if (!navigator.geolocation) {
                    self.message('Trình duyệt không hỗ trợ lấy vị trí; hãy tự bấm trên bản đồ.');
                    return;
                }

                self.message('Đang xin vị trí hiện tại (chỉ một lần, không lưu)...');

                // getCurrentPosition (không phải watchPosition): lấy một lần để căn bản đồ, không ghi log.
                navigator.geolocation.getCurrentPosition(function (pos) {
                    self.map.setView([pos.coords.latitude, pos.coords.longitude], Math.max(self.zoom, 16));
                    self.message('Đã căn bản đồ tới vị trí của bạn; hãy bấm điểm hẹn muốn gặp.');
                }, function () {
                    self.message('Không lấy được vị trí; bạn vẫn chọn điểm bằng cách bấm trên bản đồ.');
                }, { enableHighAccuracy: false, timeout: 8000, maximumAge: 600000 });
            });
        }

        var recenter = field(self.root, 'recenter');

        if (recenter && this.campusLat !== null && this.campusLng !== null) {
            recenter.addEventListener('click', function () {
                self.map.setView([self.campusLat, self.campusLng], self.zoom);
            });
        }

        this.ready = true;
        this.syncFromForm();
    };

    SquarePicker.prototype.popupHtml = function (data, desc) {
        var html = '<strong>' + escapeHtml(data.name) + '</strong>';

        if (data.type) {
            html += '<br><span class="map-popup-type">' + escapeHtml(data.type) + '</span>';
        }

        if (desc) {
            html += '<br><span class="map-popup-desc">' + escapeHtml(desc) + '</span>';
        }

        return html;
    };

    /** Leaflet chỉ đo đúng kích thước container khi nó đã hiển thị, nên init muộn khi modal mở. */
    function reveal(picker) {
        picker.init();

        if (picker.ready) {
            picker.map.invalidateSize();
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        var pickers = [];

        document.querySelectorAll('[data-map]').forEach(function (root) {
            var picker = new SquarePicker(root);
            var backdrop = root.closest('.modal-backdrop');

            pickers.push(picker);

            // Không có Leaflet (CDN chặn) thì danh sách điểm gợi ý vẫn phải chọn được bằng nút.
            if (!window.L) {
                root.querySelectorAll('[data-map-point]').forEach(function (button) {
                    button.addEventListener('click', function () {
                        picker.pointInput.value = button.dataset.mapPoint;
                        picker.freeLat.value = '';
                        picker.freeLng.value = '';
                        picker.markPicked(button.dataset.mapPoint);
                        picker.labelSelected((button.dataset.name || 'Điểm hẹn') + ' - điểm trường gợi ý');
                    });
                });

                if (picker.canvas) { picker.canvas.remove(); }
                picker.message('Không tải được bản đồ; vẫn chọn được điểm hẹn gợi ý trong danh sách.');

                return;
            }

            if (!backdrop) {
                reveal(picker);
                return;
            }

            new MutationObserver(function () {
                if (!backdrop.hidden) { reveal(picker); }
            }).observe(backdrop, { attributes: true, attributeFilter: ['hidden'] });

            if (!backdrop.hidden) { reveal(picker); }
        });
    });
})();
