<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Support\Catalog;
use App\Support\QuickQuote;
use App\Support\Url;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Danh sách toàn bộ mặt hàng — /san-pham (tiền tố lấy từ config).
 */
class ProductIndexController extends Controller
{
    public function __invoke(Request $request): View
    {
        // Phụ kiện có trang riêng (/phu-kien) nên không lẫn vào đây, cả ở
        // dải chip danh mục lẫn danh sách.
        $accessories = config('catalog.frontend.accessory_category');

        return view('frontend.products', [
            'heading' => catalog_label('product.plural'),
            'intro' => null,
            // Nhóm quảng cáo "VinFast Bắc Giang" trỏ về đây, nên tiêu đề/mô tả
            // SEO khai riêng trong Cài đặt thay vì chỉ "Dòng xe".
            'seo' => [
                'title' => catalog_setting('products_title'),
                'description' => catalog_setting('products_description'),
            ],
            'quickQuote' => QuickQuote::form(),
            'quickQuoteUtm' => QuickQuote::utm($request),
            'canonical' => Url::route('products.index'),
            'categories' => Catalog::query('category')
                ->when($accessories, fn ($q, $slug) => $q->where('slug', '!=', $slug))
                ->orderBy('sort')
                ->get(),
            'products' => Catalog::query('product')
                ->published()
                ->notInCategory($accessories)
                ->with('category')
                ->orderBy('sort')
                ->paginate((int) config('catalog.frontend.per_page', 12)),
        ]);
    }
}
