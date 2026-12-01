{{-- Nhắc việc tháng — dữ liệu từ MonthlyOffer::reminders(). --}}
<x-filament-widgets::widget>
    <x-filament::section
        heading="Nhắc việc tháng"
        icon="heroicon-o-bell-alert"
        icon-color="warning"
    >
        <ul style="display: grid; gap: .5rem; margin: 0; padding: 0; list-style: none;">
            @foreach ($reminders as $reminder)
                <li style="display: flex; flex-wrap: wrap; gap: .25rem .75rem; align-items: baseline;">
                    <span>{{ $reminder['text'] }}</span>
                    <x-filament::link :href="$offersUrl" size="sm">
                        {{ $reminder['type'] === 'month' ? 'Mở Ưu đãi tháng' : 'Gia hạn hoặc thay ưu đãi' }}
                    </x-filament::link>
                </li>
            @endforeach
        </ul>
    </x-filament::section>
</x-filament-widgets::widget>
