<?php

namespace App\Filament\Resources\Leads;

use App\Filament\Concerns\HasCatalogNavigation;
use App\Filament\Resources\Leads\Pages\ManageLeads;
use App\Support\Catalog;
use App\Support\VisitSource;
use BackedEnum;
use Filament\Forms\Components\Placeholder;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class LeadResource extends Resource
{
    use HasCatalogNavigation;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static ?int $navigationSort = 10;

    public static function getModel(): string
    {
        return Catalog::model('lead');
    }

    public static function getModelLabel(): string
    {
        return 'Liên hệ';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Liên hệ';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Khách hàng';
    }

    public static function getNavigationBadge(): ?string
    {
        $new = static::getModel()::where('status', 'new')->count();

        return $new ?: null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Họ tên'),
            TextInput::make('phone')->label('Điện thoại')->tel(),
            TextInput::make('email')->label('Email')->email(),

            Select::make('status')
                ->label('Trạng thái')
                ->options([
                    'new' => 'Mới',
                    'contacted' => 'Đã liên hệ',
                    'done' => 'Xong',
                    'spam' => 'Spam',
                ])
                ->default('new')
                ->selectablePlaceholder(false),

            KeyValue::make('data')
                ->label('Dữ liệu gửi lên')
                ->disabled()
                ->columnSpanFull(),

            // Không hiện cột location (tra từ IP): IP mạng di động VN ra cổng
            // Hà Nội/TP.HCM nên khu vực sai, nhân viên dễ loại nhầm khách thật.
            TextInput::make('ip')
                ->label('IP')
                ->disabled()
                ->dehydrated(false),

            // Khách đến từ đâu (RememberVisit) — chỉ đọc, để tư vấn viên biết
            // lead này có phải tiền quảng cáo mua về không.
            Placeholder::make('source')
                ->label('Nguồn')
                ->content(fn ($record) => $record
                    ? trim($record->sourceLabel().' · '.($record->sourceDetail() ?? ''), ' ·')
                    : '—'),

            Placeholder::make('trail')
                ->label('Các trang đã xem trước khi gửi')
                ->content(fn ($record) => $record?->trailText() ?: '—')
                ->columnSpanFull(),

            Textarea::make('note')->label('Ghi chú')->rows(3)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Lúc')->since()->sortable(),
                TextColumn::make('name')->label('Họ tên')->searchable(),
                TextColumn::make('phone')->label('Điện thoại')->searchable()->copyable(),
                TextColumn::make('form.name')->label('Form')->badge()->color('gray'),
                TextColumn::make('product.name')->label(Catalog::label('product.single'))->toggleable(),
                TextColumn::make('utm')
                    ->label('Nguồn')
                    ->state(fn ($record) => $record->sourceLabel())
                    ->description(fn ($record) => $record->sourceDetail())
                    ->badge()
                    ->color(fn (string $state) => $state === VisitSource::GOOGLE_ADS ? 'warning' : 'gray'),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'contacted' => 'Đã liên hệ',
                        'done' => 'Xong',
                        'spam' => 'Spam',
                        default => 'Mới',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'done' => 'success',
                        'spam' => 'danger',
                        'new' => 'warning',
                        default => 'gray',
                    }),
            ])
            // Sửa và xoá từng bản ghi. CỐ Ý không có xoá hàng loạt: đây là dữ
            // liệu khách hàng, một cú "chọn tất cả rồi xoá" là mất cả đường
            // ống bán hàng. Dọn spam thì xoá từng cái.
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options([
                        'new' => 'Mới',
                        'contacted' => 'Đã liên hệ',
                        'done' => 'Xong',
                        'spam' => 'Spam',
                    ]),
                Filter::make('ads')
                    ->label('Chỉ khách từ Google Ads')
                    ->query(fn (Builder $query) => $query->where(fn (Builder $q) => $q
                        ->whereNotNull('utm->gclid')
                        ->orWhereNotNull('utm->gad_campaignid'))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeads::route('/')];
    }
}
