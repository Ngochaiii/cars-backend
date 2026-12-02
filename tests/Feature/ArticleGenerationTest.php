<?php

namespace Tests\Feature;

use App\Filament\Resources\Posts\Pages\EditPost;
use App\Jobs\GenerateArticle;
use App\Media\MediaStore;
use App\Models\ArticleGeneration;
use App\Models\Post;
use App\Models\User;
use App\Services\Articles\ArticleDraft;
use App\Services\Articles\ArticlePipeline;
use App\Services\Articles\ArticleReview;
use App\Services\Articles\GenerationRequests;
use App\Services\Articles\PublicationReview;
use App\Support\Url;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ArticleGenerationTest extends TestCase
{
    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->editor = User::create(['name' => 'Editor', 'email' => 'editor@test.local', 'password' => 'test']);
        $this->actingAs($this->editor);
        // Mặc định của hệ thống là chế độ gộp một lời gọi. Nhóm test này đo
        // luồng hai bước nên ghim tắt; các test chế độ gộp tự bật lại.
        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'gemini-3.8-flash', 'services.gemini.fallback_models' => ['gemini-3.7-flash'], 'services.gemini.google_search' => false, 'services.gemini.single_call' => false]);
        app(MediaStore::class)->write('catalog/posts/test.jpg', UploadedFile::fake()->image('cover.jpg')->getContent());
    }

    private function input(): array
    {
        return ['title' => 'Kinh nghiệm xe điện'];
    }

    private function articleResult(): array
    {
        return ['excerpt' => 'Tóm tắt', 'seo_title' => 'Kinh nghiệm xe điện', 'meta_description' => str_repeat('Thông tin xe điện. ', 8), 'keywords' => ['xe điện', 'VinFast', 'lái thử'], 'article_html' => '<p>'.str_repeat('Kinh nghiệm xe điện hữu ích cho người đọc. ', 30).'</p><h2>Chuẩn bị</h2><h2>Lái thử</h2><h2>So sánh</h2>', 'faq' => [['question' => 'Sạc ở đâu?', 'answer' => 'Có nhiều điểm sạc công cộng.']], 'category' => null];
    }

    private function generation(array $attributes = []): ArticleGeneration
    {
        return ArticleGeneration::create(array_merge(['user_id' => $this->editor->id, 'input' => $this->input()], $attributes));
    }

    public function test_repeated_clicks_create_one_persistent_background_request(): void
    {
        $service = app(GenerationRequests::class);
        $first = $service->start($this->editor->id, $this->input());
        $second = $service->start($this->editor->id, $this->input());
        $this->assertSame($first->id, $second->id);
        Queue::assertPushed(GenerateArticle::class, 1);
        Queue::assertPushed(GenerateArticle::class, fn ($job) => $job->connection === 'article_generation' && $job->queue === 'articles');
    }

    public function test_che_do_gop_chi_ton_mot_loi_goi_api(): void
    {
        config(['services.gemini.single_call' => true]);
        $generation = $this->generation();
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($this->articleResult() + ['keyword' => 'kinh nghiệm xe điện'], JSON_UNESCAPED_UNICODE)]]]]]])]);
        $pipeline = app(ArticlePipeline::class);

        // Bước nghiên cứu không gọi mạng nữa: dựng sẵn dữ liệu đối chiếu rồi
        // chuyển thẳng sang viết.
        $pipeline->advance($generation);
        Http::assertNothingSent();
        $this->assertSame('writing', $generation->fresh()->stage);

        $pipeline->advance($generation);
        $pipeline->advance($generation);

        Http::assertSentCount(1);
        $this->assertSame('completed', $generation->fresh()->status);
        $this->assertDatabaseHas('posts', ['status' => 'draft']);
    }

    public function test_che_do_gop_van_giu_duoc_danh_sach_doi_chieu_lien_ket(): void
    {
        config(['services.gemini.single_call' => true]);
        catalog_model('product')::create(['name' => 'VinFast VF 6', 'slug' => 'vinfast-vf-6', 'status' => 'published']);
        $generation = $this->generation();

        app(ArticlePipeline::class)->advance($generation);

        $research = $generation->fresh()->research;
        $this->assertSame([['title' => 'VinFast VF 6', 'url' => Url::absolute('product', 'vinfast-vf-6')]], $research['products']);
        $this->assertFalse($research['grounded']);
    }

    public function test_tat_che_do_gop_thi_van_chay_du_hai_buoc(): void
    {
        config(['services.gemini.single_call' => false]);
        $generation = $this->generation();
        Http::fake(['*' => Http::response(['error' => ['message' => 'Overloaded']], 503)]);

        try {
            app(ArticlePipeline::class)->advance($generation);
        } catch (\RuntimeException) {
        }

        Http::assertSentCount(1);
        $this->assertSame('research', $generation->fresh()->stage);
    }

    public function test_pipeline_saves_each_stage_and_does_not_publish(): void
    {
        $generation = $this->generation();
        Http::fakeSequence()
            ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode(['keyword' => 'xe điện', 'intent' => 'information', 'intent_analysis' => 'Tìm hiểu', 'outline' => ['Chuẩn bị', 'Lái thử', 'So sánh'], 'evidence_notes' => 'Chưa xác minh', 'related_keywords' => [], 'reader_questions' => [], 'missing_information' => []])]]]]]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode($this->articleResult())]]]]]]);
        $pipeline = app(ArticlePipeline::class);
        $pipeline->advance($generation);
        $this->assertSame('writing', $generation->fresh()->stage);
        $this->assertNotNull($generation->fresh()->research);
        $pipeline->advance($generation);
        $this->assertSame('review', $generation->fresh()->stage);
        $this->assertNotNull($generation->fresh()->result);
        $pipeline->advance($generation);
        $this->assertSame('completed', $generation->fresh()->status);
        $this->assertTrue($generation->fresh()->review['requires_editor']);
        $this->assertDatabaseHas('posts', ['status' => 'draft', 'ai_reviewed' => 0]);
        $this->assertDatabaseMissing('posts', ['status' => 'published']);
        Http::assertSentCount(2);
        $this->assertSame(['gemini-3.7-flash'], config('services.gemini.fallback_models'));
    }

    public function test_buoc_nghien_cuu_dat_muc_suy_nghi_thap_cho_nhanh(): void
    {
        $generation = $this->generation();
        Http::fake(['*' => Http::response(['error' => ['message' => 'Overloaded']], 503)]);

        (new GenerateArticle($generation->id, 1))->withFakeQueueInteractions()->handle(app(ArticlePipeline::class));

        Http::assertSent(fn ($request) => data_get($request->data(), 'generationConfig.thinkingConfig.thinkingLevel') === 'low');
    }

    public function test_co_the_tat_muc_suy_nghi_thap_qua_cau_hinh(): void
    {
        config(['services.gemini.research_thinking' => '']);
        $generation = $this->generation();
        Http::fake(['*' => Http::response(['error' => ['message' => 'Overloaded']], 503)]);

        (new GenerateArticle($generation->id, 1))->withFakeQueueInteractions()->handle(app(ArticlePipeline::class));

        Http::assertSent(fn ($request) => ! isset($request->data()['generationConfig']['thinkingConfig']));
    }

    public function test_timeout_retries_with_backoff_and_rotates_model_then_stops(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: timeout test-key'));
        $generation = $this->generation();
        foreach ([20, 45, 90, 180, 300, 420, 600, null] as $delay) {
            $job = (new GenerateArticle($generation->id, 1))->withFakeQueueInteractions();
            $job->handle(app(ArticlePipeline::class));
            if ($delay !== null) {
                $job->assertReleased($delay);
            } else {
                $job->assertNotReleased();
            }
        }
        $generation->refresh();
        $this->assertSame('failed', $generation->status);
        $this->assertSame(8, $generation->failures);
        $this->assertStringNotContainsString('test-key', $generation->last_error);
    }

    public function test_buoc_nghien_cuu_cho_phan_hoi_ngan_hon_buoc_viet(): void
    {
        // Gọi nghiên cứu thành công chỉ mất vài giây; chờ 75 giây như bước viết
        // là đốt sạch một lượt thử vào một kết nối đã treo.
        $timeouts = [];
        Http::fake(function ($request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'] ?? null;

            return Http::response(['error' => ['message' => 'Overloaded']], 503);
        });

        $research = $this->generation();
        try {
            app(ArticlePipeline::class)->advance($research);
        } catch (\RuntimeException) {
        }

        $writing = $this->generation(['stage' => 'writing', 'research' => ['brief' => ['keyword' => 'xe điện']]]);
        try {
            app(ArticlePipeline::class)->advance($writing);
        } catch (\RuntimeException) {
        }

        $this->assertSame(30, $timeouts[0], 'Bước nghiên cứu phải bỏ cuộc sớm.');
        $this->assertSame(100, end($timeouts), 'Bước viết vẫn cần thời gian dài hơn.');
    }

    public function test_thoi_gian_cho_goi_api_luon_nam_gon_trong_thoi_gian_cho_cua_job(): void
    {
        // Đặt nhầm GEMINI_TIMEOUT lớn hơn thời gian chờ của job thì worker giết
        // job giữa chừng, lượt gọi mất trắng mà không ai biết vì sao.
        config(['services.gemini.timeout' => 300]);
        $timeouts = [];
        Http::fake(function ($request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'] ?? null;

            return Http::response(['error' => ['message' => 'Overloaded']], 503);
        });

        $generation = $this->generation(['stage' => 'writing', 'research' => ['brief' => ['keyword' => 'xe điện']]]);
        try {
            app(ArticlePipeline::class)->advance($generation);
        } catch (\RuntimeException) {
        }

        $job = new GenerateArticle($generation->id, 1);
        $this->assertLessThan($job->timeout, end($timeouts), 'Lượt gọi API phải kết thúc trước khi worker giết job.');
        $this->assertSame(100, end($timeouts));
    }

    public function test_job_cho_du_lau_cho_mot_luot_viet_cham(): void
    {
        $job = new GenerateArticle(1, 1);

        // Lượt viết thành công từng mất 66,6 giây; trần 100 giây cần job chờ
        // lâu hơn thế, và retry_after của queue phải lâu hơn job.
        $this->assertGreaterThanOrEqual(140, $job->timeout);
        $this->assertGreaterThan($job->timeout, config('queue.connections.article_generation.retry_after'));
    }

    public function test_kien_nhan_hon_khi_gemini_qua_tai_keo_dai(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: timeout'));
        $generation = $this->generation();

        // Google khuyến nghị backoff theo cấp số nhân; bỏ cuộc sau 4 lượt là quá
        // sớm khi tỉ lệ hỏng phía họ lên tới 90%.
        foreach ([20, 45, 90, 180, 300, 420, 600, null] as $delay) {
            $job = (new GenerateArticle($generation->id, 1))->withFakeQueueInteractions();
            $job->handle(app(ArticlePipeline::class));
            $delay === null ? $job->assertNotReleased() : $job->assertReleased($delay);
        }

        $generation->refresh();
        $this->assertSame('failed', $generation->status);
        $this->assertSame(8, $generation->failures);
    }

    public function test_overload_uses_fallback_on_next_attempt(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Overloaded']], 503)]);
        $generation = $this->generation();
        for ($i = 0; $i < 2; $i++) {
            (new GenerateArticle($generation->id, 1))->withFakeQueueInteractions()->handle(app(ArticlePipeline::class));
        }
        $urls = collect(Http::recorded())->map(fn ($pair) => $pair[0]->url())->all();
        $this->assertStringContainsString('gemini-3.8-flash', $urls[0]);
        $this->assertStringContainsString('gemini-3.7-flash', $urls[1]);
        $this->assertSame('retrying', $generation->fresh()->status);
    }

    private function dailyQuotaResponse(): array
    {
        return ['error' => [
            'code' => 429,
            'status' => 'RESOURCE_EXHAUSTED',
            'message' => 'You exceeded your current quota.',
            'details' => [
                ['@type' => 'type.googleapis.com/google.rpc.QuotaFailure', 'violations' => [[
                    'quotaId' => 'GenerateRequestsPerDayPerProjectPerModel-FreeTier',
                    'quotaValue' => '20',
                ]]],
                ['@type' => 'type.googleapis.com/google.rpc.RetryInfo', 'retryDelay' => '79305s'],
            ],
        ]];
    }

    public function test_het_han_muc_ngay_thi_bao_gio_hoi_chu_khong_thu_lai_mo(): void
    {
        config(['services.gemini.fallback_models' => ['gemini-3.7-flash']]);
        Http::fake(['*' => Http::response($this->dailyQuotaResponse(), 429)]);
        $generation = $this->generation();

        // Hai model trong cấu hình: thử hết cả hai rồi phải dừng, không grind
        // tiếp 6 lượt nữa vì hạn mức ngày không hồi trong vài phút.
        foreach ([true, false] as $conRelease) {
            $job = (new GenerateArticle($generation->id, 1))->withFakeQueueInteractions();
            $job->handle(app(ArticlePipeline::class));
            $conRelease ? $job->assertReleased() : $job->assertNotReleased();
        }

        $generation->refresh();
        $this->assertSame('failed', $generation->status);
        $this->assertStringContainsString('hạn mức ngày', $generation->last_error);
        $this->assertStringContainsString(now()->addSeconds(79305)->timezone('Asia/Ho_Chi_Minh')->format('H:i'), $generation->last_error);
    }

    public function test_mot_model_het_han_muc_van_doi_sang_model_khac(): void
    {
        config(['services.gemini.fallback_models' => ['gemini-3.7-flash']]);
        Http::fakeSequence()
            ->push($this->dailyQuotaResponse(), 429)
            ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode(['keyword' => 'xe điện', 'intent' => 'information', 'intent_analysis' => 'Tìm hiểu', 'outline' => ['A', 'B', 'C'], 'evidence_notes' => '', 'related_keywords' => [], 'reader_questions' => [], 'missing_information' => []])]]]]]]);
        $generation = $this->generation();

        foreach ([1, 2] as $lan) {
            (new GenerateArticle($generation->id, 1))->withFakeQueueInteractions()->handle(app(ArticlePipeline::class));
        }

        $this->assertSame('writing', $generation->fresh()->stage);
    }

    public function test_auth_error_stops_without_retries(): void
    {
        Http::fake(['*' => Http::response([], 403)]);
        $generation = $this->generation();
        $job = (new GenerateArticle($generation->id, 1))->withFakeQueueInteractions();
        $job->handle(app(ArticlePipeline::class));
        $job->assertNotReleased();
        $this->assertSame('failed', $generation->fresh()->status);
    }

    public function test_manual_retry_preserves_checkpoint_and_old_job_cannot_run(): void
    {
        Http::fake();
        $generation = $this->generation(['status' => 'failed', 'stage' => 'writing', 'research' => ['brief' => ['outline' => ['A', 'B', 'C']]]]);
        app(GenerationRequests::class)->retry($generation->id, $this->editor->id);
        $generation->refresh();
        $this->assertSame(2, $generation->run);
        $this->assertSame('writing', $generation->stage);
        $this->assertNotNull($generation->research);
        (new GenerateArticle($generation->id, 1))->withFakeQueueInteractions()->handle(app(ArticlePipeline::class));
        Http::assertNothingSent();
        Queue::assertPushed(GenerateArticle::class, 1);
    }

    public function test_completed_job_is_idempotent_and_worker_failure_is_visible(): void
    {
        Http::fake();
        $generation = $this->generation(['status' => 'completed']);
        $job = (new GenerateArticle($generation->id, 1))->withFakeQueueInteractions();
        $job->handle(app(ArticlePipeline::class));
        $job->failed(null);
        $this->assertSame('completed', $generation->fresh()->status);
        $generation->update(['status' => 'processing']);
        $job->failed(null);
        $this->assertSame('failed', $generation->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_review_flags_missing_sources_links_and_duplicate_content(): void
    {
        $result = $this->articleResult();
        $result['article_html'] .= '<a href="https://example.com/invented">Nguồn</a><p>Giá 500 triệu.</p>';
        Post::create(['title' => $this->input()['title'], 'slug' => 'existing', 'status' => 'published', 'sections' => [['type' => 'text', 'body' => $result['article_html']]]]);
        $generation = $this->generation(['result' => $result, 'research' => ['grounded' => false]]);
        $review = app(ArticleReview::class)->check($generation);
        $this->assertFalse($review['checks']['Có nguồn tìm kiếm trực tiếp']);
        $this->assertNotEmpty($review['similar_articles']);
        $this->assertStringContainsString('Liên kết chưa có', implode(' ', $review['warnings']));
        $this->assertStringContainsString('đối chiếu nguồn', implode(' ', $review['warnings']));
    }

    public function test_che_do_gop_lay_tu_khoa_chinh_tu_chinh_bai_viet(): void
    {
        $result = $this->articleResult();
        // Từ khóa cố ý khác hẳn tiêu đề đầu vào ("Kinh nghiệm xe điện"), nên
        // nếu khối kiểm tra lùi về tiêu đề thì mục này phải trượt.
        $result['keyword'] = 'xe điện đô thị';
        $result['seo_title'] = 'Xe điện đô thị cho người mới';
        // Không có bước nghiên cứu nên brief rỗng: từ khóa phải lấy từ kết quả viết.
        $generation = $this->generation(['result' => $result, 'research' => ['brief' => [], 'single_call' => true]]);

        $review = app(ArticleReview::class)->check($generation);

        $this->assertTrue($review['checks']['Từ khóa chính trong tiêu đề SEO']);
    }

    public function test_writer_tra_ve_tu_khoa_chinh(): void
    {
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($this->articleResult() + ['keyword' => 'xe điện VinFast'], JSON_UNESCAPED_UNICODE)]]]]]])]);

        $result = app(\App\Services\GeminiArticleWriter::class)->generate('Kinh nghiệm xe điện', null);

        $this->assertSame('xe điện VinFast', $result['keyword']);
    }

    public function test_review_canh_bao_the_title_viet_hoa_tung_chu(): void
    {
        $result = $this->articleResult();
        $result['seo_title'] = 'VinFast Limo Green Đồng Hành Cùng Hành Trình Chuyển Đổi Xanh';
        $generation = $this->generation(['result' => $result, 'research' => ['brief' => ['keyword' => 'limo green']]]);

        $review = app(ArticleReview::class)->check($generation);

        $this->assertFalse($review['checks']['Thẻ title viết hoa theo lối tiếng Việt']);
    }

    public function test_review_khong_canh_bao_khi_the_title_viet_hoa_dung(): void
    {
        $result = $this->articleResult();
        $result['seo_title'] = 'VinFast VF 3 cho gia đình nhỏ tại Bắc Giang';
        $generation = $this->generation(['result' => $result, 'research' => ['brief' => ['keyword' => 'vf 3']]]);

        $review = app(ArticleReview::class)->check($generation);

        $this->assertTrue($review['checks']['Thẻ title viết hoa theo lối tiếng Việt']);
    }

    public function test_tu_khoa_chinh_khong_can_trung_nguyen_cum_trong_title(): void
    {
        $result = $this->articleResult();
        $result['seo_title'] = 'VinFast VF 5 Plus có phù hợp chạy dịch vụ ở Bắc Giang không?';
        $generation = $this->generation([
            'result' => $result,
            'research' => ['brief' => ['keyword' => 'VF 5 Plus chạy dịch vụ Bắc Giang']],
        ]);

        $review = app(ArticleReview::class)->check($generation);

        $this->assertTrue($review['checks']['Từ khóa chính trong tiêu đề SEO']);
    }

    public function test_title_lac_de_van_bi_canh_bao_tu_khoa(): void
    {
        $result = $this->articleResult();
        $result['seo_title'] = 'Bảng giá phụ kiện tháng 11';
        $generation = $this->generation([
            'result' => $result,
            'research' => ['brief' => ['keyword' => 'VF 5 Plus chạy dịch vụ Bắc Giang']],
        ]);

        $review = app(ArticleReview::class)->check($generation);

        $this->assertFalse($review['checks']['Từ khóa chính trong tiêu đề SEO']);
    }

    public function test_review_canh_bao_khi_bai_cai_qua_nhieu_lien_ket(): void
    {
        $products = [];
        $result = $this->articleResult();
        foreach (range(1, 8) as $i) {
            $url = Url::absolute('product', 'xe-'.$i);
            $products[] = ['title' => 'Xe '.$i, 'url' => $url];
            $result['article_html'] .= '<p><a href="'.$url.'">Xe '.$i.'</a></p>';
        }
        $generation = $this->generation([
            'result' => $result,
            'research' => ['brief' => ['keyword' => 'xe điện'], 'products' => $products],
        ]);

        $review = app(ArticleReview::class)->check($generation);

        $this->assertStringContainsString('Quá nhiều liên kết', implode(' ', $review['warnings']));
    }

    public function test_review_canh_bao_khi_cau_mo_dau_chua_tra_loi_ngay(): void
    {
        $result = $this->articleResult();
        $result['article_html'] = '<p>Thị trường ô tô Việt Nam những năm gần đây chứng kiến nhiều thay đổi lớn về công nghệ, hạ tầng và thói quen tiêu dùng của người mua xe trên cả nước. '
            .str_repeat('Nội dung dẫn dắt chung chung không nhắc chủ đề. ', 8).'</p><h2>Xe điện là gì?</h2>';
        $generation = $this->generation(['result' => $result, 'research' => ['brief' => ['keyword' => 'xe điện VinFast']]]);

        $review = app(ArticleReview::class)->check($generation);

        $this->assertFalse($review['checks']['Mở đầu trả lời ngay chủ đề chính']);
    }

    public function test_review_dat_khi_cau_mo_dau_tra_loi_ngay(): void
    {
        $result = $this->articleResult();
        $result['article_html'] = '<p>Xe điện VinFast phù hợp với gia đình bốn người nhờ chi phí vận hành thấp. '
            .str_repeat('Phần giải thích chi tiết theo sau. ', 10).'</p><h2>Vì sao?</h2>';
        $generation = $this->generation(['result' => $result, 'research' => ['brief' => ['keyword' => 'xe điện VinFast']]]);

        $review = app(ArticleReview::class)->check($generation);

        $this->assertTrue($review['checks']['Mở đầu trả lời ngay chủ đề chính']);
    }

    public function test_hu_tu_trong_tu_khoa_khong_lam_hong_phep_doi_chieu(): void
    {
        $result = $this->articleResult();
        // Câu mở đầu trả lời thẳng nhưng không chứa chữ "nào" — từ để hỏi,
        // không mang nghĩa, không được tính là thiếu từ khóa.
        $result['article_html'] = '<p>Để giữ giá tốt khi bán lại, người mua VF 7 nên chọn màu ngoại thất trung tính như trắng, đen hoặc xám. '
            .str_repeat('Phần giải thích chi tiết theo sau. ', 10).'</p><h2>Vì sao?</h2>';
        $generation = $this->generation([
            'result' => $result,
            'research' => ['brief' => ['keyword' => 'VF 7 nên chọn màu nào giữ giá']],
        ]);

        $review = app(ArticleReview::class)->check($generation);

        $this->assertTrue($review['checks']['Mở đầu trả lời ngay chủ đề chính']);
    }

    public function test_review_canh_bao_khi_de_muc_khong_phai_cau_hoi(): void
    {
        $result = $this->articleResult();
        $result['article_html'] = '<p>'.str_repeat('Nội dung bài viết. ', 40).'</p>'
            .'<h2>Bảng màu xe có gì?</h2><h2>Bí quyết giữ màu sơn</h2><h2>Trải nghiệm thực tế</h2><h2>Tư vấn mua xe</h2>';
        $generation = $this->generation(['result' => $result, 'research' => ['brief' => ['keyword' => 'nội dung']]]);

        $review = app(ArticleReview::class)->check($generation);

        $this->assertFalse($review['checks']['Phần lớn đề mục là câu hỏi']);
    }

    public function test_review_dat_khi_da_so_de_muc_la_cau_hoi(): void
    {
        $result = $this->articleResult();
        $result['article_html'] = '<p>'.str_repeat('Nội dung bài viết. ', 40).'</p>'
            .'<h2>Bảng màu xe có gì?</h2><h2>Chọn màu nào hợp phong thủy?</h2><h2>Giữ màu sơn thế nào?</h2><h2>Mua ở đâu</h2>';
        $generation = $this->generation(['result' => $result, 'research' => ['brief' => ['keyword' => 'nội dung']]]);

        $review = app(ArticleReview::class)->check($generation);

        $this->assertTrue($review['checks']['Phần lớn đề mục là câu hỏi']);
    }

    public function test_review_canh_bao_bai_qua_ngan(): void
    {
        $generation = $this->generation(['result' => $this->articleResult(), 'research' => ['brief' => ['keyword' => 'xe điện']]]);

        $review = app(ArticleReview::class)->check($generation);

        $this->assertFalse($review['checks']['Bài đủ dài (từ 1.200 từ)']);
    }

    public function test_lien_ket_sang_trang_xe_khong_bi_coi_la_bia_dat(): void
    {
        $product = catalog_model('product')::create(['name' => 'VinFast VF 6', 'slug' => 'vinfast-vf-6', 'status' => 'published']);
        $url = Url::absolute('product', $product->slug);
        $result = $this->articleResult();
        $result['article_html'] .= '<p>Xem thêm <a href="'.$url.'">VinFast VF 6</a>.</p>';
        $generation = $this->generation([
            'result' => $result,
            'research' => ['brief' => ['keyword' => 'xe điện'], 'products' => [['title' => 'VinFast VF 6', 'url' => $url]]],
        ]);

        $review = app(ArticleReview::class)->check($generation);

        $this->assertStringNotContainsString('Liên kết chưa có', implode(' ', $review['warnings']));
    }

    public function test_buoc_viet_duoc_cung_cap_duong_dan_trang_xe(): void
    {
        catalog_model('product')::create(['name' => 'VinFast VF 6', 'slug' => 'vinfast-vf-6', 'status' => 'published']);
        $generation = $this->generation();
        Http::fake(['*' => Http::response(['error' => ['message' => 'Overloaded']], 503)]);

        (new GenerateArticle($generation->id, 1))->withFakeQueueInteractions()->handle(app(ArticlePipeline::class));

        Http::assertSent(fn ($request) => str_contains(json_encode($request->data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '/san-pham/vinfast-vf-6'));
    }

    public function test_publication_requires_editor_confirmation(): void
    {
        $generation = $this->generation(['status' => 'completed']);
        PublicationReview::validate(['ai_generation_id' => $generation->id, 'status' => 'draft']);
        $this->expectException(ValidationException::class);
        PublicationReview::validate(['ai_generation_id' => $generation->id, 'status' => 'published', 'ai_reviewed' => false]);
    }

    public function test_search_sources_are_from_grounding_metadata_not_model_claims(): void
    {
        $input = $this->input() + ['use_search' => true];
        $generation = $this->generation(['input' => $input]);
        $brief = ['keyword' => 'xe điện', 'intent' => 'information', 'intent_analysis' => 'Tìm hiểu xe điện', 'outline' => ['A', 'B', 'C'], 'related_keywords' => ['VinFast'], 'reader_questions' => [], 'evidence_notes' => 'Cần đối chiếu.', 'missing_information' => [], 'sources' => ['https://invented.example']];
        Http::fake(['*' => Http::response(['candidates' => [[
            'content' => ['parts' => [['text' => json_encode($brief)]]],
            'groundingMetadata' => [
                'groundingChunks' => [['web' => ['uri' => 'https://vinfastauto.com/vn_vi', 'title' => 'VinFast']], ['web' => ['uri' => 'javascript:alert(1)', 'title' => 'Unsafe']]],
                'searchEntryPoint' => ['renderedContent' => '<div>Google Search</div>'],
            ],
        ]]])]);
        app(ArticlePipeline::class)->advance($generation);
        $research = $generation->fresh()->research;
        $this->assertTrue($research['grounded']);
        $this->assertSame([['url' => 'https://vinfastauto.com/vn_vi', 'title' => 'VinFast']], $research['sources']);
        $this->assertArrayNotHasKey('sources', $research['brief']);
        Http::assertSent(fn ($request) => isset($request->data()['tools'][0]['googleSearch']));
    }

    public function test_failed_writing_keeps_research_and_restores_configuration(): void
    {
        $research = ['brief' => ['outline' => ['A', 'B', 'C']], 'grounded' => false];
        $generation = $this->generation(['stage' => 'writing', 'research' => $research]);
        $response = [];
        data_set($response, 'candidates.0.content.parts.0.text', '{broken');
        Http::fake(['*' => Http::response($response)]);
        $original = config('services.gemini');
        (new GenerateArticle($generation->id, 1))->withFakeQueueInteractions()->handle(app(ArticlePipeline::class));
        $generation->refresh();
        $this->assertSame('writing', $generation->stage);
        $this->assertSame('retrying', $generation->status);
        $this->assertSame($research, $generation->research);
        $this->assertNull($generation->result);
        $this->assertSame($original, config('services.gemini'));
    }

    public function test_another_editor_cannot_retry_request(): void
    {
        $generation = $this->generation(['status' => 'failed']);
        $other = User::create(['name' => 'Other', 'email' => 'retry-other@test.local', 'password' => 'x']);
        $this->expectException(ModelNotFoundException::class);
        app(GenerationRequests::class)->retry($generation->id, $other->id);
    }

    public function test_editor_can_save_ai_draft_but_must_confirm_before_publishing(): void
    {
        $generation = $this->generation(['status' => 'completed', 'result' => $this->articleResult(), 'review' => ['warnings' => [], 'note' => 'Đọc duyệt']]);
        $post = app(ArticleDraft::class)->apply($generation);
        $component = Livewire::test(EditPost::class, ['record' => $post->getRouteKey()]);

        $component->fillForm(['status' => 'published'])->call('save')->assertHasErrors(['data.ai_reviewed']);
        $this->assertSame('draft', $post->fresh()->status);

        $component->fillForm(['status' => 'published', 'ai_reviewed' => true])->call('save')->assertHasNoErrors();
        $this->assertSame('published', $post->fresh()->status);
    }
}
