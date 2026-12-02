<?php

namespace App\Models;

use App\Support\VisitSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lead extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'utm'  => 'array',
        ];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(catalog_model('form'));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(catalog_model('product'));
    }

    /**
     * Nguồn của lead nằm trong cột `utm` (json): utm_* gửi kèm form cộng với
     * nguồn đầu phiên do RememberVisit nhớ (gclid, gad_campaignid, landing,
     * landed_at) và `trail` — các trang khách đã xem trước khi gửi.
     */
    public function sourceLabel(): string
    {
        return VisitSource::label($this->utm);
    }

    public function sourceDetail(): ?string
    {
        return VisitSource::detail($this->utm);
    }

    public function trailText(): string
    {
        return VisitSource::trailText($this->utm['trail'] ?? null);
    }
}
