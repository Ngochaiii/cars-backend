<?php

namespace App\Models;

use App\Support\VisitSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một lượt khách bấm nút gọi / Zalo trên web — xem ContactClickController.
 */
class ContactClick extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'source' => 'array',
            'trail'  => 'array',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(catalog_model('product'));
    }

    /** "Google Ads" · utm_source · "Vào thẳng / khác" — để cột admin đọc được ngay. */
    public function sourceLabel(): string
    {
        return VisitSource::label($this->source);
    }

    /** "13:03 /san-pham/vinfast-vf-5-plus → 13:05 /dat-coc" */
    public function trailText(): string
    {
        return VisitSource::trailText($this->trail);
    }
}
