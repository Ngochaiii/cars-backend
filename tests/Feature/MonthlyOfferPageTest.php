<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageMonthlyOffers;
use App\Filament\Widgets\MonthlyReminderWidget;
use App\Support\MonthlyOffer;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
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

    // --- US2: ưu đãi tháng trên trang xe ---

    public function test_chip_uu_dai_chi_hien_o_dung_xe_va_trong_mo_ta(): void
    {
        $limo = $this->car(['name' => 'Limo Green', 'slug' => 'limo-green', 'seo' => ['description' => 'Limo Green 7 chỗ.']]);
        $this->car();
        $this->offers([['text' => 'Giảm 9%, còn từ 636 triệu', 'product_ids' => [$limo->id]]]);

        $this->get('/san-pham/limo-green')
            ->assertOk()
            ->assertSee('Giảm 9%, còn từ 636 triệu')
            ->assertSee('đến 31/12')
            ->assertSee('<meta name="description" content="Giá tháng 12/2026: Limo Green 7 chỗ. Ưu đãi: Giảm 9%, còn từ 636 triệu.">', false);

        $this->get('/san-pham/vf-5-plus')
            ->assertOk()
            ->assertDontSee('Giảm 9%')
            ->assertDontSee('hero__offers', false);
    }

    public function test_het_han_thi_khong_con_chip_va_khong_de_khoi_trong(): void
    {
        $this->car();
        $this->offers([['text' => 'Miễn phí sạc', 'ends_on' => '2026-12-14']]);

        $this->get('/san-pham/vf-5-plus')
            ->assertOk()
            ->assertDontSee('Miễn phí sạc')
            ->assertDontSee('hero__offers', false)
            ->assertDontSee('Ưu đãi:');
    }

    // --- US2: trang admin "Ưu đãi tháng" (contracts/admin-offers.md) ---

    public function test_admin_luu_duoc_uu_dai_hop_le(): void
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => 'x']));
        $limo = $this->car(['name' => 'Limo Green', 'slug' => 'limo-green']);

        Livewire::test(ManageMonthlyOffers::class)
            ->assertSuccessful()
            ->fillForm(['offers' => [[
                'text' => 'Giảm 9%, còn từ 636 triệu',
                'starts_on' => '2026-12-01',
                'ends_on' => '2026-12-31',
                'product_ids' => [$limo->id],
                'active' => true,
            ]]])
            ->call('save')
            ->assertHasNoFormErrors();

        $saved = Setting::query()->find('monthly_offers')?->value;

        $this->assertCount(1, $saved);
        $this->assertSame('Giảm 9%, còn từ 636 triệu', $saved[0]['text']);
        $this->assertSame('2026-12-31', $saved[0]['ends_on']);
        $this->assertEquals([$limo->id], $saved[0]['product_ids']);
        $this->assertTrue($saved[0]['active']);
    }

    public function test_admin_tu_choi_ngay_ket_thuc_truoc_ngay_bat_dau_va_noi_dung_qua_ngan(): void
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => 'x']));
        $this->offers([['text' => 'Ưu đãi cũ']]);

        $component = Livewire::test(ManageMonthlyOffers::class)
            ->fillForm(['offers' => [[
                'text' => 'Ab',
                'starts_on' => '2026-12-20',
                'ends_on' => '2026-12-10',
                'product_ids' => [],
                'active' => true,
            ]]])
            ->call('save');

        $errors = array_keys($component->errors()->toArray());
        $this->assertNotEmpty(array_filter($errors, fn ($k) => str_ends_with($k, '.text')));
        $this->assertNotEmpty(array_filter($errors, fn ($k) => str_ends_with($k, '.ends_on')));
        $this->assertSame('Ưu đãi cũ', Setting::query()->find('monthly_offers')->value[0]['text']);
    }

    public function test_admin_them_dong_moi_mac_dinh_hom_nay_den_cuoi_thang(): void
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => 'x']));

        $this->assertSame(
            ['starts_on' => '2026-12-15', 'ends_on' => '2026-12-31', 'active' => true],
            ManageMonthlyOffers::defaultRow()
        );
    }

    // --- US3: widget nhắc việc trên Dashboard (contracts/admin-offers.md → Widget) ---

    public function test_dau_thang_nhac_kiem_tra_chu_thang_trong_quang_cao(): void
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => 'x']));
        Carbon::setTestNow(Carbon::parse('2026-12-02 08:00', 'Asia/Ho_Chi_Minh'));

        $this->assertTrue(MonthlyReminderWidget::canView());

        Livewire::test(MonthlyReminderWidget::class)
            ->assertSee('Đã sang Tháng 12')
            ->assertSee('Tháng 11')
            ->assertSee('/admin/uu-dai-thang', false);
    }

    public function test_nhac_uu_dai_sap_het_han_trong_3_ngay(): void
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => 'x']));
        $this->offers([
            ['text' => 'Giảm 9% Limo Green', 'ends_on' => '2026-12-17'],
            ['text' => 'Còn xa mới hết', 'ends_on' => '2026-12-31'],
            ['text' => 'Đã tắt', 'ends_on' => '2026-12-16', 'active' => false],
            ['text' => 'Đã hết hạn', 'ends_on' => '2026-12-14'],
        ]);

        $this->assertTrue(MonthlyReminderWidget::canView());

        Livewire::test(MonthlyReminderWidget::class)
            ->assertSee('Giảm 9% Limo Green: hết hạn 17/12')
            ->assertDontSee('Còn xa mới hết')
            ->assertDontSee('Đã tắt')
            ->assertDontSee('Đã hết hạn')
            ->assertDontSee('Đã sang Tháng');
    }

    public function test_khong_co_gi_can_nhac_thi_widget_an(): void
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => 'x']));
        $this->offers([['text' => 'Còn xa mới hết', 'ends_on' => '2026-12-31']]);

        $this->assertSame([], MonthlyOffer::reminders());
        $this->assertFalse(MonthlyReminderWidget::canView());
    }

    public function test_ngay_dau_thang_1_nhac_dung_thang_truoc_la_thang_12(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-01 00:05', 'Asia/Ho_Chi_Minh'));

        $this->assertStringContainsString('Đã sang Tháng 1', MonthlyOffer::reminders()[0]['text']);
        $this->assertStringContainsString('"Tháng 12"', MonthlyOffer::reminders()[0]['text']);
    }

    protected function offers(array $rows): void
    {
        Setting::put('monthly_offers', array_map(fn (array $row) => $row + [
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-31',
            'product_ids' => [],
            'active' => true,
        ], $rows), 'offers');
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
