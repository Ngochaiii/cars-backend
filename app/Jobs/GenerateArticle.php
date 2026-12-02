<?php

namespace App\Jobs;

use App\Models\ArticleGeneration;
use App\Services\Articles\ArticlePipeline;
use App\Services\Articles\DailyQuotaException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateArticle implements ShouldQueue
{
    use Queueable;

    /** Số lượt hỏng liên tiếp trước khi chuyển sang trạng thái tạm dừng. */
    private const MAX_FAILURES = 8;

    /** Giãn cách giữa các lượt, tính bằng giây. */
    private const BACKOFF = [20, 45, 90, 180, 300, 420, 600];

    public int $tries = 40;

    public int $timeout = 140;

    public bool $failOnTimeout = true;

    public function __construct(public int $generationId, public int $run)
    {
        $this->onConnection('article_generation')->onQueue('articles');
    }

    public function middleware(): array
    {
        // Khoá phải sống lâu hơn một lượt chạy (140s) để job chết giữa chừng
        // không khoá vĩnh viễn, nhưng ngắn hơn retry_after 180s của queue.
        return [(new WithoutOverlapping('article-'.$this->generationId))->releaseAfter(15)->expireAfter(170)];
    }

    public function handle(ArticlePipeline $pipeline): void
    {
        $generation = ArticleGeneration::find($this->generationId);
        if (! $generation || $generation->run !== $this->run || in_array($generation->status, ['completed', 'failed'], true)) {
            return;
        }
        $generation->update(['status' => 'processing', 'next_attempt_at' => null]);
        try {
            $pipeline->advance($generation);
            if ($generation->fresh()->status !== 'completed') {
                $this->release(1);
            }
        } catch (Throwable $exception) {
            $failures = $generation->failures + 1;
            // Google có những đợt từ chối kéo dài hàng chục phút (503 "high
            // demand" lẫn kết nối treo) và chính tài liệu của họ khuyên thử lại
            // theo cấp số nhân. Bỏ cuộc sau 4 lượt là quá sớm.
            $terminal = $failures >= self::MAX_FAILURES || in_array((int) $exception->getCode(), [400, 401, 403], true);

            // Hạn mức ngày không hồi trong vài phút. Thử hết lượt model đã cấu
            // hình rồi thì dừng, đừng grind thêm nửa tiếng vô ích.
            if ($exception instanceof DailyQuotaException && $failures >= $this->modelCount()) {
                $terminal = true;
            }

            $delay = self::BACKOFF[$failures - 1] ?? self::BACKOFF[count(self::BACKOFF) - 1];
            // API keys and raw request payloads must never be persisted in user-facing errors.
            $message = str_replace((string) config('services.gemini.key'), '[redacted]', $exception->getMessage());
            if ($exception instanceof ConnectionException) {
                $message = 'Gemini chưa phản hồi trong thời gian chờ hoặc kết nối mạng bị gián đoạn. Hệ thống giữ nguyên tiến độ để thử lại.';
            }
            $generation->update([
                'status' => $terminal ? 'failed' : 'retrying',
                'failures' => $failures,
                'last_error' => mb_substr($message, 0, 800),
                'next_attempt_at' => $terminal ? null : now()->addSeconds($delay),
            ]);
            Log::warning('Article generation attempt failed', ['id' => $generation->id, 'stage' => $generation->stage, 'attempt' => $failures]);
            if (! $terminal) {
                $this->release($delay);
            }
        }
    }

    /** Số model đã cấu hình — thử hết chừng đó là đã chạm mọi hạn mức riêng. */
    private function modelCount(): int
    {
        $models = array_filter([
            config('services.gemini.model'),
            ...(array) config('services.gemini.fallback_models', []),
        ]);

        return max(1, count(array_unique($models)));
    }

    public function failed(?Throwable $exception): void
    {
        ArticleGeneration::whereKey($this->generationId)->where('run', $this->run)
            ->whereNotIn('status', ['completed', 'failed'])->update([
                'status' => 'failed', 'next_attempt_at' => null,
                'last_error' => 'Tiến trình bị gián đoạn hoặc vượt thời gian cho phép. Bạn có thể thử lại từ bước đã lưu.',
            ]);
    }
}
