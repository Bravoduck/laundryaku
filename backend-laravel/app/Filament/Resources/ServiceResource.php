<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ServiceResource\Pages;
use App\Models\Service;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class ServiceResource extends Resource
{
    protected static ?string $model = Service::class;

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasStaffPermission('services.view') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->hasStaffPermission('services.manage') ?? false;
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return auth()->user()?->hasStaffPermission('services.manage') ?? false;
    }


    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationLabel = 'Layanan & Harga';

    protected static ?string $pluralLabel = 'Layanan Laundry';

    protected static ?string $navigationGroup = 'Master Laundry';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->label('Nama Layanan')
                    ->required()
                    ->maxLength(255),

                Forms\Components\Select::make('category')
                    ->options([
                        'Cuci Kering' => 'Cuci Kering',
                        'Reguler' => 'Reguler',
                        'Express' => 'Express',
                        'Satuan' => 'Satuan',
                        'Setrika' => 'Setrika',
                        'Paket Express' => 'Paket Express',
                        'Cuci Basah' => 'Cuci Basah',
                        'Lainnya' => 'Lainnya',
                    ])
                    ->required(),

                Forms\Components\Textarea::make('description')
                    ->label('Deskripsi')
                    ->rows(3)
                    ->columnSpanFull(),

                Forms\Components\TextInput::make('price_per_kg')
                    ->label('Harga per Kg')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->maxValue(99999999)
                    ->step(1)
                    ->prefix('Rp')
                    ->default(0)
                    ->formatStateUsing(fn (mixed $state): string => static::formatNumericInput($state)),

                Forms\Components\TextInput::make('price_per_item')
                    ->label('Harga per Item')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->maxValue(99999999)
                    ->step(1)
                    ->prefix('Rp')
                    ->default(0)
                    ->formatStateUsing(fn (mixed $state): string => static::formatNumericInput($state)),

                Forms\Components\Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description(fn (): ?string => auth()->user()?->isStaff() ? 'Akses hanya baca. Klik baris untuk melihat detail layanan dan harga.' : null)
            ->recordUrl(fn (Service $record): string => static::getUrl(static::canEdit($record) ? 'edit' : 'view', ['record' => $record]))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Layanan')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('category')
                    ->badge()
                    ->sortable(),
                Tables\Columns\TextColumn::make('price_per_kg')
                    ->label('Harga/Kg')
                    ->state(fn (Service $record): string => static::formatCurrency($record->price_per_kg))
                    ->sortable(),
                Tables\Columns\TextColumn::make('price_per_item')
                    ->label('Harga/Item')
                    ->state(fn (Service $record): string => static::formatCurrency($record->price_per_item))
                    ->sortable(),
                auth()->user()?->isOwner()
                    ? Tables\Columns\ToggleColumn::make('is_active')
                        ->label('Aktif')
                        ->disabled(fn (Service $record): bool => ! static::canEdit($record))
                        ->beforeStateUpdated(fn (Service $record) => Gate::authorize('update', $record))
                    : Tables\Columns\IconColumn::make('is_active')
                        ->label('Aktif')
                        ->boolean()
                        ->falseColor('gray')
                        ->tooltip(fn (Service $record): string => $record->is_active ? 'Aktif' : 'Tidak aktif'),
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
            'index' => Pages\ListServices::route('/'),
            'create' => Pages\CreateService::route('/create'),
            'view' => Pages\ViewService::route('/{record}'),
            'edit' => Pages\EditService::route('/{record}/edit'),
        ];
    }

    protected static function formatCurrency(float|int|string|null $amount): string
    {
        return 'Rp '.number_format((float) ($amount ?? 0), 0, ',', '.');
    }

    protected static function formatNumericInput(mixed $value): string
    {
        return (string) (int) round((float) ($value ?? 0));
    }
}
