<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Support\Catalog;
use App\Support\MonthlyOffer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/**
 * "Ưu đãi tháng" — người bán nhập khuyến mãi đang chạy một lần, trang xe tự
 * hiện cạnh giá và tự ẩn khi hết hạn (specs/001-gia-uu-dai-theo-thang).
 *
 * Lưu cả danh sách vào settings.monthly_offers — không bảng mới, không
 * migration. Mỗi dòng đúng 5 ô, ngày có sẵn mặc định.
 */
class ManageMonthlyOffers extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'uu-dai-thang';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function getNavigationLabel(): string
    {
        return 'Ưu đãi tháng';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Cấu hình';
    }

    public function getTitle(): string
    {
        return 'Ưu đãi tháng';
    }

    public static function shouldRegisterNavigation(): bool
    {
        return Catalog::feature('monthly_offer');
    }

    /** Giá trị mặc định khi bấm "+ Thêm ưu đãi": hôm nay → cuối tháng. */
    public static function defaultRow(): array
    {
        $today = Carbon::now()->setTimezone(config('app.timezone'));

        return [
            'starts_on' => $today->toDateString(),
            'ends_on' => $today->copy()->endOfMonth()->toDateString(),
            'active' => true,
        ];
    }

    public function mount(): void
    {
        $rows = Setting::get(MonthlyOffer::SETTING, []);

        $this->form->fill(['offers' => is_array($rows) ? array_values($rows) : []]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Repeater::make('offers')
                    ->hiddenLabel()
                    ->addActionLabel('+ Thêm ưu đãi')
                    ->defaultItems(0)
                    ->reorderableWithDragAndDrop()
                    ->collapsible()
                    ->cloneable()
                    ->columns(2)
                    ->columnSpanFull()
                    ->itemLabel(fn (array $state): string => static::itemLabel($state))
                    ->schema([
                        TextInput::make('text')
                            ->label('Nội dung ưu đãi')
                            ->placeholder('VD: Giảm 9%, còn từ 636 triệu')
                            ->required()
                            ->minLength(3)
                            ->maxLength(80)
                            ->columnSpanFull(),

                        DatePicker::make('starts_on')
                            ->label('Từ ngày')
                            ->required()
                            ->default(fn () => static::defaultRow()['starts_on']),

                        DatePicker::make('ends_on')
                            ->label('Đến ngày')
                            ->required()
                            ->afterOrEqual('starts_on')
                            ->default(fn () => static::defaultRow()['ends_on'])
                            ->validationMessages(['after_or_equal' => 'Ngày kết thúc phải từ ngày bắt đầu trở đi.']),

                        Select::make('product_ids')
                            ->label('Dòng xe áp dụng')
                            ->helperText('Để trống = áp dụng cho mọi xe.')
                            ->multiple()
                            ->options(fn () => static::carOptions())
                            ->in(fn () => array_keys(static::carOptions())),

                        Toggle::make('active')
                            ->label('Đang bật')
                            ->default(true)
                            ->inline(false),
                    ]),
            ])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Lưu ưu đãi')
                            ->submit('form'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $rows = array_values($this->form->getState()['offers'] ?? []);

        Setting::put(MonthlyOffer::SETTING, array_map(fn (array $row) => [
            'text' => trim((string) $row['text']),
            'starts_on' => Carbon::parse($row['starts_on'])->toDateString(),
            'ends_on' => Carbon::parse($row['ends_on'])->toDateString(),
            'product_ids' => array_values(array_map('intval', (array) ($row['product_ids'] ?? []))),
            'active' => (bool) ($row['active'] ?? true),
        ], $rows), 'offers');

        Notification::make()->title('Đã lưu ưu đãi')->success()->send();
    }

    /** Xe đã xuất bản, bỏ phụ kiện — phụ kiện không có trang đích quảng cáo. */
    protected static function carOptions(): array
    {
        return Catalog::query('product')
            ->published()
            ->notInCategory(config('catalog.frontend.accessory_category'))
            ->orderBy('sort')
            ->pluck('name', 'id')
            ->all();
    }

    /** "Đang chạy · đến 31/12" / "Chờ · từ 05/12" / "Hết hạn" kèm nội dung. */
    protected static function itemLabel(array $state): string
    {
        $text = trim((string) ($state['text'] ?? '')) ?: 'Ưu đãi mới';

        try {
            $today = Carbon::now()->setTimezone(config('app.timezone'))->startOfDay();
            $starts = Carbon::parse($state['starts_on'] ?? null, config('app.timezone'))->startOfDay();
            $ends = Carbon::parse($state['ends_on'] ?? null, config('app.timezone'))->startOfDay();
        } catch (\Throwable) {
            return $text;
        }

        $status = match (true) {
            ! ($state['active'] ?? true) => 'Đang tắt',
            $today->lt($starts) => 'Chờ · từ '.MonthlyOffer::until($starts),
            $today->gt($ends) => 'Hết hạn',
            default => 'Đang chạy · đến '.MonthlyOffer::until($ends),
        };

        return $status.' — '.$text;
    }
}
