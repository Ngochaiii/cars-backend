<?php

namespace App\Services;

use App\Media\MediaStore;
use App\Services\Articles\ArticleEditorial;
use App\Support\Url;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;

class GeminiArticleWriter
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    public function __construct(private readonly MediaStore $media) {}

    /**
     * @return array{excerpt:string,article_html:string,seo_title:string,meta_description:string,keywords:array<int,string>,keyword:string,faq:array<int,array{question:string,answer:string}>,category:?string}
     */
    public function generate(string $title, ?string $imagePath = null, ?string $instructions = null): array
    {
        $key = trim((string) config('services.gemini.key'));
        $model = trim((string) config('services.gemini.model', 'gemini-3.8-flash'));

        if ($key === '') {
            throw new RuntimeException('Gemini chưa được cấu hình. Hãy thêm GEMINI_API_KEY vào file .env.');
        }

        if (! preg_match('/^[a-zA-Z0-9._-]+$/', $model)) {
            throw new RuntimeException('Tên model Gemini trong cấu hình không hợp lệ.');
        }

        // Ảnh bìa là tùy chọn: luồng mới chỉ bắt buộc tiêu đề.
        $image = filled($imagePath) ? $this->imagePart($imagePath) : null;
        $payload = $this->payload($title, $instructions, $image);
        $models = $this->models($model);
        $rounds = max(1, (int) config('services.gemini.retry_rounds', 3));
        $response = null;
        $usedModel = $model;
        $exhausted = [];

        // Google trả 503 "high demand" theo từng đợt vài giây trên các model flash
        // mới. Vì vậy thử hết danh sách model một lượt, nếu vẫn quá tải thì nghỉ
        // 2s, 4s… rồi lặp lại toàn bộ danh sách thay vì chỉ gọi mỗi model một lần.
        // Model trả 429 (chạm hạn mức API) bị loại khỏi các đợt sau.
        for ($round = 1; $round <= $rounds; $round++) {
            $remaining = array_values(array_diff($models, $exhausted));

            if ($remaining === []) {
                break;
            }

            if ($round > 1) {
                Sleep::for(2 ** ($round - 1))->seconds();
            }

            foreach ($remaining as $candidateModel) {
                $usedModel = $candidateModel;

                try {
                    $response = Http::connectTimeout(10)
                        ->timeout((int) config('services.gemini.timeout', 90))
                        ->acceptJson()
                        ->withHeaders(['x-goog-api-key' => $key])
                        ->post(sprintf(self::ENDPOINT, $candidateModel), $payload);
                } catch (ConnectionException $exception) {
                    Log::warning('Gemini: không kết nối được', ['model' => $candidateModel, 'error' => $exception->getMessage()]);

                    $detail = $exception->getMessage();
                    $message = match (true) {
                        str_contains($detail, 'cURL error 28:') => 'Gemini phản hồi quá thời gian chờ '.(int) config('services.gemini.timeout', 90).' giây. Hãy thử lại hoặc tăng GEMINI_TIMEOUT trong cấu hình máy chủ.',
                        str_contains($detail, 'cURL error 6:') => 'Máy chủ website không phân giải được tên miền Gemini. Hãy kiểm tra DNS và kết nối Internet của máy chủ.',
                        str_contains($detail, 'cURL error 60:') => 'Máy chủ website không xác thực được chứng chỉ HTTPS của Gemini. Hãy kiểm tra chứng chỉ CA trên máy chủ.',
                        default => 'Không kết nối được tới Gemini. Hãy kiểm tra kết nối mạng của máy chủ và thử lại.',
                    };

                    throw new RuntimeException($message, previous: $exception);
                }

                if (! $response->successful()) {
                    Log::warning('Gemini: HTTP lỗi', [
                        'model' => $candidateModel,
                        'round' => $round,
                        'status' => $response->status(),
                        'error' => Str::limit((string) $response->json('error.message'), 300),
                    ]);
                }

                if ($response->status() === 429) {
                    $exhausted[] = $candidateModel;

                    continue;
                }

                if (! in_array($response->status(), [500, 502, 503, 504], true)) {
                    break 2;
                }
            }
        }

        if ($response === null) {
            throw new RuntimeException('Không có model Gemini hợp lệ để tạo bài viết.');
        }

        if ($response->failed()) {
            if ($response->status() === 429) {
                throw new RuntimeException(
                    'Gemini đang hết hạn mức của dự án API (HTTP 429). Hạn mức phụ thuộc model và dự án; '
                    .'hãy thử lại sau vài phút hoặc sang ngày mai, hoặc bật Billing trong Google AI Studio để nâng hạn mức.',
                );
            }

            if (in_array($response->status(), [500, 502, 503, 504], true)) {
                throw new RuntimeException(
                    'Gemini đang quá tải hoặc tạm thời gián đoạn (HTTP '.$response->status().'). '
                    .'Hệ thống đã thử lại nhưng chưa thành công; vui lòng thử lại sau ít phút.',
                );
            }

            $detail = Str::limit((string) $response->json('error.message'), 180);

            throw new RuntimeException(
                'Gemini không tạo được bài viết (HTTP '.$response->status().').'
                .($detail !== '' ? ' '.$detail : ''),
                $response->status(),
            );
        }

        $text = collect($response->json('candidates.0.content.parts', []))
            ->pluck('text')
            ->filter()
            ->implode('');

        $context = [
            'model' => $usedModel,
            'finish_reason' => $response->json('candidates.0.finishReason'),
            'usage' => $response->json('usageMetadata'),
            'text' => Str::limit($text, 500),
        ];

        // Gemini 3.x tính cả token "suy nghĩ" (~2.000–2.500) vào trần này,
        // nên trần thấp sẽ cắt cụt JSON giữa chừng và báo lỗi định dạng sai lệch.
        if ($response->json('candidates.0.finishReason') === 'MAX_TOKENS') {
            Log::warning('Gemini: bài bị cắt vì hết trần token', $context);

            throw new RuntimeException(
                'Bài viết bị cắt vì vượt trần token đầu ra của Gemini. '
                .'Hãy tăng GEMINI_MAX_OUTPUT_TOKENS trong file .env (khuyến nghị 8192 trở lên) rồi tạo lại bài.',
            );
        }

        if ($text === '') {
            Log::warning('Gemini: không trả về nội dung', $context + ['body' => Str::limit($response->body(), 800)]);

            throw new RuntimeException('Gemini không trả về nội dung. Vui lòng thử lại.');
        }

        try {
            $result = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            Log::warning('Gemini: JSON không hợp lệ', $context);

            throw new RuntimeException('Gemini trả về dữ liệu không đúng định dạng. Vui lòng tạo lại bài.');
        }

        try {
            return $this->normalize($result);
        } catch (RuntimeException $exception) {
            Log::warning('Gemini: '.$exception->getMessage(), $context + [
                'keys' => is_array($result) ? array_keys($result) : gettype($result),
            ]);

            throw $exception;
        }
    }

    /**
     * @param  array{mimeType:string,data:string}|null  $image
     * @return array<string, mixed>
     */
    private function payload(string $title, ?string $instructions, ?array $image): array
    {
        $siteName = catalog_setting('site_name', config('app.name'));
        $extra = filled($instructions) ? trim((string) $instructions) : 'Không có yêu cầu bổ sung.';
        $useGoogleSearch = (bool) config('services.gemini.google_search', false);
        $source = $image !== null ? 'ảnh đi kèm, ' : '';
        $keywordResearch = $useGoogleSearch
            ? 'Hãy phân tích '.$source.'ngữ cảnh và dùng Google Search để xác định nhu cầu tìm kiếm cùng các cụm từ đang được quan tâm có liên quan trực tiếp đến tiêu đề.'
            : 'Hãy phân tích '.$source.'ngữ cảnh và ý định tìm kiếm để chọn các cụm từ khóa sát chủ đề. Không khẳng định chúng là xu hướng thời gian thực khi không có dữ liệu tìm kiếm.';
        $products = $this->productPages();
        $productLine = $products === []
            ? 'Website chưa có trang xe nào để dẫn liên kết; không tự tạo đường dẫn.'
            : 'Dẫn liên kết tới trang của dòng xe mà bài đang nói đến, 1–2 lần, bằng thẻ a với anchor text tự nhiên (không dùng "bấm vào đây"). Toàn bài có tối đa 4 liên kết; không liệt kê các dòng xe khác chỉ để chèn link. Chỉ dùng đúng các URL này, không tự bịa đường dẫn khác: '
                .collect($products)->map(fn (array $item): string => $item['title'].' → '.$item['url'])->implode(' ; ');
        $categories = $this->categories();
        $categoryLine = $categories === []
            ? 'Website chưa có chuyên mục nào; trả về chuỗi rỗng ở trường category.'
            : 'Chọn một chuyên mục phù hợp nhất trong danh sách sau và trả về đúng tên: '.implode(' | ', $categories).'. Không khớp mục nào thì trả về chuỗi rỗng.';

        $prompt = <<<PROMPT
        Viết một bài tin tức tiếng Việt hoàn chỉnh cho website đại lý {$siteName}.

        Tiêu đề do biên tập viên cung cấp: {$title}
        Yêu cầu bổ sung: {$extra}
        Ngày hiện tại: {$this->today()}

        {$keywordResearch} Chỉ dùng thông tin có thể kiểm chứng; không tự bịa giá bán, thông số, khuyến mại hay thời hạn. Không sao chép câu văn từ nguồn khác.

        Yêu cầu biên tập và SEO:
        - Bài dài 1.300–1.500 từ, mở đầu trả lời nhanh đúng ý định tìm kiếm.
        - Văn phong tự nhiên, hữu ích, dễ đọc; ưu tiên thông tin thực tế cho người đang tìm hiểu xe VinFast.
        - Tư vấn như người hiểu xe tại Bắc Giang. Nêu ai phù hợp, khi nào nên cân nhắc lựa chọn khác và đánh đổi thực tế. Không giả vờ đã lái thử hoặc biết tình hình địa phương khi thiếu dữ liệu.
        - Tránh văn mẫu như “trong bối cảnh hiện nay”, “không thể phủ nhận”, “vượt trội”, “hoàn toàn phù hợp”, “hoàn hảo”. Khi so sánh, nêu đối tượng, phiên bản, tiêu chí và căn cứ ngay gần nhận định. Thiếu nguồn thì bỏ kết luận hơn kém. Với chi phí, ghi rõ giả định và cách tính.
        - Viết tiếng Việt, giữ tên riêng, thuật ngữ và đơn vị kỹ thuật. Không chào hỏi, xác nhận yêu cầu, mời người đọc nhắn cho AI hay dùng dấu câu để tung hô. Không để đoạn rỗng, chú thích HTML hoặc ngắt dòng liên tiếp.
        - Tự xác định MỘT từ khóa chính của bài (trường keyword), dạng người đọc thật sự gõ vào Google, rồi bám sát nó xuyên suốt tiêu đề SEO, câu mở đầu và các đề mục.
        - Chọn 5–10 từ khóa/cụm từ khóa sát chủ đề và có ý định tìm kiếm rõ ràng. Đưa chúng vào bài tự nhiên cùng các biến thể ngữ nghĩa; tuyệt đối không nhồi từ khóa.
        - Chỉ xuất nội dung thân bài bằng HTML sạch: p, h2, h3, strong, em, ul, ol, li, blockquote, table, thead, tbody, tr, th, td và a. Không dùng h1 vì tiêu đề trang đã là h1. Không dùng Markdown, script, style, iframe hoặc code fence.
        - Có 3–6 đề mục h2/h3, đoạn văn ngắn, danh sách khi phù hợp và kết bài có lời mời liên hệ đại lý nhẹ nhàng, cụ thể theo chủ đề (tính chi phí theo số km, xem màu thực tế hoặc lái thử). Tránh lời hứa hỗ trợ chung chung.
        - SEO title dài tối đa 70 ký tự; meta description 140–165 ký tự; tóm tắt tối đa 400 ký tự.
        - SEO title viết hoa theo lối tiếng Việt: chỉ viết hoa chữ cái đầu câu và tên riêng (VinFast, VF 6, Bắc Giang). Tuyệt đối không viết hoa đầu mỗi từ theo kiểu tiếng Anh.

        Yêu cầu để máy tìm kiếm và trợ lý AI trích dẫn được (GEO):
        - CÂU ĐẦU TIÊN của bài phải là câu trả lời trực tiếp cho đúng câu hỏi hoặc chủ đề của tiêu đề và chứa từ khóa chính. Cấm mở bài bằng câu dẫn chung về thị trường, xu hướng hay thương hiệu.
        - Cả đoạn đầu dài 2–3 câu, đứng độc lập, không cần đọc phần sau mới hiểu.
        - Ngay sau đoạn đầu, đặt một danh sách ul gồm 3–5 gạch đầu dòng "ý chính" — mỗi dòng là một câu hoàn chỉnh, có thể trích dẫn riêng.
        - Ít nhất 3 trong 4 đề mục h2 phải là câu hỏi người đọc thật sự gõ vào Google và kết thúc bằng dấu hỏi.
        - Mỗi đoạn chỉ nói một ý; nêu rõ điều kiện, phạm vi và thời điểm áp dụng của mọi con số.
        - {$productLine}
        - {$categoryLine}

        PROMPT;

        $schema = [
            'type' => 'object',
            'properties' => [
                'excerpt' => ['type' => 'string', 'description' => 'Tóm tắt hấp dẫn, tối đa 400 ký tự.'],
                'article_html' => ['type' => 'string', 'description' => 'Toàn bộ thân bài dưới dạng HTML sạch, không có h1.'],
                'seo_title' => ['type' => 'string', 'description' => 'SEO title tối đa 70 ký tự.'],
                'meta_description' => ['type' => 'string', 'description' => 'Meta description từ 140 đến 165 ký tự.'],
                'keywords' => [
                    'type' => 'array',
                    'description' => '5 đến 10 cụm từ khóa đã được dùng tự nhiên trong bài.',
                    'items' => ['type' => 'string'],
                    'minItems' => 5,
                    'maxItems' => 10,
                ],
                'faq' => [
                    'type' => 'array',
                    'description' => '3 đến 5 câu hỏi người đọc hay tìm kiếm, mỗi câu trả lời 2–4 câu và đứng độc lập được.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'question' => ['type' => 'string'],
                            'answer' => ['type' => 'string'],
                        ],
                        'required' => ['question', 'answer'],
                    ],
                    'minItems' => 3,
                    'maxItems' => 5,
                ],
                'category' => ['type' => 'string', 'description' => 'Tên chuyên mục phù hợp nhất, lấy đúng trong danh sách được cung cấp.'],
                'keyword' => ['type' => 'string', 'description' => 'Một từ khóa chính duy nhất của bài, dạng người đọc thật sự gõ vào Google.'],
            ],
            'required' => ['excerpt', 'article_html', 'seo_title', 'meta_description', 'keywords', 'faq', 'category', 'keyword'],
            'additionalProperties' => false,
        ];

        $payload = [
            'systemInstruction' => [
                'parts' => [[
                    'text' => 'Bạn là biên tập viên ô tô và chuyên gia SEO nội dung. Ưu tiên độ chính xác, tính hữu ích và ngôn ngữ tự nhiên hơn mật độ từ khóa.',
                ]],
            ],
            'contents' => [[
                'role' => 'user',
                'parts' => array_values(array_filter([
                    $image !== null ? ['inlineData' => $image] : null,
                    ['text' => $prompt],
                ])),
            ]],
            'generationConfig' => [
                'temperature' => 0.75,
                'maxOutputTokens' => (int) config('services.gemini.max_output_tokens', 12288),
                'responseFormat' => [
                    'text' => [
                        'mimeType' => 'APPLICATION_JSON',
                        'schema' => $schema,
                    ],
                ],
            ],
        ];

        if ($useGoogleSearch) {
            $payload['tools'] = [['googleSearch' => (object) []]];
        }

        return $payload;
    }

    /** @return array{mimeType:string,data:string} */
    private function imagePart(string $path): array
    {
        $bytes = $this->media->read($path);

        if ($bytes === null || $bytes === '') {
            throw new RuntimeException('Không đọc được ảnh bìa. Hãy tải ảnh lên lại rồi thử tiếp.');
        }

        $maxBytes = (int) config('services.gemini.max_inline_image_bytes', 10 * 1024 * 1024);

        if (strlen($bytes) > $maxBytes) {
            throw new RuntimeException('Ảnh bìa quá lớn để gửi cho Gemini. Hãy dùng ảnh dưới 10 MB.');
        }

        $info = @getimagesizefromstring($bytes);
        $mime = is_array($info) ? ($info['mime'] ?? null) : null;

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'], true)) {
            throw new RuntimeException('Định dạng ảnh bìa không được Gemini hỗ trợ.');
        }

        return [
            'mimeType' => $mime,
            'data' => base64_encode($bytes),
        ];
    }

    /**
     * @return array{excerpt:string,article_html:string,seo_title:string,meta_description:string,keywords:array<int,string>}
     */
    private function normalize(mixed $result): array
    {
        if (! is_array($result)) {
            throw new RuntimeException('Gemini trả về nội dung không đúng cấu trúc. Vui lòng tạo lại bài.');
        }

        $article = ArticleEditorial::clean((string) ($result['article_html'] ?? ''));
        $article = preg_replace('/<\/?h1\b[^>]*>/i', '', $article) ?? $article;
        $keywords = collect($result['keywords'] ?? [])
            ->filter(fn (mixed $keyword): bool => is_string($keyword) && filled($keyword))
            ->map(fn (string $keyword): string => trim($keyword))
            ->unique(fn (string $keyword): string => Str::lower($keyword))
            ->take(10)
            ->values()
            ->all();

        if (mb_strlen(trim(strip_tags($article))) < 300 || count($keywords) < 3) {
            throw new RuntimeException('Bài Gemini tạo ra quá ngắn hoặc thiếu từ khóa. Vui lòng tạo lại bài.');
        }

        foreach (['excerpt', 'seo_title', 'meta_description'] as $field) {
            if (blank($result[$field] ?? null)) {
                throw new RuntimeException('Gemini trả về thiếu thông tin SEO. Vui lòng tạo lại bài.');
            }
        }

        return [
            'excerpt' => Str::limit(trim((string) $result['excerpt']), 400, ''),
            'article_html' => $article,
            'seo_title' => Str::limit(trim((string) $result['seo_title']), 70, ''),
            'meta_description' => Str::limit(trim((string) $result['meta_description']), 170, ''),
            'keywords' => $keywords,
            'keyword' => trim((string) ($result['keyword'] ?? '')) ?: ($keywords[0] ?? ''),
            'faq' => $this->faq($result['faq'] ?? []),
            'category' => $this->category($result['category'] ?? null),
        ];
    }

    /**
     * Chỉ giữ cặp hỏi–đáp đủ cả hai phần; câu trả lời là văn bản thuần để
     * dùng lại được trong JSON-LD FAQPage.
     *
     * @return array<int, array{question:string,answer:string}>
     */
    private function faq(mixed $items): array
    {
        return collect(is_array($items) ? $items : [])
            ->map(fn (mixed $item): array => [
                'question' => is_array($item) ? trim(strip_tags((string) ($item['question'] ?? ''))) : '',
                'answer' => is_array($item) ? trim(strip_tags((string) ($item['answer'] ?? ''))) : '',
            ])
            ->filter(fn (array $item): bool => $item['question'] !== '' && $item['answer'] !== '')
            ->map(fn (array $item): array => [
                'question' => Str::limit($item['question'], 300, ''),
                'answer' => Str::limit($item['answer'], 1200, ''),
            ])
            ->take(5)
            ->values()
            ->all();
    }

    /** Chỉ nhận tên chuyên mục đang có thật, tránh tạo chuyên mục rác. */
    private function category(mixed $name): ?string
    {
        $name = trim((string) $name);

        if ($name === '') {
            return null;
        }

        return collect($this->categories())
            ->first(fn (string $existing): bool => Str::lower($existing) === Str::lower($name));
    }

    /**
     * Trang xe là đích chuyển đổi của bài viết, nên AI cần URL thật để dẫn
     * liên kết thay vì chỉ nhắc tên xe.
     *
     * @return array<int, array{title:string,url:string}>
     */
    private function productPages(): array
    {
        return catalog_model('product')::published()->orderBy('sort')->limit(50)->get(['name', 'slug'])
            ->map(fn ($product): array => ['title' => $product->name, 'url' => Url::absolute('product', $product->slug)])
            ->all();
    }

    /** @return array<int, string> */
    private function categories(): array
    {
        return catalog_model('post_category')::orderBy('name')->pluck('name')->all();
    }

    private function today(): string
    {
        return now()->toDateString();
    }

    /** @return array<int, string> */
    private function models(string $primary): array
    {
        $fallbacks = config('services.gemini.fallback_models', []);
        $fallbacks = is_string($fallbacks) ? explode(',', $fallbacks) : (array) $fallbacks;

        $models = collect([$primary, ...$fallbacks])
            ->map(fn (mixed $model): string => trim((string) $model))
            ->filter()
            ->unique()
            ->values()
            ->all();

        foreach ($models as $model) {
            if (! preg_match('/^[a-zA-Z0-9._-]+$/', $model)) {
                throw new RuntimeException('Tên model Gemini dự phòng trong cấu hình không hợp lệ.');
            }
        }

        return $models;
    }
}
