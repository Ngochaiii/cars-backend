<?php

namespace App\Support;

/**
 * Đọc "khách đến từ đâu" — mảng nguồn do RememberVisit giữ trong session
 * (gclid, gad_campaignid, utm_*, landing, landed_at), dùng chung cho lượt
 * bấm gọi/Zalo và lead gửi form để hai bảng admin nói cùng một kiểu.
 */
class VisitSource
{
    public const GOOGLE_ADS = 'Google Ads';

    public const DIRECT = 'Vào thẳng / khác';

    public static function isGoogleAds(?array $source): bool
    {
        return filled($source['gclid'] ?? null) || filled($source['gad_campaignid'] ?? null);
    }

    /** "Google Ads" · utm_source · "Vào thẳng / khác" — để cột admin đọc được ngay. */
    public static function label(?array $source): string
    {
        if (static::isGoogleAds($source)) {
            return self::GOOGLE_ADS;
        }

        return ($source['utm_source'] ?? null) ?: self::DIRECT;
    }

    /** "Vào web 19/11 15:48 · /san-pham/vinfast-vf-5-plus · chiến dịch 24450242141" */
    public static function detail(?array $source): ?string
    {
        if (! $source) {
            return null;
        }

        return collect([
            isset($source['landed_at']) ? 'Vào web '.$source['landed_at'] : null,
            $source['landing'] ?? null,
            isset($source['gad_campaignid']) ? 'chiến dịch '.$source['gad_campaignid'] : ($source['utm_campaign'] ?? null),
        ])->filter()->implode(' · ') ?: null;
    }

    /** "13:03 /san-pham/vinfast-vf-5-plus → 13:05 /dat-coc" */
    public static function trailText(?array $trail): string
    {
        return collect($trail ?? [])
            ->map(fn (array $step) => trim(($step['t'] ?? '').' '.($step['p'] ?? '')))
            ->implode(' → ');
    }
}
