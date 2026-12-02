<?php

namespace Tests\Feature;

use App\Filament\Resources\Leads\Pages\ManageLeads;
use App\Models\Form;
use App\Models\Lead;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Mỗi lead phải cho biết khách đến từ quảng cáo nào — không thì không đếm
 * được Google Ads ra bao nhiêu lead thật (chuyển đổi trên Ads chỉ đếm, không
 * cho biết là ai).
 */
class LeadSourceTest extends TestCase
{
    protected Form $form;

    protected Product $vf7;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['ip-api.com/*' => Http::response(['status' => 'fail'])]);

        $this->form = Form::create(['key' => 'bao-gia', 'name' => 'Báo giá']);
        $this->form->fields()->createMany([
            ['key' => 'name', 'label' => 'Họ tên', 'type' => 'text', 'rules' => ['required'], 'sort' => 1],
            ['key' => 'phone', 'label' => 'Điện thoại', 'type' => 'tel', 'rules' => ['required'], 'sort' => 2],
        ]);

        $this->vf7 = Product::create(['name' => 'VinFast VF 7', 'slug' => 'vinfast-vf-7', 'status' => 'published']);
    }

    public function test_khach_bam_quang_cao_roi_gui_form_thi_lead_ghi_nguon_va_hanh_trinh(): void
    {
        $this->get('/san-pham/vinfast-vf-7?gad_source=1&gad_campaignid=24580337174&gclid=Cj0KCQabc')->assertOk();
        $this->get('/san-pham')->assertOk();

        $this->postJson('/gui-form/bao-gia', ['name' => 'Khách thử', 'phone' => '0987654321'])->assertSuccessful();

        $lead = Lead::sole();

        $this->assertTrue($lead->utm['gclid']);
        $this->assertSame('24580337174', $lead->utm['gad_campaignid']);
        $this->assertSame('/san-pham/vinfast-vf-7', $lead->utm['landing']);
        $this->assertSame(['/san-pham/vinfast-vf-7', '/san-pham'], array_column($lead->utm['trail'], 'p'));
        $this->assertSame('Google Ads', $lead->sourceLabel());
    }

    public function test_utm_gui_kem_form_van_duoc_giu_va_khong_bi_nguon_phien_de(): void
    {
        $this->get('/san-pham?utm_source=facebook&utm_campaign=vf7-thang12')->assertOk();

        $this->postJson('/gui-form/bao-gia', [
            'name' => 'Khách thử', 'phone' => '0987654321', 'utm_source' => 'zalo',
        ])->assertSuccessful();

        $lead = Lead::sole();

        $this->assertSame('zalo', $lead->utm['utm_source']);
        $this->assertSame('vf7-thang12', $lead->utm['utm_campaign']);
        $this->assertSame('zalo', $lead->sourceLabel());
    }

    public function test_vao_thang_thi_nguon_la_vao_thang(): void
    {
        $this->get('/san-pham')->assertOk();
        $this->postJson('/gui-form/bao-gia', ['name' => 'Khách thử', 'phone' => '0987654321'])->assertSuccessful();

        $lead = Lead::sole();

        $this->assertSame('Vào thẳng / khác', $lead->sourceLabel());
        $this->assertSame(['/san-pham'], array_column($lead->utm['trail'], 'p'));
    }

    public function test_admin_thay_cot_nguon_va_loc_duoc_khach_tu_google_ads(): void
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => 'x']));

        $fromAds = $this->form->leads()->create([
            'name' => 'Từ quảng cáo', 'phone' => '0911111111', 'data' => [],
            'utm' => ['gclid' => true, 'gad_campaignid' => '24580337174', 'landing' => '/san-pham/vinfast-vf-7', 'landed_at' => '02/12 09:15'],
        ]);
        $direct = $this->form->leads()->create([
            'name' => 'Vào thẳng', 'phone' => '0922222222', 'data' => [], 'utm' => null,
        ]);

        Livewire::test(ManageLeads::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$fromAds, $direct])
            ->assertSee('Google Ads')
            ->assertSee('Vào web 02/12 09:15')
            ->filterTable('ads')
            ->assertCanSeeTableRecords([$fromAds])
            ->assertCanNotSeeTableRecords([$direct]);
    }
}
