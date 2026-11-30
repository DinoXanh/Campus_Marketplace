<?php

namespace App\Services;

use App\Core\Request;
use App\Models\Category;
use App\Models\MeetPoint;
use App\Models\Product;

/**
 * Bộ lọc tìm kiếm của trang /products.
 *
 * Lớp này chỉ chuẩn hóa input từ URL (chuỗi -> số, loại giá trị không hợp lệ) và sinh lại
 * query string cho liên kết, phân trang, chip "đang lọc". Việc lọc thật nằm trong
 * sp_search_products để app và DB cùng một quy tắc.
 */
final class SearchFilters
{
    /** Cách sắp xếp người dùng chọn -> giá trị p_sort của sp_search_products. */
    public const SORTS = [
        'new' => 'Mới nhất',
        'price_asc' => 'Giá tăng dần',
        'price_desc' => 'Giá giảm dần',
        'near' => 'Gần tôi nhất',
        'popular' => 'Được yêu thích nhiều',
    ];

    /** Bán mỗi trang của trang danh sách. */
    public const PER_PAGE = 12;

    /**
     * Trần số trang: tổng số bài chỉ biết sau khi sp_search_products chạy (cột total_count nằm
     * trong dòng trả về) nên không clamp theo total được; trần này giữ cho OFFSET không vượt
     * 6000 dòng dù URL bị sửa tay.
     */
    public const MAX_PAGE = 500;

    /** @var array<string, mixed> */
    private array $filters;

    /** @var array<string, mixed>|null ảnh chụp điểm hẹn tham chiếu, xem reference() */
    private ?array $reference = null;

    private bool $referenceLoaded = false;

    /**
     * @param array<string, mixed> $filters
     */
    private function __construct(array $filters)
    {
        $this->filters = $filters;
    }

    /**
     * Đọc bộ lọc từ query string. Giá trị sai kiểu bị bỏ qua thay vì báo lỗi: trang tìm kiếm
     * phải thân thiện khi người dùng dán URL cũ hoặc tự sửa link.
     */
    public static function fromRequest(Request $request): self
    {
        $conditions = [];

        foreach ((array) $request->query('cond', []) as $value) {
            $candidate = strtoupper(trim((string) $value));

            if (array_key_exists($candidate, Product::CONDITION_LABELS) && !in_array($candidate, $conditions, true)) {
                $conditions[] = $candidate;
            }
        }

        $sort = (string) $request->query('sort', 'new');

        return new self([
            'q' => mb_substr((string) $request->query('q', ''), 0, 200),
            'cat' => max(0, (int) $request->query('cat', 0)),
            'min' => self::price($request->query('min')),
            'max' => self::price($request->query('max')),
            'cond' => $conditions,
            'sort' => array_key_exists($sort, self::SORTS) ? $sort : 'new',
            // Điểm tham chiếu cho khoảng cách: chọn trong danh sách điểm hẹn của trường
            'point' => max(0, (int) $request->query('point', 0)),
            'lat' => self::coordinate($request->query('lat')),
            'lng' => self::coordinate($request->query('lng')),
            'radius' => self::radius($request->query('radius')),
            'seller' => max(0, (int) $request->query('seller', 0)),
            // Chỉ dùng cho trang quản trị/nghiệm thu; mặc định tìm bài Đang bán còn hạn
            'status' => self::normalizeStatuses((string) $request->query('status', '')),
            'page' => max(1, (int) $request->query('page', 1)),
        ]);
    }

    /**
     * Giá "150.000", "150,000", "150000" -> 150000; số âm và chữ bị coi là không có giá trị.
     */
    private static function price(mixed $value): ?int
    {
        $text = trim((string) ($value ?? ''));

        if ($text === '') {
            return null;
        }

        // Chỉ nhận định dạng số VND: 150000, 150.000, 150,000. Số âm hoặc có chữ -> bỏ qua bộ lọc
        if (preg_match('/^\d{1,3}([.,]\d{3})*$|^\d+$/', $text) !== 1) {
            return null;
        }

        return (int) preg_replace('/[^0-9]/', '', $text);
    }

    /** Tọa độ dạng "10.7626"; ngoài khoảng hợp lệ thì coi như không có. */
    private static function coordinate(mixed $value): ?float
    {
        $text = trim((string) ($value ?? ''));

        if ($text === '' || !is_numeric($text)) {
            return null;
        }

        $number = (float) $text;

        if (abs($number) > 90) {
            return null;
        }

        return round($number, 6);
    }

    /** Khoảng cách tối đa tính theo km, chỉ nhận vài mốc cố định để URL gọn. */
    private static function radius(mixed $value): ?float
    {
        $allowed = [1.0, 2.0, 5.0, 10.0];
        $number = (float) trim((string) ($value ?? ''));

        foreach ($allowed as $option) {
            if (abs($number - $option) < 0.0001) {
                return $option;
            }
        }

        return null;
    }

    /**
     * Danh sách trạng thái đưa vào p_statuses. Mặc định chỉ SELLING; người dùng phổ thông
     * không thấy bài ẩn / đã bán / hết hạn.
     */
    private static function normalizeStatuses(string $raw): string
    {
        $wanted = array_values(array_filter(
            array_map(static fn (string $item): string => strtoupper(trim($item)), explode(',', $raw)),
            static fn (string $item): bool => in_array($item, Product::STATUSES, true)
        ));

        return $wanted === [] ? 'SELLING' : implode(',', $wanted);
    }

    public function keyword(): string
    {
        return (string) $this->filters['q'];
    }

    public function categoryId(): int
    {
        return (int) $this->filters['cat'];
    }

    public function minPrice(): ?int
    {
        return $this->filters['min'];
    }

    public function maxPrice(): ?int
    {
        return $this->filters['max'];
    }

    /** @return array<int, string> */
    public function conditions(): array
    {
        return (array) $this->filters['cond'];
    }

    public function hasCondition(string $condition): bool
    {
        return in_array($condition, (array) $this->filters['cond'], true);
    }

    public function sort(): string
    {
        return (string) $this->filters['sort'];
    }

    public function sortLabel(): string
    {
        return self::SORTS[$this->sort()];
    }

    public function pointId(): int
    {
        return (int) $this->filters['point'];
    }

    public function radiusKm(): ?float
    {
        return $this->filters['radius'];
    }

    public function sellerId(): int
    {
        return (int) $this->filters['seller'];
    }

    public function statuses(): string
    {
        return (string) $this->filters['status'];
    }

    public function page(): int
    {
        return min((int) $this->filters['page'], self::MAX_PAGE);
    }

    public function perPage(): int
    {
        return self::PER_PAGE;
    }

    public function offset(): int
    {
        return ($this->page() - 1) * self::PER_PAGE;
    }

    /** Tọa độ tham chiếu để tính khoảng cách; null khi chưa chọn điểm hẹn. */
    public function reference(): ?array
    {
        if ($this->referenceLoaded) {
            return $this->reference;
        }

        $this->referenceLoaded = true;
        $pointId = $this->pointId();
        $this->reference = $pointId > 0 ? MeetPoint::find($pointId) : null;

        return $this->reference;
    }

    public function latitude(): ?float
    {
        $reference = $this->reference();

        return $reference === null ? null : (float) $reference['latitude'];
    }

    public function longitude(): ?float
    {
        $reference = $this->reference();

        return $reference === null ? null : (float) $reference['longitude'];
    }

    /**
     * Sắp xếp "gần nhất" chỉ dùng được khi có tọa độ tham chiếu; không thì fallback về mới nhất
     * để người dùng bấm phải vẫn thấy kết quả hợp lý.
     */
    public function procedureSort(): string
    {
        $sort = $this->sort();

        if ($sort === 'near' && ($this->latitude() === null || $this->longitude() === null)) {
            return 'new';
        }

        return $sort === 'near' ? 'distance' : $sort;
    }

    /** Có bộ lọc nào đang bật ngoài trang hiện tại không? */
    public function hasAny(): bool
    {
        return $this->keyword() !== ''
            || $this->categoryId() > 0
            || $this->minPrice() !== null
            || $this->maxPrice() !== null
            || $this->conditions() !== []
            || $this->pointId() > 0
            || $this->radiusKm() !== null
            || $this->sellerId() > 0
            || $this->sort() !== 'new';
    }

    /**
     * Query string cho liên kết giữ nguyên bộ lọc (bỏ giá trị rỗng để URL gọn).
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public function query(array $overrides = []): array
    {
        $query = [
            'q' => $this->keyword() === '' ? null : $this->keyword(),
            'cat' => $this->categoryId() > 0 ? $this->categoryId() : null,
            'min' => $this->minPrice(),
            'max' => $this->maxPrice(),
            'cond' => $this->conditions() === [] ? null : $this->conditions(),
            'sort' => $this->sort() === 'new' ? null : $this->sort(),
            'point' => $this->pointId() > 0 ? $this->pointId() : null,
            'radius' => $this->radiusKm(),
            'seller' => $this->sellerId() > 0 ? $this->sellerId() : null,
            'status' => $this->statuses() === 'SELLING' ? null : $this->statuses(),
            'page' => $this->page() > 1 ? $this->page() : null,
        ];

        foreach ($overrides as $key => $value) {
            $query[$key] = $value;
        }

        return array_filter($query, static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);
    }

    /**
     * Chip "đang lọc": mỗi chip có nhãn và query còn lại sau khi bỏ chính bộ lọc đó.
     *
     * @return array<int, array<string, mixed>>
     */
    public function chips(): array
    {
        $chips = [];

        if ($this->keyword() !== '') {
            $chips[] = ['label' => 'Từ khóa: ' . $this->keyword(), 'query' => $this->query(['q' => null, 'page' => null])];
        }

        if ($this->categoryId() > 0) {
            $category = Category::find($this->categoryId());

            $chips[] = [
                'label' => 'Danh mục: ' . (string) ($category === null ? '#' . $this->categoryId() : $category['full_path']),
                'query' => $this->query(['cat' => null, 'page' => null]),
            ];
        }

        if ($this->minPrice() !== null || $this->maxPrice() !== null) {
            $label = $this->minPrice() === null
                ? 'Dưới ' . money($this->maxPrice())
                : ($this->maxPrice() === null
                    ? 'Từ ' . money($this->minPrice())
                    : money($this->minPrice()) . ' - ' . money($this->maxPrice()));

            $chips[] = ['label' => 'Giá: ' . $label, 'query' => $this->query(['min' => null, 'max' => null, 'page' => null])];
        }

        foreach ($this->conditions() as $condition) {
            $chips[] = [
                'label' => Product::CONDITION_LABELS[$condition],
                'query' => $this->query([
                    'cond' => array_values(array_filter($this->conditions(), static fn (string $item): bool => $item !== $condition)),
                    'page' => null,
                ]),
            ];
        }

        if ($this->pointId() > 0) {
            $reference = $this->reference();
            $suffix = $this->radiusKm() === null ? '' : ' trong ' . rtrim((string) $this->radiusKm(), '0') . ' km';

            $chips[] = [
                'label' => 'Gần ' . (string) ($reference === null ? '#' . $this->pointId() : $reference['name']) . $suffix,
                'query' => $this->query(['point' => null, 'radius' => null, 'page' => null]),
            ];
        }

        if ($this->sort() !== 'new') {
            $chips[] = ['label' => 'Sắp xếp: ' . $this->sortLabel(), 'query' => $this->query(['sort' => null, 'page' => null])];
        }

        return $chips;
    }

    /** JSON bộ lọc ghi vào search_history.filters (thủ tục yêu cầu chuỗi JSON, mặc định '{}'). */
    public function asJson(): string
    {
        $payload = $this->query();
        unset($payload['page']);

        return json_encode((object) $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }
}
