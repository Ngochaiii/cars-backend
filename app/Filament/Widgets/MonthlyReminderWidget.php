<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\ManageMonthlyOffers;
use App\Support\MonthlyOffer;
use Filament\Widgets\Widget;

/**
 * "Nhắc việc tháng" trên Dashboard: website tự đổi tháng, nhưng quảng cáo
 * Google Ads và ưu đãi vẫn do người bán sửa tay — widget nhắc đúng lúc đó.
 * Không có gì cần nhắc thì không render gì cả.
 */
class MonthlyReminderWidget extends Widget
{
    protected string $view = 'filament.widgets.monthly-reminder';

    protected static ?int $sort = -2;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return MonthlyOffer::reminders() !== [];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'reminders' => MonthlyOffer::reminders(),
            'offersUrl' => ManageMonthlyOffers::getUrl(),
        ];
    }
}
