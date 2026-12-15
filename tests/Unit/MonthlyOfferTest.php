<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Models\Setting;
use App\Support\MonthlyOffer;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Chữ tháng ở trang xe phải khớp quảng cáo "Giá VinFast VF 5 Tháng 12" và tự
 * đổi lúc 00:00 ngày 1 theo giờ Việt Nam — không ai phải sửa tay.
 */
class MonthlyOfferTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // --- Tháng hiện tại ---

    public function test_nhan_thang_ngan_va_dai(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00', 'Asia/Ho_Chi_Minh'));

        $this->assertSame('Tháng 12', MonthlyOffer::short());
        $this->assertSame('tháng 12/2026', MonthlyOffer::long());
    }

    public function test_doi_thang_dung_nua_dem_gio_viet_nam(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-31 23:59:59', 'Asia/Ho_Chi_Minh'));
        $this->assertSame('Tháng 12', MonthlyOffer::short());

        Carbon::setTestNow(Carbon::parse('2027-01-01 00:00:00', 'Asia/Ho_Chi_Minh'));
        $this->assertSame('Tháng 1', MonthlyOffer::short());
        $this->assertSame('tháng 1/2027', MonthlyOffer::long());
    }

    public function test_gio_may_chu_utc_van_tinh_theo_gio_viet_nam(): void
    {
        // 17:30 UTC ngày 31/12 đã là 00:30 ngày 01/01 ở Việt Nam.
        Carbon::setTestNow(Carbon::parse('2026-12-31 17:30:00', 'UTC'));

        $this->assertSame('Tháng 1', MonthlyOffer::short());
    }

    // --- Token {thang} ---

    public function test_thay_token_thang_khong_phan_biet_hoa_thuong(): void
    {
        $this->freeze();

        $this->assertSame('Giá VF 5 Tháng 12 tại Bắc Giang', MonthlyOffer::fill('Giá VF 5 {thang} tại Bắc Giang'));
        $this->assertSame('Giá VF 5 Tháng 12', MonthlyOffer::fill('Giá VF 5 {Thang}'));
        $this->assertSame('Giá VF 5 {thang', MonthlyOffer::fill('Giá VF 5 {thang'));
        $this->assertNull(MonthlyOffer::fill(null));
    }

    // --- Tiêu đề trang xe ---

    public function test_title_co_token_thi_chi_thay_token(): void
    {
        $this->freeze();

        $this->assertSame(
            'Giá VF 5 Plus Tháng 12 tại Bắc Giang',
            MonthlyOffer::title($this->car(seoTitle: 'Giá VF 5 Plus {thang} tại Bắc Giang'))
        );
    }

    public function test_title_tu_go_khong_token_thi_them_thang_vao_cuoi_neu_con_cho(): void
    {
        $this->freeze();

        $this->assertSame(
            'Giá lăn bánh VinFast VF 5 Plus tại Bắc Giang – Trả góp – Tháng 12',
            MonthlyOffer::title($this->car(seoTitle: 'Giá lăn bánh VinFast VF 5 Plus tại Bắc Giang – Trả góp'))
        );
    }

    public function test_title_tu_go_san_chu_thang_thi_khong_lap_ma_doi_sang_thang_hien_tai(): void
    {
        $this->freeze();

        $this->assertSame(
            'Giá VinFast VF 7 tại Bắc Giang – Từ 740 triệu – Tháng 12',
            MonthlyOffer::title($this->car(seoTitle: 'Giá VinFast VF 7 tại Bắc Giang – Từ 740 triệu – Tháng 12'))
        );
        $this->assertSame(
            'Giá VF 7 Tháng 12 tại Bắc Giang',
            MonthlyOffer::title($this->car(seoTitle: 'Giá VF 7 tháng 11 tại Bắc Giang'))
        );
    }

    public function test_title_tu_go_qua_dai_thi_giu_nguyen(): void
    {
        $this->freeze();
        $long = str_repeat('Giá lăn bánh VF 5 ', 3).'tại Bắc Giang – Bắc Ninh'; // 78 ký tự

        $this->assertGreaterThan(70 - mb_strlen(' – Tháng 12'), mb_strlen($long));
        $this->assertSame($long, MonthlyOffer::title($this->car(seoTitle: $long)));
    }

    public function test_title_trong_thi_tu_dung_tu_ten_xe_va_ten_site(): void
    {
        $this->freeze();
        config(['app.name' => 'VinFast Bắc Giang']);

        $this->assertSame('Giá VF 6 Tháng 12 – VinFast Bắc Giang', MonthlyOffer::title($this->car(name: ' VF 6 ')));
    }

    public function test_title_trong_ma_ten_site_lam_qua_dai_thi_bo_ten_site(): void
    {
        $this->freeze();
        config(['app.name' => str_repeat('Đại lý xe điện ', 4)]);

        $this->assertSame('Giá VF 6 Tháng 12', MonthlyOffer::title($this->car(name: 'VF 6')));
    }

    // --- Mô tả tìm kiếm ---

    public function test_description_them_thang_vao_dau(): void
    {
        $this->freeze();

        $this->assertSame(
            'Giá tháng 12/2026: VF 6 Eco 646 triệu, Plus 699 triệu.',
            MonthlyOffer::description($this->car(seoDescription: 'VF 6 Eco 646 triệu, Plus 699 triệu.'))
        );
    }

    public function test_description_co_token_thi_chi_thay_token(): void
    {
        $this->freeze();

        $this->assertSame(
            'Bảng giá Tháng 12 cho VF 6.',
            MonthlyOffer::description($this->car(seoDescription: 'Bảng giá {thang} cho VF 6.'))
        );
    }

    public function test_description_cat_o_ranh_gioi_tu_va_giu_phan_thang(): void
    {
        $this->freeze();
        $source = trim(str_repeat('báo giá lăn bánh trả góp ', 12));

        $out = MonthlyOffer::description($this->car(seoDescription: $source));

        $this->assertLessThanOrEqual(160, mb_strlen($out));
        $this->assertStringStartsWith('Giá tháng 12/2026: ', $out);
        $this->assertStringEndsWith('…', $out);
        // Không cắt giữa từ: phần trước "…" là một từ trọn vẹn của nguồn.
        $this->assertMatchesRegularExpression('/(báo|giá|lăn|bánh|trả|góp)…$/u', $out);
    }

    public function test_description_lui_ve_tagline_roi_intro(): void
    {
        $this->freeze();

        $this->assertSame('Giá tháng 12/2026: SUV điện cỡ D', MonthlyOffer::description($this->car(tagline: 'SUV điện cỡ D')));
        $this->assertSame(
            'Giá tháng 12/2026: Xe gia đình.',
            MonthlyOffer::description($this->car(hero: ['intro_body' => '<p>Xe gia đình.</p>']))
        );
        $this->assertNull(MonthlyOffer::description($this->car()));
    }

    // --- Ưu đãi tháng (data-model.md → Ưu đãi tháng) ---

    public function test_chi_lay_uu_dai_con_hieu_luc_tinh_tron_ngay_ket_thuc(): void
    {
        $this->freeze();
        $car = $this->saved('limo-green');

        $this->offers([
            ['text' => 'Hết hôm qua', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-14'],
            ['text' => 'Chưa tới ngày', 'starts_on' => '2026-12-16', 'ends_on' => '2026-12-31'],
            ['text' => 'Đang tắt', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'active' => false],
            ['text' => 'Hết hạn cuối hôm nay', 'starts_on' => '2026-12-15', 'ends_on' => '2026-12-15'],
        ]);

        $this->assertSame(['Hết hạn cuối hôm nay'], array_column(MonthlyOffer::offersFor($car), 'text'));

        Carbon::setTestNow(Carbon::parse('2026-12-15 23:59:59', 'Asia/Ho_Chi_Minh'));
        $this->assertCount(1, MonthlyOffer::offersFor($car));

        // Sang 16/12: ưu đãi hết 15/12 biến mất, ưu đãi bắt đầu 16/12 hiện ra.
        Carbon::setTestNow(Carbon::parse('2026-12-16 00:00:00', 'Asia/Ho_Chi_Minh'));
        $this->assertSame(['Chưa tới ngày'], array_column(MonthlyOffer::offersFor($car), 'text'));
    }

    public function test_uu_dai_rieng_chi_hien_o_dung_xe_uu_dai_chung_hien_moi_xe(): void
    {
        $this->freeze();
        $limo = $this->saved('limo-green');
        $vf6 = $this->saved('vf-6');

        $this->offers([
            ['text' => 'Chung cho mọi xe', 'product_ids' => []],
            ['text' => 'Riêng Limo Green', 'product_ids' => [$limo->id]],
        ]);

        // Riêng đứng trước, chung sau; xe khác chỉ thấy ưu đãi chung.
        $this->assertSame(['Riêng Limo Green', 'Chung cho mọi xe'], array_column(MonthlyOffer::offersFor($limo), 'text'));
        $this->assertSame(['Chung cho mọi xe'], array_column(MonthlyOffer::offersFor($vf6), 'text'));
    }

    public function test_toi_da_mot_rieng_mot_chung_uu_tien_sap_het_han(): void
    {
        $this->freeze();
        $limo = $this->saved('limo-green');

        $this->offers([
            ['text' => 'Riêng hết 31/12', 'product_ids' => [$limo->id], 'ends_on' => '2026-12-31'],
            ['text' => 'Riêng hết 20/12', 'product_ids' => [(string) $limo->id], 'ends_on' => '2026-12-20'],
            ['text' => 'Chung A', 'ends_on' => '2026-12-31'],
            ['text' => 'Chung B', 'ends_on' => '2026-12-31'],
        ]);

        $offers = MonthlyOffer::offersFor($limo);

        $this->assertSame(['Riêng hết 20/12', 'Chung A'], array_column($offers, 'text'));
        $this->assertSame('20/12', $offers[0]['until']);
    }

    public function test_ngay_het_han_khac_nam_thi_ghi_ca_nam(): void
    {
        $this->freeze();
        $car = $this->saved('vf-3');
        $this->offers([['text' => 'Miễn phí sạc', 'ends_on' => '2027-02-10']]);

        $this->assertSame('10/02/2027', MonthlyOffer::offersFor($car)[0]['until']);
    }

    public function test_du_lieu_hong_hoac_thieu_khong_lam_vo_trang(): void
    {
        $this->freeze();
        $car = $this->saved('vf-3');
        Setting::put('monthly_offers', [
            'không phải mảng',
            ['text' => '', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31'],
            ['text' => 'Thiếu ngày'],
            ['text' => 'Ngày sai', 'starts_on' => 'abc', 'ends_on' => '2026-12-31'],
        ], 'offers');

        $this->assertSame([], MonthlyOffer::offersFor($car));

        Setting::put('monthly_offers', null, 'offers');
        $this->assertSame([], MonthlyOffer::offersFor($car));
    }

    public function test_description_noi_uu_dai_khi_con_cho(): void
    {
        $this->freeze();
        $car = $this->saved('limo-green', ['seo' => ['description' => 'Limo Green 7 chỗ.']]);
        $this->offers([['text' => 'Giảm 9%, còn từ 636 triệu', 'product_ids' => [$car->id]]]);

        $this->assertSame(
            'Giá tháng 12/2026: Limo Green 7 chỗ. Ưu đãi: Giảm 9%, còn từ 636 triệu.',
            MonthlyOffer::description($car)
        );
    }

    public function test_description_het_cho_thi_bo_uu_dai_khong_cat_cau_do(): void
    {
        $this->freeze();
        $long = trim(str_repeat('Limo Green 7 chỗ chạy dịch vụ ', 5)); // ~150 ký tự
        $car = $this->saved('limo-green', ['seo' => ['description' => $long]]);
        $this->offers([['text' => 'Giảm 9%, còn từ 636 triệu']]);

        $out = MonthlyOffer::description($car);

        $this->assertStringNotContainsString('Ưu đãi:', $out);
        $this->assertLessThanOrEqual(160, mb_strlen($out));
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

    protected function saved(string $slug, array $attributes = []): Product
    {
        return Product::create($attributes + ['name' => $slug, 'slug' => $slug, 'status' => 'published']);
    }

    protected function freeze(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00', 'Asia/Ho_Chi_Minh'));
    }

    protected function car(
        string $name = 'VF 5 Plus',
        ?string $seoTitle = null,
        ?string $seoDescription = null,
        ?string $tagline = null,
        array $hero = [],
    ): Product {
        return new Product([
            'name' => $name,
            'tagline' => $tagline,
            'hero' => $hero,
            'seo' => ['title' => $seoTitle, 'description' => $seoDescription],
        ]);
    }
}
