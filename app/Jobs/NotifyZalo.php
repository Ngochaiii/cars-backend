<?php

namespace App\Jobs;

use App\Models\ContactClick;
use App\Support\VisitSource;
use App\Support\ZaloBot;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Báo vào nhóm Zalo khi có lead mới hoặc khách bấm gọi / Zalo.
 *
 * Gửi form thì báo đủ thông tin khách nhập; bấm gọi / Zalo chỉ báo nguồn
 * quảng cáo và giờ bấm.
 *
 * Gọi bằng dispatchAfterResponse, không qua hàng đợi: khách không phải chờ,
 * và tin vẫn tới khi worker hàng đợi không chạy.
 */
class NotifyZalo
{
    use Dispatchable;

    public function __construct(public Model $record) {}

    public function handle(): void
    {
        $this->record->refresh();

        ZaloBot::send($this->record instanceof ContactClick ? $this->clickText() : $this->leadText());
    }

    /** Gửi form: đủ mọi ô khách đã nhập, gắn nhãn theo form_fields. */
    protected function leadText(): string
    {
        $lead = $this->record->loadMissing(['form.fields', 'product']);

        $labels = $lead->form?->fields->pluck('label', 'key') ?? collect();
        $fields = collect($lead->data ?? [])
            ->map(fn ($value) => is_array($value) ? implode(', ', array_filter($value, 'is_scalar')) : $value)
            ->filter(fn ($value) => filled($value) && is_scalar($value))
            ->map(fn ($value, $key) => ($labels[$key] ?? $key).': '.$value);

        return $this->lines([
            '📝 KHÁCH GỬI FORM · '.($lead->form?->name ?? 'Form'),
            'Lúc: '.$lead->created_at->format('H:i d/m/Y'),
            ...$fields->values()->all(),
            $lead->product ? 'Xe: '.$lead->product->name : null,
            'Nguồn: '.$this->source($lead->utm),
            $lead->location ? 'Khu vực: '.$lead->location : null,
            filled($trail = $lead->trailText()) ? 'Đã xem: '.$trail : null,
        ]);
    }

    /** Bấm gọi / Zalo: chỉ báo từ quảng cáo nào, lúc mấy giờ. */
    protected function clickText(): string
    {
        $click = $this->record;

        return $this->lines([
            $click->channel === 'zalo' ? '💬 Khách bấm Zalo' : '📞 Khách bấm gọi',
            'Lúc: '.$click->created_at->format('H:i d/m/Y'),
            'Nguồn: '.$this->source($click->source),
        ]);
    }

    /** "Google Ads · chiến dịch 24450242141" · "facebook · tet2027" · "Vào thẳng / khác" */
    protected function source(?array $source): string
    {
        $campaign = filled($source['gad_campaignid'] ?? null)
            ? 'chiến dịch '.$source['gad_campaignid']
            : ($source['utm_campaign'] ?? null);

        return collect([VisitSource::label($source), $campaign])->filter()->implode(' · ');
    }

    /** @param array<int, ?string> $lines */
    protected function lines(array $lines): string
    {
        return implode("\n", array_filter($lines));
    }
}
