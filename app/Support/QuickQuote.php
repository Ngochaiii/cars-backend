<?php

namespace App\Support;

use App\Models\Form;
use App\Models\Product;
use Illuminate\Http\Request;

/**
 * Ô "Nhận báo giá lăn bánh" (chỉ tên + số điện thoại). Hiện ở đầu trang xe và
 * ở trang danh sách xe — khách bấm quảng cáo "vinfast bắc giang" rơi vào
 * /san-pham cũng phải để lại số được ngay, không phải chọn xe trước.
 */
class QuickQuote
{
    /**
     * Form nhận lead, khoá khai ở config('catalog.frontend.quick_quote_form');
     * null, form không có hoặc đã tắt thì không hiện ô. Phụ kiện cũng không
     * hiện — "báo giá lăn bánh" chỉ có nghĩa với xe.
     */
    public static function form(?Product $product = null): ?Form
    {
        $key = config('catalog.frontend.quick_quote_form');

        if (blank($key) || ! Catalog::feature('forms')) {
            return null;
        }

        $accessories = config('catalog.frontend.accessory_category');

        if ($product && filled($accessories) && $product->category?->slug === $accessories) {
            return null;
        }

        return Catalog::query('form')
            ->with('fields')
            ->where('key', $key)
            ->where('is_active', true)
            ->first();
    }

    /**
     * Nguồn khách để gắn vào lead. UTM trên đường dẫn thì giữ nguyên; chỉ có
     * gclid (Google Ads tự gắn khi khách bấm quảng cáo) thì coi là google / cpc
     * — để biết lead nào đến từ quảng cáo.
     *
     * @return array<string, string>
     */
    public static function utm(Request $request): array
    {
        $keys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

        $utm = collect($request->only($keys))
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->map(fn (string $value) => mb_substr($value, 0, 100))
            ->all();

        if (empty($utm) && $request->filled('gclid')) {
            $utm = ['utm_source' => 'google', 'utm_medium' => 'cpc'];
        }

        return $utm;
    }
}
