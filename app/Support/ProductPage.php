<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Dựng bố cục trang chi tiết xe từ DỮ LIỆU, không rẽ nhánh theo mẫu xe.
 *
 * Mọi xe đi qua cùng một khuôn năm nhóm:
 *   Tổng quan → Phiên bản & chi phí → Màu & ảnh thực tế → Thông số → Tư vấn
 *
 * Xe khác nhau chỉ vì dữ liệu khác nhau: có bao nhiêu phiên bản, có ảnh màu
 * không, người nhập đặt những mục gì. Mục tự đặt được xếp vào nhóm theo kiểu
 * mục và từ khoá tiêu đề, khai ở config('catalog.frontend.product_page') — đổi
 * cách xếp là sửa config, không sửa view.
 */
class ProductPage
{
    /** @var array<string, mixed> */
    protected array $cfg;

    /** @param  array<int, array<string, mixed>>  $sections */
    public function __construct(protected Product $product, protected array $sections)
    {
        $this->cfg = (array) config('catalog.frontend.product_page', []);
    }

    /* ── Ảnh ─────────────────────────────────────────────────────────── */

    /**
     * Ảnh xe cho cột trái màn hình đầu: ảnh hero (thường là ảnh xe tách nền).
     * Xe chỉ có banner thì đành dùng banner đầu tiên.
     */
    public function heroImage(): ?string
    {
        if ($this->isVideo()) {
            return catalog_image(data_get($this->product->hero, 'poster'));
        }

        return catalog_image(data_get($this->product->hero, 'src'))
            ?: $this->banners()->first()['src'] ?? null;
    }

    public function heroMobileImage(): ?string
    {
        return $this->isVideo() ? null : catalog_image(data_get($this->product->hero, 'mobile_src'));
    }

    public function isVideo(): bool
    {
        return data_get($this->product->hero, 'type') === 'video';
    }

    /**
     * Banner chiến dịch (ảnh có chữ, khổ ngang). Nằm DƯỚI phần thông tin mua
     * xe để không đẩy giá ra khỏi màn hình đầu. Banner trùng ảnh đang làm ảnh
     * xe ở trên thì bỏ, khỏi lặp.
     *
     * @return Collection<int, array{src: string, label: string}>
     */
    public function banners(): Collection
    {
        $hero = catalog_image(data_get($this->product->hero, 'src'));

        return collect((array) data_get($this->product->hero, 'banners', []))
            ->map(fn ($b) => [
                'src' => catalog_image($b['image'] ?? null),
                'label' => $b['label'] ?? $this->product->name,
            ])
            ->filter(fn ($b) => $b['src'] && $b['src'] !== $hero)
            ->unique('src')
            ->values();
    }

    /* ── Giá ─────────────────────────────────────────────────────────── */

    public function defaultVariant()
    {
        return $this->product->variants->firstWhere('is_default', true) ?? $this->product->variants->first();
    }

    /**
     * Giá "từ" ở màn đầu. Giữ đúng thứ tự cũ: price_from người nhập (thường
     * là giá ưu đãi đang chạy) rồi mới tới giá phiên bản mặc định.
     */
    public function priceFrom(): ?float
    {
        $from = (float) ($this->product->price_from ?: $this->defaultVariant()?->price);

        return $from > 0 ? $from : null;
    }

    /** Giá phiên bản thấp nhất — mốc tính chênh lệch giữa các phiên bản. */
    public function cheapestTrimPrice(): ?float
    {
        $prices = $this->product->variants->pluck('price')->map(fn ($p) => (float) $p)->filter(fn ($p) => $p > 0);

        return $prices->isNotEmpty() ? $prices->min() : null;
    }

    /** Giá niêm yết của chính phiên bản rẻ nhất, chỉ khi cao hơn giá bán. */
    public function priceListed(): ?float
    {
        $from = $this->priceFrom();
        $v = $this->product->variants
            ->filter(fn ($v) => (float) $v->price > 0)
            ->sortBy(fn ($v) => (float) $v->price)
            ->first();

        $listed = (float) ($v?->price_original ?? 0);

        return $from && $listed > $from ? $listed : null;
    }

    /* ── Thông số nổi bật ────────────────────────────────────────────── */

    /**
     * Chỉ số nổi bật đã qua kiểm tra chéo với nội dung chữ của trang.
     *
     * Một con số xuất hiện với HAI đơn vị khác họ (VD "562 kW" ở ô nổi bật,
     * "562 km" trong bài) là dấu hiệu nhập nhầm: không biết bên nào đúng thì
     * không đưa bên nào lên ô nổi bật. Chỉ số thiếu nhãn cũng bỏ.
     *
     * @return Collection<int, array{value: string, unit: string, label: string}>
     */
    public function facts(): Collection
    {
        return $this->highlights()->reject(fn ($h) => $h['conflict'] || $h['label'] === '')->values();
    }

    /**
     * Chỉ số cần người phụ trách đối chiếu nguồn (dùng cho báo cáo/admin).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function unverifiedFacts(): Collection
    {
        return $this->highlights()->filter(fn ($h) => $h['conflict'] || $h['label'] === '')->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    protected function highlights(): Collection
    {
        if (! catalog_feature('highlights')) {
            return collect();
        }

        $text = $this->pageText();

        return collect((array) $this->product->highlights)
            ->map(function ($h) use ($text) {
                $value = trim((string) ($h['value'] ?? ''));
                $unit = trim((string) ($h['unit'] ?? ''));
                $label = trim((string) ($h['label'] ?? ''));

                return [
                    'value' => $value,
                    'unit' => self::normalizeUnit($unit),
                    'label' => Str::ucfirst($label),
                    'conflict' => $value !== '' ? self::conflictingUnit($value, $unit, $text) : null,
                ];
            })
            ->filter(fn ($h) => $h['value'] !== '');
    }

    /** "KW" → "kW", "Km" → "km": đơn vị viết sai hoa thường trông như lỗi gõ. */
    public static function normalizeUnit(string $unit): string
    {
        $map = ['kw' => 'kW', 'kwh' => 'kWh', 'km' => 'km', 'nm' => 'Nm', 'hp' => 'hp', 'ps' => 'PS', 's' => 'giây', 'phút' => 'phút', 'chỗ' => 'chỗ', 'mã lực' => 'mã lực'];

        return $map[mb_strtolower($unit)] ?? $unit;
    }

    /**
     * Trả về đơn vị khác họ đi kèm cùng con số ở chỗ khác trong trang, hoặc
     * null nếu không mâu thuẫn. Chỉ so các đơn vị đo lường xe điện hay nhầm.
     */
    public static function conflictingUnit(string $value, string $unit, string $text): ?string
    {
        $families = [
            'km' => 'distance', 'kw' => 'power', 'hp' => 'power', 'mã lực' => 'power', 'ps' => 'power',
            'kwh' => 'energy', 'nm' => 'torque',
        ];
        $mine = $families[mb_strtolower($unit)] ?? null;

        if ($mine === null || $text === '') {
            return null;
        }

        $num = preg_quote(str_replace(',', '.', $value), '/');
        $num = str_replace('\.', '[\.,]', $num);
        $units = 'km|kwh|kw|hp|mã lực|ps|nm';

        if (! preg_match_all('/(?<![\d\.,])'.$num.'\s*('.$units.')(?![a-zà-ỹ])/iu', $text, $m)) {
            return null;
        }

        foreach ($m[1] as $found) {
            $family = $families[mb_strtolower($found)] ?? null;
            if ($family !== null && $family !== $mine) {
                return $found;
            }
        }

        return null;
    }

    /** Toàn bộ chữ người nhập trên trang, để kiểm tra chéo con số. */
    protected function pageText(): string
    {
        $p = $this->product;
        $parts = [
            $p->tagline,
            data_get($p->hero, 'intro_title'),
            data_get($p->hero, 'intro_body'),
            data_get($p->hero, 'lede'),
            data_get($p->seo, 'description'),
        ];

        foreach ($this->sections as $s) {
            $parts[] = $s['title'] ?? null;
            $parts[] = $s['intro'] ?? null;
            $parts[] = $s['body'] ?? null;
            foreach ((array) ($s['items'] ?? []) as $item) {
                $parts[] = is_array($item) ? implode(' ', array_filter(self::strings($item))) : $item;
            }
            foreach ((array) ($s['rows'] ?? []) as $row) {
                $parts[] = is_array($row) ? implode(' ', array_filter(self::strings($row))) : $row;
            }
        }

        foreach ((array) $p->specs as $group) {
            foreach ((array) ($group['rows'] ?? []) as $row) {
                $parts[] = ($row['label'] ?? '').' '.($row['value'] ?? '');
            }
        }

        return strip_tags(implode(' ', array_filter(array_map(fn ($x) => is_string($x) ? $x : null, $parts))));
    }

    /** Bỏ khoảng trắng và ký tự vô hình (U+200B, U+FEFF) dính ở hai đầu tên. */
    public static function cleanName(?string $name): string
    {
        return (string) preg_replace('/^[\s\x{200B}\x{FEFF}]+|[\s\x{200B}\x{FEFF}]+$/u', '', (string) $name);
    }

    /* ── Phiên bản ───────────────────────────────────────────────────── */

    /**
     * Bảng so sánh phiên bản: dòng khác nhau hiện theo từng bản, dòng giống
     * nhau gom thành "Cả N phiên bản" hiện một lần.
     *
     * @return array{variants: Collection, rows: array<int, array>, shared: array<int, string>, base: ?float}
     */
    public function trims(): array
    {
        $variants = $this->product->variants->values();
        $base = $this->cheapestTrimPrice();

        $num = fn ($v, int $dec) => rtrim(rtrim(number_format((float) $v, $dec, ',', '.'), '0'), ',');

        // Dòng dữ liệu có cấu trúc: nhãn → giá trị theo từng bản.
        $candidates = [
            'Quãng đường (NEDC)' => fn ($v) => $v->range_km ? $num($v->range_km, 1).' km' : null,
            'Dung lượng pin' => fn ($v) => $v->battery_kwh ? $num($v->battery_kwh, 2).' kWh' : null,
        ];

        $rows = [];
        $shared = [];

        foreach ($candidates as $label => $get) {
            $values = $variants->map($get);
            if ($values->filter()->isEmpty()) {
                continue;
            }
            if ($variants->count() > 1 && $values->unique()->count() === 1) {
                $shared[] = $label.' '.$values->first();
            } else {
                $rows[] = ['label' => $label, 'values' => $values->all()];
            }
        }

        // Ghi chú tự do "Giá thuê pin. 174 mã lực, quãng đường 480 km…" tách
        // theo câu; câu có ở MỌI bản là đặc điểm chung, còn lại là khác biệt.
        $notes = $variants->map(fn ($v) => collect(preg_split('/(?<=[\.;])\s+/u', trim((string) $v->note)))
            ->map(fn ($s) => trim($s, " \t\n\r\0\x0B.;"))
            ->filter()
            ->values());

        $common = $variants->count() > 1
            ? $notes->reduce(fn ($carry, $n) => $carry === null ? $n : $carry->intersect($n))
            : collect();

        foreach ($common ?? [] as $c) {
            $shared[] = $c;
        }

        $diffNotes = $notes->map(fn ($n) => $n->diff($common ?? collect())->values()->all());

        return [
            'variants' => $variants,
            'rows' => $rows,
            'notes' => $diffNotes->all(),
            'shared' => array_values(array_unique($shared)),
            'base' => $base,
        ];
    }

    /* ── Nhóm mục ────────────────────────────────────────────────────── */

    /**
     * Xếp mục tự đặt vào nhóm. Thứ tự giữ nguyên thứ tự người nhập trong
     * từng nhóm.
     *
     * @return array{overview: array, library: array, media: array, specs: array, advice: array}
     */
    public function groups(): array
    {
        $out = ['overview' => [], 'library' => [], 'media' => [], 'specs' => [], 'advice' => []];
        $byType = (array) ($this->cfg['section_groups'] ?? []);
        $photoLayouts = (array) ($this->cfg['library_layouts'] ?? []);
        $seen = $this->usedImages();

        foreach ($this->sections as $s) {
            $type = $s['type'] ?? 'media';
            $layout = $s['layout'] ?? 'cols-3';
            $group = $this->libraryGroupFor($s['title'] ?? '');

            if ($type === 'media' && $group && in_array($layout, $photoLayouts, true)) {
                $items = collect($s['items'] ?? [])
                    ->filter(fn ($i) => $src = catalog_image($i['image'] ?? null))
                    ->reject(function ($i) use (&$seen) {
                        $src = catalog_image($i['image'] ?? null);
                        if (isset($seen[$src])) {
                            return true;
                        }
                        $seen[$src] = true;

                        return false;
                    })
                    ->values();

                if ($items->isEmpty()) {
                    continue;
                }

                $key = Str::slug($group);
                $out['library'][$key] ??= ['label' => $group, 'anchors' => [], 'items' => collect()];
                $out['library'][$key]['items'] = $out['library'][$key]['items']->concat($items);
                if (filled($s['title'] ?? null)) {
                    $out['library'][$key]['anchors'][] = Str::slug($s['title']);
                }

                continue;
            }

            $out[$byType[$type] ?? 'media'][] = $s;
        }

        return $out;
    }

    /**
     * Ảnh đã dùng ở màn đầu (ảnh xe) — thư viện không lặp lại.
     *
     * @return array<string, true>
     */
    protected function usedImages(): array
    {
        $hero = catalog_image(data_get($this->product->hero, 'src'));

        return $hero ? [$hero => true] : [];
    }

    protected function libraryGroupFor(string $title): ?string
    {
        $title = mb_strtolower($title);

        foreach ((array) ($this->cfg['library_groups'] ?? []) as $label => $keywords) {
            foreach ((array) $keywords as $kw) {
                if ($kw !== '' && str_contains($title, mb_strtolower($kw))) {
                    return $label;
                }
            }
        }

        return null;
    }

    /**
     * Các giá trị chuỗi ở cấp một của mảng (bỏ mảng lồng, số, null).
     *
     * @param  array<mixed>  $a
     * @return array<int, string>
     */
    protected static function strings(array $a): array
    {
        return array_values(array_filter($a, 'is_string'));
    }
}
