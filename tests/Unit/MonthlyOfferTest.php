<?php

namespace Tests\Unit;

use App\Models\Product;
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
