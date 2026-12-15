<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Chữ "tháng hiện tại" cho trang xe — để trang đích khớp quảng cáo
 * "Giá VinFast VF 5 Tháng 12" mà không ai phải sửa tay mỗi tháng.
 *
 * Tháng tính ở mỗi request, không cache: HTML trang xe không qua lớp cache
 * nào (no-cache, Cloudflare DYNAMIC), nên 00:00 ngày 1 là đổi ngay.
 */
class MonthlyOffer
{
    /** "Tháng 12" — dùng cho token {thang} và đuôi title. */
    public static function short(): string
    {
        return 'Tháng '.static::now()->month;
    }

    /** "tháng 12/2026" — dùng cho nhãn giá đầu trang và đầu description. */
    public static function long(): string
    {
        $now = static::now();

        return 'tháng '.$now->month.'/'.$now->year;
    }

    /** Giới hạn ô SEO trong admin (SeoSection) và độ dài Google hiển thị. */
    public const TITLE_MAX = 70;

    public const DESCRIPTION_MAX = 160;

    /**
     * Bật theo `catalog.features.monthly_offer` và chỉ cho xe — phụ kiện
     * không có trang đích quảng cáo, chèn tháng vào chỉ làm rối.
     */
    public static function appliesTo(Product $product): bool
    {
        if (! Catalog::feature('monthly_offer')) {
            return false;
        }

        $accessories = config('catalog.frontend.accessory_category');

        return ! $accessories || $product->category?->slug !== $accessories;
    }

    /** Thay token {thang} (không phân biệt hoa thường) bằng "Tháng 12". */
    public static function fill(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        return preg_replace('/\{thang\}/iu', static::short(), $text);
    }

    /**
     * <title> trang xe:
     *  - ô SEO có {thang} → chỉ thay token;
     *  - ô SEO tự gõ không token → thêm " – Tháng 12" nếu còn chỗ, hết chỗ
     *    thì giữ nguyên câu người bán đã viết;
     *  - ô SEO trống → "Giá {tên} Tháng 12 – {site}", dài quá thì bỏ tên site.
     */
    public static function title(Product $product): string
    {
        $site = catalog_setting('site_name', config('app.name'));
        $custom = trim((string) data_get($product->seo, 'title'));

        if (! static::appliesTo($product)) {
            return $custom !== '' ? $custom : trim($product->name).' — '.$site;
        }

        if ($custom !== '') {
            return static::withMonth($custom);
        }

        $base = 'Giá '.trim($product->name).' '.static::short();
        $full = $base.' – '.$site;

        return mb_strlen($full) <= static::TITLE_MAX ? $full : $base;
    }

    /**
     * Meta description trang xe. Nguồn giữ đúng thứ tự cũ: ô SEO → tagline
     * → đoạn mở đầu hero. Không token thì mở đầu bằng "Giá tháng 12/2026: "
     * — phần tháng nằm đầu nên cắt đuôi không bao giờ mất nó.
     */
    public static function description(Product $product): ?string
    {
        $intro = trim(strip_tags((string) data_get($product->hero, 'intro_body')));

        if (! static::appliesTo($product)) {
            // Giữ đúng hành vi trước khi có tính năng này.
            return data_get($product->seo, 'description')
                ?: $product->tagline
                ?: Str::limit($intro, static::DESCRIPTION_MAX, '…')
                ?: null;
        }

        return static::describe(
            data_get($product->seo, 'description') ?: $product->tagline ?: $intro ?: null,
            static::offersFor($product),
        );
    }

    /** Khoá trong bảng settings — trang admin "Ưu đãi tháng" ghi vào đây. */
    public const SETTING = 'monthly_offers';

    /**
     * Mọi ưu đãi người bán đã nhập, đã chuẩn hoá. Dòng hỏng (thiếu nội dung,
     * ngày không đọc được) bị bỏ qua thay vì làm vỡ trang xe.
     *
     * @return array<int, array{text: string, starts_on: Carbon, ends_on: Carbon, product_ids: array<int, int>, active: bool}>
     */
    public static function all(): array
    {
        $rows = catalog_setting(static::SETTING, []);
        $offers = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            if (! is_array($row) || blank($text = trim((string) ($row['text'] ?? '')))) {
                continue;
            }

            try {
                $starts = Carbon::createFromFormat('!Y-m-d', (string) ($row['starts_on'] ?? ''), static::tz());
                $ends = Carbon::createFromFormat('!Y-m-d', (string) ($row['ends_on'] ?? ''), static::tz());
            } catch (\Throwable) {
                continue;
            }

            if (! $starts || ! $ends) {
                continue;
            }

            $offers[] = [
                'text' => $text,
                'starts_on' => $starts->startOfDay(),
                'ends_on' => $ends->endOfDay(),
                'product_ids' => array_values(array_map('intval', array_filter((array) ($row['product_ids'] ?? []), 'is_numeric'))),
                'active' => (bool) ($row['active'] ?? true),
            ];
        }

        return $offers;
    }

    /** Còn hiệu lực: đang bật và hôm nay nằm trong [từ ngày, hết ngày kết thúc]. */
    public static function isActive(array $offer): bool
    {
        $now = static::now();

        return $offer['active'] && $now->gte($offer['starts_on']) && $now->lte($offer['ends_on']);
    }

    /**
     * Ưu đãi hiện ở một xe: tối đa 1 riêng (gán đúng xe này) đứng trước và
     * 1 chung (không gán xe nào). Nhiều cái cùng loại thì cái sắp hết hạn
     * thắng — khách cần biết cái gấp nhất.
     *
     * @return array<int, array{text: string, ends_on: string, until: string}>
     */
    public static function offersFor(Product $product): array
    {
        if (! static::appliesTo($product)) {
            return [];
        }

        $active = collect(static::all())->filter(fn (array $o) => static::isActive($o));

        $pick = fn ($list) => $list
            ->sortBy(fn (array $o, int $i) => [$o['ends_on']->timestamp, $i])
            ->first();

        $own = $pick($active->filter(fn (array $o) => in_array((int) $product->getKey(), $o['product_ids'], true)));
        $shared = $pick($active->filter(fn (array $o) => $o['product_ids'] === []));

        return collect([$own, $shared])
            ->filter()
            ->map(fn (array $o) => [
                'text' => $o['text'],
                'ends_on' => $o['ends_on']->toDateString(),
                'until' => static::until($o['ends_on']),
            ])
            ->values()
            ->all();
    }

    /** Số ngày đầu tháng còn nhắc sửa chữ tháng trong quảng cáo. */
    public const REMIND_FIRST_DAYS = 3;

    /** Ưu đãi hết hạn trong chừng này ngày tới thì nhắc. */
    public const REMIND_EXPIRING_DAYS = 3;

    /**
     * Việc người bán cần làm, cho widget trên Dashboard:
     *  - 3 ngày đầu tháng: website đã tự đổi tháng, quảng cáo thì chưa;
     *  - ưu đãi đang chạy sắp hết hạn trong 3 ngày.
     * Rỗng = không có gì cần nhắc, widget ẩn hẳn.
     *
     * @return array<int, array{type: string, text: string}>
     */
    public static function reminders(): array
    {
        if (! Catalog::feature('monthly_offer')) {
            return [];
        }

        $now = static::now();
        $items = [];

        if ($now->day <= static::REMIND_FIRST_DAYS) {
            $previous = 'Tháng '.$now->copy()->subMonthNoOverflow()->month;

            $items[] = [
                'type' => 'month',
                'text' => 'Đã sang '.static::short().': kiểm tra quảng cáo Google Ads còn ghi "'.$previous.'" và nhập ưu đãi tháng mới.',
            ];
        }

        $limit = $now->copy()->addDays(static::REMIND_EXPIRING_DAYS)->endOfDay();

        foreach (static::all() as $offer) {
            if (static::isActive($offer) && $offer['ends_on']->lte($limit)) {
                $items[] = [
                    'type' => 'expiring',
                    'text' => $offer['text'].': hết hạn '.static::until($offer['ends_on']),
                ];
            }
        }

        return $items;
    }

    /** "31/12", hoặc "10/02/2029" khi khác năm hiện tại. */
    public static function until(Carbon $date): string
    {
        return $date->year === static::now()->year ? $date->format('d/m') : $date->format('d/m/Y');
    }

    /** <title> trang /san-pham: cùng quy tắc với xe, nguồn là Cài đặt. */
    public static function listingTitle(?string $custom, string $fallback): string
    {
        $custom = trim((string) $custom);

        if (! Catalog::feature('monthly_offer')) {
            return $custom !== '' ? $custom : $fallback;
        }

        if ($custom !== '') {
            return static::withMonth($custom);
        }

        $full = 'Giá xe '.catalog_setting('site_name', config('app.name')).' '.static::short().' – Bảng giá lăn bánh';

        return mb_strlen($full) <= static::TITLE_MAX ? $full : 'Giá xe '.static::short().' – Bảng giá lăn bánh';
    }

    public static function listingDescription(?string $custom): ?string
    {
        $custom = trim((string) $custom) ?: null;

        return Catalog::feature('monthly_offer') ? static::describe($custom) : $custom;
    }

    protected static function withMonth(string $title): string
    {
        if (preg_match('/\{thang\}/iu', $title)) {
            return static::fill($title);
        }

        // Người bán tự gõ sẵn "Tháng 12" → không nối thêm lần nữa, chỉ đổi
        // sang tháng hiện tại để sang tháng mới không bị cũ.
        if (preg_match('/\btháng \d{1,2}\b(?!\/)/iu', $title)) {
            return preg_replace('/\btháng \d{1,2}\b(?!\/)/iu', static::short(), $title, 1);
        }

        $suffixed = $title.' – '.static::short();

        return mb_strlen($suffixed) <= static::TITLE_MAX ? $suffixed : $title;
    }

    /**
     * @param  array<int, array{text: string}>  $offers
     */
    protected static function describe(?string $source, array $offers = []): ?string
    {
        if ($source === null) {
            return null;
        }

        $text = preg_match('/\{thang\}/iu', $source)
            ? static::fill($source)
            : 'Giá '.static::long().': '.$source;

        // Ưu đãi chỉ nối khi vừa trọn — thà không nhắc còn hơn cắt cụt giữa
        // con số giá.
        if ($offers !== []) {
            $withOffer = rtrim(trim($text), '.').'. Ưu đãi: '.rtrim($offers[0]['text'], '.').'.';

            if (mb_strlen($withOffer) <= static::DESCRIPTION_MAX) {
                return $withOffer;
            }
        }

        return static::cut($text, static::DESCRIPTION_MAX);
    }

    /** Cắt ở ranh giới từ, thêm "…", tổng không quá $max ký tự. */
    protected static function cut(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));

        if (mb_strlen($text) <= $max) {
            return $text;
        }

        $head = mb_substr($text, 0, $max - 1);
        $space = mb_strrpos($head, ' ');

        if ($space !== false) {
            $head = mb_substr($head, 0, $space);
        }

        return rtrim($head, " ,.;:–-").'…';
    }

    /**
     * Luôn theo giờ Việt Nam (timezone của app), kể cả khi máy chủ hay
     * Carbon::setTestNow đang ở UTC.
     */
    protected static function now(): Carbon
    {
        return Carbon::now()->setTimezone(static::tz());
    }

    protected static function tz(): string
    {
        return config('app.timezone', 'Asia/Ho_Chi_Minh');
    }
}
