<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Trang đích quảng cáo phải nói đúng tháng như quảng cáo
 * ("Giá VinFast VF 5 Tháng 12") và tự đổi khi sang tháng.
 */
class MonthlyOfferPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00', 'Asia/Ho_Chi_Minh'));
        Setting::put('site_name', 'VinFast Bắc Giang');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_trang_xe_ghi_thang_o_title_description_va_hero(): void
    {
        $this->car(['seo' => [
            'title' => 'Giá lăn bánh VinFast VF 5 Plus tại Bắc Giang',
            'description' => 'VF 5 Plus giá từ 496 triệu.',
        ]]);

        $this->get('/san-pham/vf-5-plus')
            ->assertOk()
            ->assertSee('<title>Giá lăn bánh VinFast VF 5 Plus tại Bắc Giang – Tháng 12</title>', false)
            ->assertSee('<meta name="description" content="Giá tháng 12/2026: VF 5 Plus giá từ 496 triệu.">', false)
            ->assertSee('Giá tháng 12/2026')
            ->assertSee('496 triệu')
            ->assertDontSee('Giá khởi điểm');
    }

    public function test_sang_thang_moi_thi_tu_doi_khong_can_sua(): void
    {
        $this->car();

        Carbon::setTestNow(Carbon::parse('2027-01-01 00:00:01', 'Asia/Ho_Chi_Minh'));

        $this->get('/san-pham/vf-5-plus')
            ->assertOk()
            ->assertSee('Tháng 1')
            ->assertSee('Giá tháng 1/2027')
            ->assertDontSee('Tháng 12')
            ->assertDontSee('tháng 12/2026');
    }

    public function test_xe_chua_co_gia_thi_lien_he_bao_gia_khong_hien_0_dong(): void
    {
        $this->car(['price_from' => null]);

        $this->get('/san-pham/vf-5-plus')
            ->assertOk()
            ->assertSee('Giá tháng 12/2026')
            ->assertSee('Liên hệ báo giá')
            ->assertDontSee('0 đ');
    }

    public function test_phu_kien_khong_bi_chen_thang(): void
    {
        $category = Category::create([
            'name' => 'Phụ kiện',
            'slug' => config('catalog.frontend.accessory_category'),
        ]);
        $this->car([
            'name' => 'Thảm lót sàn', 'slug' => 'tham-lot-san', 'category_id' => $category->id,
            'price_from' => 1_200_000, 'seo' => ['title' => 'Thảm lót sàn VF 5'],
        ]);

        $this->get('/san-pham/tham-lot-san')
            ->assertOk()
            ->assertSee('<title>Thảm lót sàn VF 5</title>', false)
            ->assertDontSee('Tháng 12')
            ->assertDontSee('tháng 12/2026');
    }

    public function test_danh_sach_xe_thay_token_va_co_dong_bang_gia_thang(): void
    {
        Setting::put('products_title', 'Giá xe VinFast {thang} – Bắc Giang');
        Setting::put('products_description', 'Bảng giá lăn bánh các dòng xe VinFast.');
        $this->car();

        $this->get('/san-pham')
            ->assertOk()
            ->assertSee('<title>Giá xe VinFast Tháng 12 – Bắc Giang</title>', false)
            ->assertSee('<meta name="description" content="Giá tháng 12/2026: Bảng giá lăn bánh các dòng xe VinFast.">', false)
            ->assertSee('Bảng giá tháng 12/2026');
    }

    public function test_danh_sach_xe_chua_khai_tieu_de_van_co_thang(): void
    {
        $this->get('/san-pham')
            ->assertOk()
            ->assertSee('<title>Giá xe VinFast Bắc Giang Tháng 12 – Bảng giá lăn bánh</title>', false);
    }

    public function test_tat_tinh_nang_thi_giu_hanh_vi_cu(): void
    {
        config(['catalog.features.monthly_offer' => false]);
        $this->car(['seo' => ['title' => 'Giá VF 5 Plus']]);

        $this->get('/san-pham/vf-5-plus')
            ->assertOk()
            ->assertSee('<title>Giá VF 5 Plus</title>', false)
            ->assertSee('Giá khởi điểm')
            ->assertDontSee('Tháng 12');
    }

    protected function car(array $attributes = []): Product
    {
        return Product::create($attributes + [
            'name' => 'VF 5 Plus',
            'slug' => 'vf-5-plus',
            'status' => 'published',
            'price_from' => 496_000_000,
        ]);
    }
}
