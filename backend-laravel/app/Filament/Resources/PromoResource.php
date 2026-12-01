<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PromoResource\Pages;
use App\Models\Promo;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class PromoResource extends Resource
{
    protected static ?string $model = Promo::class;

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasStaffPermission('promos.view') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->hasStaffPermission('promos.manage') ?? false;
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return auth()->user()?->hasStaffPermission('promos.manage') ?? false;
    }


    protected static ?string $navigationIcon = 'heroicon-o-ticket';

    protected static ?string $navigationLabel = 'Promo';

    protected static ?string $pluralLabel = 'Promo Laundry';

    protected static ?string $navigationGroup = 'Master Laundry';

    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->label('Nama Promo')
                    ->required()
                    ->maxLength(255),

                Forms\Components\TextInput::make('discount_percent')
                    ->label('Diskon (%)')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(100)
                    ->default(0)
                    ->required(),

                Forms\Components\TextInput::make('min_order_weight')
                    ->label('Minimal Berat (Kg)')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->maxValue(999999)
                    ->default(0)
                    ->helperText('Isi 0 kalau promo ini tidak butuh syarat berat.'),

                Forms\Components\TextInput::make('min_order_items')
                    ->label('Minimal Item')
                    ->numeric()
                    ->required()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(1000000)
                    ->default(0)
                    ->helperText('Isi 0 kalau promo ini tidak butuh syarat item.'),

                Forms\Components\DatePicker::make('start_date')
                    ->label('Mulai Berlaku'),

                Forms\Components\DatePicker::make('end_date')
                    ->label('Berlaku Sampai')
                    ->afterOrEqual(fn (Forms\Get $get): ?string => $get('start_date')),

                Forms\Components\Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true),

                Forms\Components\Textarea::make('description')
                    ->label('Deskripsi')
                    ->rows(3)
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description(fn (): ?string => auth()->user()?->isStaff() ? 'Akses hanya baca. Klik baris untuk melihat detail promo.' : null)
            ->recordUrl(fn (Promo $record): string => static::getUrl(static::canEdit($record) ? 'edit' : 'view', ['record' => $record]))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Promo')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('discount_percent')
                    ->label('Diskon')
                    ->suffix('%')
                    ->sortable(),
                Tables\Columns\TextColumn::make('promo_requirement')
                    ->label('Syarat')
                    ->state(fn (Promo $record): string => $record->getRequirementSummary())
                    ->wrap(),
                Tables\Columns\TextColumn::make('start_date')
                    ->label('Mulai')
                    ->date('d M Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('end_date')
                    ->label('Selesai')
                    ->date('d M Y')
                    ->sortable(),
                auth()->user()?->isOwner()
                    ? Tables\Columns\ToggleColumn::make('is_active')
                        ->label('Aktif')
                        ->disabled(fn (Promo $record): bool => ! static::canEdit($record))
                        ->beforeStateUpdated(fn (Promo $record) => Gate::authorize('update', $record))
                    : Tables\Columns\IconColumn::make('is_active')
                        ->label('Aktif')
                        ->boolean()
                        ->falseColor('gray')
                        ->tooltip(fn (Promo $record): string => $record->is_active ? 'Aktif' : 'Tidak aktif'),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Diubah')
                    ->dateTime('d/m/Y H:i', 'Asia/Jakarta')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Status aktif'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPromos::route('/'),
            'create' => Pages\CreatePromo::route('/create'),
            'view' => Pages\ViewPromo::route('/{record}'),
            'edit' => Pages\EditPromo::route('/{record}/edit'),
        ];
    }
}
