<?php

namespace Tests\Feature;

use App\Models\Form;
use App\Models\Product;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Lead mới và lượt bấm gọi / Zalo được báo vào nhóm Zalo của đội tư vấn.
 */
class ZaloBotTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['services.zalo_bot.token' => '123:abc', 'services.zalo_bot.chat_id' => 'zgr-test']);

        Http::fake([
            'ip-api.com/*'                => Http::response(['status' => 'success', 'city' => 'Bac Giang', 'regionName' => 'Bac Giang', 'countryCode' => 'VN']),
            'bot-api.zaloplatforms.com/*' => Http::response(['ok' => true]),
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, Request> */
    protected function zaloRequests()
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), 'zaloplatforms'))->map(fn ($pair) => $pair[0]);
    }

    public function test_lead_moi_bao_vao_nhom_zalo(): void
    {
        $form = Form::create(['key' => 'lai-thu', 'name' => 'Đăng ký lái thử']);
        $form->fields()->createMany([
            ['key' => 'name', 'label' => 'Họ tên', 'type' => 'text', 'rules' => ['required'], 'sort' => 1],
            ['key' => 'phone', 'label' => 'Điện thoại', 'type' => 'tel', 'rules' => ['required'], 'sort' => 2],
            ['key' => 'note', 'label' => 'Ghi chú', 'type' => 'text', 'rules' => [], 'sort' => 3],
        ]);
        $vf5 = Product::create(['name' => 'VinFast VF 5 Plus', 'slug' => 'vf-5', 'status' => 'published']);

        $this->postJson('/api/v1/leads', [
            'form' => 'lai-thu', 'name' => 'Đạt', 'phone' => '0987654321', 'note' => 'Lái thử cuối tuần', 'product_id' => $vf5->id,
        ])->assertCreated();

        $request = $this->zaloRequests()->sole();
        $this->assertSame('https://bot-api.zaloplatforms.com/bot123:abc/sendMessage', $request->url());
        $this->assertSame('zgr-test', $request['chat_id']);
        $this->assertStringContainsString('Đăng ký lái thử', $request['text']);
        $this->assertStringContainsString('Họ tên: Đạt', $request['text']);
        $this->assertStringContainsString('Điện thoại: 0987654321', $request['text']);
        $this->assertStringContainsString('Xe: VinFast VF 5 Plus', $request['text']);
        $this->assertStringContainsString('Ghi chú: Lái thử cuối tuần', $request['text']);
    }

    public function test_bam_nut_goi_chi_bao_nguon_quang_cao_va_gio(): void
    {
        $this->travelTo(now()->setTime(14, 5));
        Product::create(['name' => 'VinFast VF 5 Plus', 'slug' => 'vinfast-vf-5-plus', 'status' => 'published']);

        $this->get('/san-pham/vinfast-vf-5-plus?gad_campaignid=24450242141&gclid=abc')->assertOk();
        $this->post('/bam-lien-he', ['channel' => 'phone', 'page' => '/san-pham/vinfast-vf-5-plus'])
            ->assertNoContent();

        $this->assertSame(
            "📞 Khách bấm gọi\nLúc: ".now()->format('H:i d/m/Y')."\nNguồn: Google Ads · chiến dịch 24450242141",
            $this->zaloRequests()->sole()['text'],
        );
    }

    public function test_thieu_cau_hinh_thi_khong_gui(): void
    {
        config(['services.zalo_bot.chat_id' => null]);

        $this->post('/bam-lien-he', ['channel' => 'zalo'])->assertNoContent();

        $this->assertCount(0, $this->zaloRequests());
    }

    public function test_zalo_loi_khong_lam_hong_luot_bam(): void
    {
        Http::fake(['bot-api.zaloplatforms.com/*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401)]);

        $this->post('/bam-lien-he', ['channel' => 'zalo'])->assertNoContent();

        $this->assertDatabaseCount('contact_clicks', 1);
    }
}
