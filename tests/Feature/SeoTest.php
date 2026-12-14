<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleRedirects;
use App\Models\Category;
use App\Models\Post;
use App\Models\Product;
use App\Models\Redirect;
use App\Models\Setting;
use App\Support\JsonLd;
use Illuminate\Http\Request;
use Tests\TestCase;

class SeoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Url helper đọc config('app.url') lúc gọi nên đặt runtime là đủ.
        config(['app.url' => 'https://lexus.vn']);

        // Title/description trang xe và /san-pham có tháng hiện tại
        // (MonthlyOffer) — cố định ngày để assert ổn định.
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-12-15 10:00', 'Asia/Ho_Chi_Minh'));
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Carbon::setTestNow();

        parent::tearDown();
    }

    // --- Redirect 301 tự động khi đổi slug ---

    public function test_doi_slug_ban_da_publish_thi_tao_redirect_301(): void
    {
        $product = Product::create(['name' => 'Lexus GX 460', 'slug' => 'gx-460', 'status' => 'published']);

        $product->update(['slug' => 'gx-550']);

        $redirect = Redirect::sole();
        $this->assertSame('/san-pham/gx-460', $redirect->from_path);
        $this->assertSame('/san-pham/gx-550', $redirect->to_path);
        $this->assertSame(301, $redirect->status_code);
    }

    public function test_doi_slug_ban_nhap_thi_khong_tao_redirect(): void
    {
        $product = Product::create(['name' => 'Lexus GX 460', 'slug' => 'gx-460', 'status' => 'draft']);

        $product->update(['slug' => 'gx-550']);

        $this->assertSame(0, Redirect::count());
    }

    public function test_doi_slug_hai_lan_khong_tao_chuoi_301_noi_tiep(): void
    {
        $product = Product::create(['name' => 'GX', 'slug' => 'v1', 'status' => 'published']);

        $product->update(['slug' => 'v2']);
        $product->update(['slug' => 'v3']);

        // Luật cũ /v1 phải trỏ THẲNG tới /v3, không phải /v2
        $this->assertSame('/san-pham/v3', Redirect::firstWhere('from_path', '/san-pham/v1')->to_path);
        $this->assertSame('/san-pham/v3', Redirect::firstWhere('from_path', '/san-pham/v2')->to_path);
    }

    public function test_slug_bai_viet_dung_tien_to_rieng(): void
    {
        $post = Post::create(['title' => 'Tin cũ', 'slug' => 'tin-cu', 'status' => 'published']);

        $post->update(['slug' => 'tin-moi']);

        $this->assertSame('/tin-tuc/tin-cu', Redirect::sole()->from_path);
    }

    // --- Middleware bắt redirect ---

    public function test_middleware_tra_301_va_dem_hits(): void
    {
        $redirect = Redirect::create(['from_path' => '/cu', 'to_path' => '/moi', 'status_code' => 301]);

        $request = Request::create('/cu', 'GET');
        $response = (new HandleRedirects)->handle($request, fn () => response('không nên tới đây'));

        $this->assertSame(301, $response->getStatusCode());
        // redirect() sinh Location tuyệt đối — đúng chuẩn HTTP
        $this->assertStringEndsWith('/moi', $response->headers->get('Location'));
        $this->assertSame(1, $redirect->refresh()->hits);
    }

    public function test_middleware_giu_query_string(): void
    {
        Redirect::create(['from_path' => '/cu', 'to_path' => '/moi', 'status_code' => 301]);

        $request = Request::create('/cu', 'GET', ['utm_source' => 'fb']);
        $response = (new HandleRedirects)->handle($request, fn () => response('x'));

        $this->assertStringEndsWith('/moi?utm_source=fb', $response->headers->get('Location'));
    }

    public function test_middleware_410_cho_trang_da_go(): void
    {
        Redirect::create(['from_path' => '/da-go', 'to_path' => '/', 'status_code' => 410]);

        $request = Request::create('/da-go', 'GET');
        $response = (new HandleRedirects)->handle($request, fn () => response('x'));

        $this->assertSame(410, $response->getStatusCode());
    }

    public function test_middleware_bo_qua_duong_dan_khong_co_luat(): void
    {
        $request = Request::create('/binh-thuong', 'GET');
        $response = (new HandleRedirects)->handle($request, fn () => response('đi tiếp', 200));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('đi tiếp', $response->getContent());
    }

    // --- Sitemap ---

    public function test_sitemap_liet_ke_ban_da_publish(): void
    {
        Product::create(['name' => 'Đã đăng', 'slug' => 'da-dang', 'status' => 'published']);
        Product::create(['name' => 'Còn nháp', 'slug' => 'con-nhap', 'status' => 'draft']);

        $response = $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertHeader('Cache-Control', 'max-age=300, public, s-maxage=3600, stale-while-revalidate=86400');

        $this->assertFalse($response->headers->has('Set-Cookie'));
        $xml = $response->getContent();

        $this->assertStringContainsString('<loc>https://lexus.vn/</loc>', $xml);
        $this->assertStringContainsString('<loc>https://lexus.vn/san-pham</loc>', $xml);
        $this->assertStringContainsString('https://lexus.vn/san-pham/da-dang', $xml);
        $this->assertStringNotContainsString('con-nhap', $xml);
    }

    public function test_sitemap_bo_trang_danh_muc_va_phu_kien_de_google_don_suc_cho_trang_xe(): void
    {
        $accessories = Category::create(['name' => 'Phụ kiện', 'slug' => 'phu-kien']);
        $suv = Category::create(['name' => 'SUV', 'slug' => 'suv']);
        config(['catalog.frontend.accessory_category' => 'phu-kien']);

        Product::create(['name' => 'VF 6', 'slug' => 'vf-6', 'status' => 'published', 'category_id' => $suv->id]);
        Product::create(['name' => 'Ô dù', 'slug' => 'o-du', 'status' => 'published', 'category_id' => $accessories->id]);

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertStringContainsString('<loc>https://lexus.vn/san-pham/vf-6</loc>', $xml);
        // Trang /phu-kien vẫn có, từng món phụ kiện thì không.
        $this->assertStringContainsString('<loc>https://lexus.vn/phu-kien</loc>', $xml);
        $this->assertStringNotContainsString('/san-pham/o-du', $xml);
        $this->assertStringNotContainsString('/danh-muc/', $xml);
    }

    public function test_bat_lai_danh_muc_thi_khong_liet_ke_url_danh_muc_se_redirect(): void
    {
        config(['catalog.seo.sitemap_includes' => ['product', 'category', 'post', 'page']]);
        Category::create(['name' => 'Phụ kiện', 'slug' => 'phu-kien']);
        Category::create(['name' => 'SUV', 'slug' => 'suv']);

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertStringContainsString('<loc>https://lexus.vn/danh-muc/suv</loc>', $xml);
        $this->assertStringNotContainsString('/danh-muc/phu-kien', $xml);
    }

    // --- Tiêu đề / mô tả khi ô SEO để trống ---

    public function test_o_seo_trong_thi_tieu_de_trang_xe_la_ten_xe_kem_ten_site(): void
    {
        Setting::put('site_name', 'VinFast Bắc Giang');
        Product::create([
            'name' => 'VF 8 The All New', 'slug' => 'vf-8-moi', 'status' => 'published',
            'tagline' => 'SUV điện cỡ D',
            'seo' => ['title' => null, 'description' => null, 'canonical' => null, 'image' => null],
        ]);

        // Ô SEO trống vẫn không rơi về tên website trơn; nay kèm tháng hiện tại.
        $this->get('/san-pham/vf-8-moi')
            ->assertOk()
            ->assertSee('<title>Giá VF 8 The All New Tháng 12 – VinFast Bắc Giang</title>', false)
            ->assertSee('<meta name="description" content="Giá tháng 12/2026: SUV điện cỡ D">', false);
    }

    public function test_tat_tinh_nang_thang_thi_tieu_de_trang_xe_nhu_cu(): void
    {
        config(['catalog.features.monthly_offer' => false]);
        Setting::put('site_name', 'VinFast Bắc Giang');
        Product::create([
            'name' => 'VF 8 The All New', 'slug' => 'vf-8-moi', 'status' => 'published',
            'tagline' => 'SUV điện cỡ D',
            'seo' => ['title' => null, 'description' => null],
        ]);

        $this->get('/san-pham/vf-8-moi')
            ->assertOk()
            ->assertSee('<title>VF 8 The All New — VinFast Bắc Giang</title>', false)
            ->assertSee('<meta name="description" content="SUV điện cỡ D">', false);
    }

    public function test_o_seo_trong_thi_bai_viet_lay_tieu_de_va_tom_tat_cua_bai(): void
    {
        Setting::put('site_name', 'VinFast Bắc Giang');
        Post::create([
            'title' => 'Thuê pin ô tô điện linh hoạt', 'slug' => 'thue-pin', 'status' => 'published',
            'excerpt' => 'Chính sách thuê pin của VinFast.',
            'seo' => ['title' => null, 'description' => null],
        ]);

        $this->get(\App\Support\Url::absolute('post', 'thue-pin'))
            ->assertOk()
            ->assertSee('<title>Thuê pin ô tô điện linh hoạt</title>', false)
            ->assertSee('<meta name="description" content="Chính sách thuê pin của VinFast.">', false);
    }

    public function test_tieu_de_trang_chu_va_danh_sach_xe_khai_trong_cai_dat(): void
    {
        Setting::put('site_name', 'VinFast Bắc Giang');
        Setting::put('home_title', 'VinFast Bắc Giang – Giá lăn bánh, trả góp');
        Setting::put('products_title', 'Giá xe VinFast Bắc Giang');
        Setting::put('products_description', 'Bảng giá lăn bánh các dòng xe VinFast.');

        $this->get('/')->assertSee('<title>VinFast Bắc Giang – Giá lăn bánh, trả góp</title>', false);
        $this->get('/san-pham')
            ->assertSee('<title>Giá xe VinFast Bắc Giang – Tháng 12</title>', false)
            ->assertSee('<meta name="description" content="Giá tháng 12/2026: Bảng giá lăn bánh các dòng xe VinFast.">', false);
    }

    public function test_chua_khai_thi_tieu_de_trang_chu_la_ten_website(): void
    {
        Setting::put('site_name', 'VinFast Bắc Giang');

        $this->get('/')->assertSee('<title>VinFast Bắc Giang</title>', false);
        $this->get('/san-pham')->assertSee('<title>Giá xe VinFast Bắc Giang Tháng 12 – Bảng giá lăn bánh</title>', false);

        // Tắt tính năng tháng thì /san-pham lùi về nhãn danh sách như trước.
        config(['catalog.features.monthly_offer' => false]);
        $this->get('/san-pham')->assertSee('<title>'.catalog_label('product.plural').'</title>', false);
    }

    public function test_sitemap_la_xml_hop_le(): void
    {
        Product::create(['name' => 'GX', 'slug' => 'gx', 'status' => 'published']);

        $xml = $this->get('/sitemap.xml')->getContent();

        $doc = simplexml_load_string($xml);
        $this->assertNotFalse($doc, 'sitemap.xml phải parse được');
        $this->assertSame('urlset', $doc->getName());
    }

    // --- JSON-LD ---

    public function test_jsonld_san_pham_co_gia_thanh_offer(): void
    {
        $product = Product::create([
            'name' => 'Lexus GX 550', 'slug' => 'gx-550', 'status' => 'published',
            'price_from' => 5_990_000_000, 'tagline' => 'Bản lĩnh chinh phục',
            'hero' => ['type' => 'image', 'src' => 'hero.webp'],
        ]);

        $ld = JsonLd::forProduct($product);

        $this->assertSame('Product', $ld['@type']);
        $this->assertSame('https://lexus.vn/san-pham/gx-550', $ld['url']);
        $this->assertSame('https://lexus.vn/storage/hero.webp', $ld['image']);
        $this->assertSame('5990000000.00', $ld['offers']['price']);
        $this->assertSame('VND', $ld['offers']['priceCurrency']);
    }

    public function test_jsonld_san_pham_khai_brand_khi_co_cau_hinh(): void
    {
        $product = Product::create(['name' => 'VF 5 Plus', 'slug' => 'vf-5', 'status' => 'published']);

        config(['catalog.seo.brand' => null]);
        $this->assertArrayNotHasKey('brand', JsonLd::forProduct($product));

        config(['catalog.seo.brand' => 'VinFast']);

        $this->assertSame(['@type' => 'Brand', 'name' => 'VinFast'], JsonLd::forProduct($product)['brand']);
    }

    public function test_jsonld_co_trong_response_chi_tiet_san_pham(): void
    {
        Product::create(['name' => 'GX 550', 'slug' => 'gx-550', 'status' => 'published', 'price_from' => 100]);

        $this->getJson('/api/v1/products/gx-550')
            ->assertOk()
            ->assertJsonPath('data.jsonld.@type', 'Product')
            ->assertJsonPath('data.canonical', 'https://lexus.vn/san-pham/gx-550');
    }

    public function test_metadata_chia_se_trang_xe_lay_dung_noi_dung_san_pham(): void
    {
        Product::create([
            'name' => 'Lexus RZ 450e',
            'slug' => 'rz-450e',
            'status' => 'published',
            'tagline' => 'Thuần điện, thuần cảm xúc',
            'hero' => ['type' => 'image', 'src' => 'catalog/rz-450e.webp'],
            'seo' => [
                'title' => 'Lexus RZ 450e thuần điện',
                'description' => 'Khám phá mẫu SUV điện Lexus RZ 450e.',
            ],
        ]);

        // og/twitter lấy đúng title + description của trang (đã kèm tháng).
        $this->get('/san-pham/rz-450e')
            ->assertOk()
            ->assertSee('<meta property="og:type" content="product">', false)
            ->assertSee('<meta property="og:title" content="Lexus RZ 450e thuần điện – Tháng 12">', false)
            ->assertSee('<meta property="og:description" content="Giá tháng 12/2026: Khám phá mẫu SUV điện Lexus RZ 450e.">', false)
            ->assertSee('<meta property="og:url" content="https://lexus.vn/san-pham/rz-450e">', false)
            ->assertSee('<meta property="og:image" content="https://lexus.vn/storage/catalog/rz-450e.webp">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->assertSee('<meta name="twitter:title" content="Lexus RZ 450e thuần điện – Tháng 12">', false)
            ->assertSee('<meta name="twitter:description" content="Giá tháng 12/2026: Khám phá mẫu SUV điện Lexus RZ 450e.">', false)
            ->assertSee('<meta name="twitter:image" content="https://lexus.vn/storage/catalog/rz-450e.webp">', false);
    }

    // --- Bài viết chuẩn GEO: khối hỏi đáp + structured data đầy đủ ---

    private function geoPost(): Post
    {
        return Post::create([
            'title' => 'Đánh giá VinFast VF 3 cho gia đình nhỏ',
            'slug' => 'danh-gia-vinfast-vf-3',
            'status' => 'published',
            'published_at' => now()->subDay(),
            'excerpt' => 'Tóm tắt nhanh về VinFast VF 3.',
            'cover' => 'catalog/posts/vf3.jpg',
            'seo' => ['title' => 'Đánh giá VinFast VF 3', 'description' => 'Mô tả tìm kiếm.', 'keywords' => 'VinFast VF 3, xe điện đô thị'],
            'sections' => [
                ['type' => 'text', 'body' => '<p>VF 3 là xe điện đô thị cỡ nhỏ.</p><h2>Phù hợp với ai?</h2>'],
                ['type' => 'faq', 'title' => 'Câu hỏi thường gặp', 'items' => [
                    ['question' => 'VF 3 đi được bao xa mỗi lần sạc?', 'answer' => 'Khoảng 210 km theo công bố của hãng.'],
                    ['question' => 'Có trạm sạc ở Bắc Giang không?', 'answer' => 'Có nhiều điểm sạc công cộng trong thành phố.'],
                ]],
            ],
        ]);
    }

    public function test_jsonld_bai_viet_la_graph_co_article_faq_va_breadcrumb(): void
    {
        $graph = JsonLd::forPost($this->geoPost())['@graph'];
        $types = array_column($graph, '@type');

        $this->assertContains('Article', $types);
        $this->assertContains('FAQPage', $types);
        $this->assertContains('BreadcrumbList', $types);
    }

    public function test_jsonld_article_khai_tac_gia_ngay_sua_va_tu_khoa(): void
    {
        Setting::put('site_name', 'VinFast Bắc Giang');
        $article = collect(JsonLd::forPost($this->geoPost())['@graph'])->firstWhere('@type', 'Article');

        $this->assertSame('VinFast Bắc Giang', $article['author']['name']);
        $this->assertSame('vi-VN', $article['inLanguage']);
        $this->assertSame('VinFast VF 3, xe điện đô thị', $article['keywords']);
        $this->assertNotEmpty($article['dateModified']);
        $this->assertSame('https://lexus.vn/tin-tuc/danh-gia-vinfast-vf-3', $article['mainEntityOfPage']['@id']);
    }

    public function test_jsonld_faq_lay_dung_cap_hoi_dap_cua_bai(): void
    {
        $faq = collect(JsonLd::forPost($this->geoPost())['@graph'])->firstWhere('@type', 'FAQPage');

        $this->assertCount(2, $faq['mainEntity']);
        $this->assertSame('VF 3 đi được bao xa mỗi lần sạc?', $faq['mainEntity'][0]['name']);
        $this->assertSame('Khoảng 210 km theo công bố của hãng.', $faq['mainEntity'][0]['acceptedAnswer']['text']);
    }

    public function test_bai_khong_co_hoi_dap_thi_khong_khai_faqpage(): void
    {
        $post = $this->geoPost();
        $post->update(['sections' => [['type' => 'text', 'body' => '<p>Nội dung.</p>']]]);

        $types = array_column(JsonLd::forPost($post->fresh())['@graph'], '@type');

        $this->assertNotContains('FAQPage', $types);
    }

    public function test_trang_bai_viet_hien_khoi_hoi_dap_ngoai_jsonld(): void
    {
        $post = $this->geoPost();

        $response = $this->get(route('posts.show', $post->slug));

        $response->assertOk();
        $response->assertSee('"FAQPage"', false);

        // Google chỉ nhận FAQPage khi câu hỏi hiển thị thật trên trang, nên
        // bỏ hẳn thẻ ld+json ra rồi mới kiểm tra phần người đọc nhìn thấy.
        $visible = preg_replace('/<script type="application\/ld\+json">.*?<\/script>/s', '', $response->getContent());
        $this->assertStringContainsString('Câu hỏi thường gặp', $visible);
        $this->assertStringContainsString('VF 3 đi được bao xa mỗi lần sạc?', $visible);
        $this->assertStringContainsString('Khoảng 210 km theo công bố của hãng.', $visible);
    }

    public function test_jsonld_organization_lay_tu_settings(): void
    {
        Setting::put('site_name', 'Lexus Việt Nam');
        Setting::put('facebook', 'https://facebook.com/lexus');

        $org = JsonLd::organization();

        $this->assertSame('Lexus Việt Nam', $org['name']);
        $this->assertSame('AutoDealer', $org['@type']);
        $this->assertContains('https://facebook.com/lexus', $org['sameAs']);
    }

    public function test_site_tu_van_ban_hang_khai_organization_thay_vi_dai_ly(): void
    {
        config(['catalog.seo.organization.type' => 'Organization']);

        $this->assertSame('Organization', JsonLd::organization()['@type']);
    }

    public function test_trang_chu_co_mot_h1_og_image_jsonld_va_robots(): void
    {
        Setting::put('site_name', 'Lexus Việt Nam');
        Setting::put('social_image', 'catalog/seo/social.webp');
        Product::create(['name' => 'Lexus RZ', 'status' => 'published']);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('name="robots" content="index,follow,max-image-preview:large"', $html);
        $this->assertStringContainsString('property="og:image" content="https://lexus.vn/storage/catalog/seo/social.webp"', $html);
        $this->assertStringContainsString('"@type":"AutoDealer"', $html);
    }

    public function test_canonical_phan_trang_tu_tro_va_search_compare_noindex(): void
    {
        config(['catalog.frontend.per_page' => 1]);
        Product::create(['name' => 'Xe A', 'status' => 'published']);
        Product::create(['name' => 'Xe B', 'status' => 'published']);

        $this->get('/san-pham?page=2')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="https://lexus.vn/san-pham?page=2">', false);

        $this->get('/tim-kiem?q=VF')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex,follow">', false);

        $this->get('/so-sanh?xe=xe-a,xe-b')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex,follow">', false);
    }
}
