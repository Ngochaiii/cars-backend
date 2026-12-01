<?php

namespace App\Services\Articles;

use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Hết hạn mức NGÀY của Gemini (gói miễn phí: 20 lượt/ngày cho mỗi model).
 * Khác hẳn 429 theo phút hay 503 quá tải: nó không hồi trong vài phút nên thử
 * lại liên tục chỉ tốn thời gian — phải báo đúng giờ hạn mức làm mới.
 */
class DailyQuotaException extends RuntimeException
{
    public function __construct(public readonly string $model, public readonly Carbon $resetAt)
    {
        parent::__construct(
            'Hết hạn mức ngày của Gemini cho model '.$model.' (gói miễn phí cho 20 lượt mỗi ngày với mỗi model). '
            .'Hạn mức làm mới lúc '.$resetAt->timezone('Asia/Ho_Chi_Minh')->format('H:i \n\g\à\y d/m').'. '
            .'Hãy quay lại sau mốc đó rồi bấm Thử lại từ bước đã lưu.',
            429,
        );
    }
}
