<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Support\ProductPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Khuôn chung trang chi tiết xe: không đoán số liệu, gom phần giống nhau,
 * gộp bộ ảnh trùng mà vẫn giữ link cũ.
 */
class ProductPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_con_so_mau_thuan_don_vi_khong_len_o_noi_bat(): void
    {
        $product = Product::create([
            'name' => 'VF 8 mẫu',
            'slug' => 'vf-8-mau',
            'status' => 'published',
            'published_at' => now(),
            'price_from' => 853_000_000,
            'hero' => ['intro_body' => 'Quãng đường mỗi lần sạc đầy lên tới 562 km.'],
            'highlights' => [
                ['value' => '562', 'unit' => 'KW', 'label' => 'Công suất tối đa'],
                ['value' => '402', 'unit' => 'HP', 'label' => 'Mã lực'],
            ],
        ]);

        $page = new ProductPage($product->load('variants', 'options'), $product->renderableSections());

        $this->assertSame(['402'], $page->facts()->pluck('value')->all());
        $this->assertSame('km', $page->unverifiedFacts()->first()['conflict']);

        $hero = $this->get('/san-pham/vf-8-mau')->assertOk()->getContent();
        $from = (int) strpos($hero, 'class="pdp-facts"');
        $summary = substr($hero, $from, strpos($hero, '</dl>', $from) - $from);
        $this->assertStringNotContainsString('562', $summary);
        $this->assertStringContainsString('402', $summary);
    }

    public function test_nhieu_phien_ban_gom_diem_chung_va_tinh_chenh_lech(): void
    {
        $product = Product::create(['name' => 'VF 6 mẫu', 'slug' => 'vf-6-mau', 'status' => 'published', 'published_at' => now()]);
        $product->variants()->create(['name' => 'VF 6 Eco', 'price' => 689_000_000, 'is_default' => true, 'battery_kwh' => 59.6, 'range_km' => 480, 'note' => 'Giá thuê pin. 174 mã lực.']);
        $product->variants()->create(['name' => "VF 6 Plus\u{200B}", 'price' => 749_000_000, 'battery_kwh' => 59.6, 'range_km' => 460, 'note' => 'Giá thuê pin. 201 mã lực.']);

        $html = $this->get('/san-pham/vf-6-mau')->assertOk()->getContent();

        $this->assertStringContainsString('+60 triệu so với VF 6 Eco', $html);
        $this->assertStringContainsString('Cả 2 phiên bản:', $html);
        $this->assertMatchesRegularExpression('/Cả 2 phiên bản:<\/b>\s*Dung lượng pin 59,6 kWh · Giá thuê pin/', $html);
        $this->assertMatchesRegularExpression('/phien-ban=VF(\+|%20)6(\+|%20)Plus"/', $html, 'link phiên bản không được dính ký tự vô hình');
    }

    public function test_bo_anh_trung_gop_thanh_thu_vien_va_giu_neo_cu(): void
    {
        Product::create([
            'name' => 'VF 3 mẫu',
            'slug' => 'vf-3-mau',
            'status' => 'published',
            'published_at' => now(),
            'hero' => ['type' => 'image', 'src' => 'catalog/hero/vf3.jpg'],
            'sections' => [
                ['title' => 'Ngoại thất', 'type' => 'media', 'layout' => 'cols-2', 'items' => [
                    ['image' => 'catalog/a.jpg'], ['image' => 'catalog/hero/vf3.jpg'],
                ]],
                ['title' => 'Ảnh thực tế tại showroom Bắc Giang', 'type' => 'media', 'layout' => 'gallery', 'items' => [
                    ['image' => 'catalog/a.jpg'], ['image' => 'catalog/b.jpg'],
                ]],
                ['title' => 'Nhìn kỹ khoang lái', 'type' => 'media', 'layout' => 'tabs', 'items' => [
                    ['label' => 'Màn hình'], ['label' => 'Vô lăng'],
                ]],
            ],
        ]);

        $html = $this->get('/san-pham/vf-3-mau')->assertOk()->getContent();

        $this->assertStringContainsString('id="ngoai-that"', $html);
        $this->assertStringContainsString('id="anh-thuc-te-tai-showroom-bac-giang"', $html);
        // a.jpg có ở hai mục nhưng chỉ dựng một lần — số lần xuất hiện bằng b.jpg.
        $this->assertSame(substr_count($html, 'catalog/b.jpg'), substr_count($html, 'catalog/a.jpg'), 'ảnh trùng chỉ hiện một lần');
        $this->assertStringContainsString('Ảnh showroom', $html);
        // Mục kể chuyện (tabs) không bị gộp vào thư viện.
        $this->assertStringContainsString('id="nhin-ky-khoang-lai"', $html);
    }
}
