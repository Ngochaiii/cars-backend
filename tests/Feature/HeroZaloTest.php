<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use Tests\TestCase;

/**
 * Đầu trang xe có lời mời nhận bảng lăn bánh qua Zalo, ngay dưới nút báo giá.
 * Khách vào từ quảng cáo thường xem giá xong là đi; một lời mời cụ thể, một
 * chạm là mở Zalo, cho họ lý do để liên hệ. Link zalo.me nên frontend.js tự
 * đếm làm chuyển đổi như mọi nút Zalo khác.
 */
class HeroZaloTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Product::create(['name' => 'VinFast VF 6', 'slug' => 'vinfast-vf-6', 'status' => 'published']);
    }

    public function test_dau_trang_xe_moi_nhan_bang_lan_banh_qua_zalo(): void
    {
        Setting::put('zalo', '0769 382 555');

        $hero = $this->hero();

        $this->assertStringContainsString('class="hero__zalo"', $hero);
        $this->assertStringContainsString('href="https://zalo.me/0769382555"', $hero);
        $this->assertStringContainsString('Nhận bảng lăn bánh qua Zalo', $hero);
    }

    public function test_chua_khai_zalo_thi_khong_hien_loi_moi(): void
    {
        $this->assertStringNotContainsString('hero__zalo', $this->hero());
    }

    private function hero(): string
    {
        $html = $this->get('/san-pham/vinfast-vf-6')->assertOk()->getContent();

        // Lời mời Zalo nằm trong cột thông tin mua xe ở màn đầu.
        $this->assertSame(1, preg_match('/<div class="pdp-summary">.*?(?=<ol class="breadcrumb">)/s', $html, $m), 'Không thấy cột mua xe đầu trang');

        return $m[0];
    }
}
