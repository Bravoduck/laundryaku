<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AdditionalFeeResource\Pages;
use App\Models\AdditionalFee;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class AdditionalFeeResource extends Resource
{
    protected static ?string $model = AdditionalFee::class;

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasStaffPermission('fees.view') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->hasStaffPermission('fees.manage') ?? false;
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return auth()->user()?->hasStaffPermission('fees.manage') ?? false;
    }


    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $modelLabel = 'biaya tambahan';

    protected static ?string $pluralModelLabel = 'biaya tambahan';

    protected static ?string $navigationLabel = 'Biaya Tambahan';

    protected static ?string $pluralLabel = 'Biaya Tambahan';

    protected static ?string $navigationGroup = 'Master Laundry';

    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->label('Nama Biaya')
                    ->required()
                    ->maxLength(255),

                Forms\Components\Select::make('fee_type')
                    ->label('Jenis Biaya')
                    ->options(AdditionalFee::getFeeTypeOptions())
                    ->default('fixed')
                    ->live()
                    ->afterStateUpdated(function (Set $set, ?string $state): void {
                        if (AdditionalFee::usesCombinedAmounts($state)) {
                            $set('amount', 0);

                            return;
                        }

                        $set('amount_per_kg', 0);
                        $set('amount_per_item', 0);
                    })
                    ->required(),

                Forms\Components\TextInput::make('amount')
                    ->label('Nominal')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(99999999)
                    ->step(1)
                    ->prefix('Rp')
                    ->default(0)
                    ->formatStateUsing(fn (mixed $state): string => static::formatNumericInput($state))
                    ->required(fn (Get $get): bool => ! AdditionalFee::usesCombinedAmounts($get('fee_type')))
                    ->visible(fn (Get $get): bool => ! AdditionalFee::usesCombinedAmounts($get('fee_type')))
                    ->helperText('Pakai ini untuk biaya tetap, per kg, atau per item.'),

                Forms\Components\TextInput::make('amount_per_kg')
                    ->label('Nominal per Kg')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(99999999)
                    ->step(1)
                    ->prefix('Rp')
                    ->default(0)
                    ->formatStateUsing(fn (mixed $state): string => static::formatNumericInput($state))
                    ->required(fn (Get $get): bool => AdditionalFee::usesCombinedAmounts($get('fee_type')))
                    ->visible(fn (Get $get): bool => AdditionalFee::usesCombinedAmounts($get('fee_type')))
                    ->helperText('Dipakai saat order punya berat cucian.'),

                Forms\Components\TextInput::make('amount_per_item')
                    ->label('Nominal per Item')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(99999999)
                    ->step(1)
                    ->prefix('Rp')
                    ->default(0)
                    ->formatStateUsing(fn (mixed $state): string => static::formatNumericInput($state))
                    ->required(fn (Get $get): bool => AdditionalFee::usesCombinedAmounts($get('fee_type')))
                    ->visible(fn (Get $get): bool => AdditionalFee::usesCombinedAmounts($get('fee_type')))
                    ->helperText('Dipakai saat order punya jumlah item.'),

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
            ->description(fn (): ?string => auth()->user()?->isStaff() ? 'Akses hanya baca. Klik baris untuk melihat detail biaya tambahan.' : null)
            ->recordUrl(fn (AdditionalFee $record): string => static::getUrl(static::canEdit($record) ? 'edit' : 'view', ['record' => $record]))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Biaya')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('fee_type')
                    ->label('Jenis')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => AdditionalFee::getFeeTypeLabel($state)),
                Tables\Columns\TextColumn::make('nominal_summary')
                    ->label('Nominal')
                    ->state(fn (AdditionalFee $record): string => AdditionalFee::formatAmountSummary(
                        $record->fee_type,
                        $record->amount,
                        $record->amount_per_kg,
                        $record->amount_per_item,
                    ))
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        return $query->orderByRaw(
                            "case when fee_type = ? then amount_per_kg + amount_per_item else amount end {$direction}",
                            [AdditionalFee::TYPE_PER_KG_AND_ITEM],
                        );
                    }),
                auth()->user()?->isOwner()
                    ? Tables\Columns\ToggleColumn::make('is_active')
                        ->label('Aktif')
                        ->disabled(fn (AdditionalFee $record): bool => ! static::canEdit($record))
                        ->beforeStateUpdated(fn (AdditionalFee $record) => Gate::authorize('update', $record))
                    : Tables\Columns\IconColumn::make('is_active')
                        ->label('Aktif')
                        ->boolean()
                        ->falseColor('gray')
                        ->tooltip(fn (AdditionalFee $record): string => $record->is_active ? 'Aktif' : 'Tidak aktif'),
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
            'index' => Pages\ListAdditionalFees::route('/'),
            'create' => Pages\CreateAdditionalFee::route('/create'),
            'view' => Pages\ViewAdditionalFee::route('/{record}'),
            'edit' => Pages\EditAdditionalFee::route('/{record}/edit'),
        ];
    }

    protected static function formatNumericInput(mixed $value): string
    {
        return (string) (int) round((float) ($value ?? 0));
    }
}
