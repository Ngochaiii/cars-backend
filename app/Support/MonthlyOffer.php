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
            data_get($product->seo, 'description') ?: $product->tagline ?: $intro ?: null
        );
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

        $suffixed = $title.' – '.static::short();

        return mb_strlen($suffixed) <= static::TITLE_MAX ? $suffixed : $title;
    }

    protected static function describe(?string $source): ?string
    {
        if ($source === null) {
            return null;
        }

        $text = preg_match('/\{thang\}/iu', $source)
            ? static::fill($source)
            : 'Giá '.static::long().': '.$source;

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
        return Carbon::now()->setTimezone(config('app.timezone', 'Asia/Ho_Chi_Minh'));
    }
}
