<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Gửi một tin chữ vào nhóm Zalo của đội tư vấn qua Zalo Bot Platform
 * (bot-api.zaloplatforms.com). Thiếu token hoặc chat_id thì không làm gì.
 *
 * Zalo lỗi thì chỉ ghi log: lead và lượt bấm đã lưu rồi, không được hỏng theo.
 */
class ZaloBot
{
    /** Zalo cắt ở 2000 ký tự. */
    protected const MAX_LENGTH = 2000;

    public static function send(string $text): void
    {
        $token = config('services.zalo_bot.token');
        $chatId = config('services.zalo_bot.chat_id');

        if (blank($token) || blank($chatId)) {
            return;
        }

        try {
            $response = Http::timeout(5)->post("https://bot-api.zaloplatforms.com/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text'    => mb_substr($text, 0, self::MAX_LENGTH),
            ]);

            if (! $response->json('ok')) {
                Log::warning('Zalo bot gửi tin lỗi', ['status' => $response->status(), 'body' => $response->json('description')]);
            }
        } catch (\Throwable $e) {
            Log::warning('Zalo bot gửi tin lỗi', ['error' => $e->getMessage()]);
        }
    }
}
