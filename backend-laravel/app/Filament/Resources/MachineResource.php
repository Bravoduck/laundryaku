<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MachineResource\Pages;
use App\Models\Machine;
use App\Services\LaundryMachineWorkflowService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class MachineResource extends Resource
{
    protected static ?string $model = Machine::class;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Mesin Laundry';

    protected static ?string $pluralLabel = 'Mesin Laundry';

    protected static ?string $navigationGroup = 'Operasional Laundry';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Placeholder::make('usage_notice')
                    ->label('Mesin sedang digunakan')
                    ->content('Data mesin tidak dapat diubah atau dihapus selama digunakan. Selesaikan proses mesin, lalu muat ulang halaman untuk mengubah data.')
                    ->visible(fn (?Machine $record): bool => $record?->isInUse() ?? false)
                    ->columnSpanFull(),

                Forms\Components\TextInput::make('name')
                    ->label('Nama Mesin')
                    ->maxLength(255)
                    ->required(),

                Forms\Components\Select::make('type')
                    ->label('Tipe')
                    ->options([
                        'cuci' => 'Mesin Cuci',
                        'pengering' => 'Mesin Pengering',
                    ])
                    ->required()
                    ->disabled(fn (?Machine $record): bool => $record?->isInUse() ?? false),

                Forms\Components\TextInput::make('capacity_kg')
                    ->label('Kapasitas (Kg)')
                    ->numeric()
                    ->integer()
                    ->required()
                    ->minValue(0)
                    ->maxValue(999999)
                    ->default(0),

                Forms\Components\Select::make('status')
                    ->label('Status')
                    ->live()
                    ->options(fn (?Machine $record): array => static::getMachineStatusFormOptions($record))
                    ->default('available')
                    ->required()
                    ->disabled(fn (?Machine $record): bool => $record?->isInUse() ?? false)
                    ->dehydrated()
                    ->helperText('Status mencuci/mengering diatur otomatis dari aksi order atau aksi selesai proses mesin.'),

                Forms\Components\TextInput::make('estimated_finish_minutes')
                    ->label('Estimasi Selesai (Menit)')
                    ->numeric()
                    ->minValue(0)
                    ->required(fn (Forms\Get $get): bool => in_array($get('status'), ['washing', 'drying'], true))
                    ->placeholder('Contoh: 45')
                    ->helperText('Isi sisa waktu proses dalam menit. Kosongkan jika mesin tidak sedang dipakai.')
                    ->afterStateHydrated(function (Forms\Components\TextInput $component, ?Machine $record): void {
                        $component->state($record?->estimated_finish_minutes);
                    })
                    ->disabled(fn (?Machine $record): bool => $record?->isInUse() ?? false)
                    ->dehydrated(fn (Forms\Get $get, ?Machine $record): bool => in_array($get('status'), ['washing', 'drying'], true) && ! ($record?->isInUse() ?? false))
                    ->visible(fn (Forms\Get $get): bool => in_array($get('status'), ['washing', 'drying'], true)),

                Forms\Components\Toggle::make('is_active')
                    ->label('Aktif')
                    ->disabled(fn (?Machine $record): bool => $record?->isInUse() ?? false)
                    ->default(true),
            ])
            ->columns(2)
            ->disabled(fn (?Machine $record): bool => $record?->isInUse() ?? false);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll(fn (Tables\Contracts\HasTable $livewire): ?string => ($livewire->getMountedTableAction() || $livewire->getMountedTableBulkAction()) ? null : '30s.visible')
            ->defaultSort(fn (Builder $query): Builder => $query->structureOrder())
            ->recordUrl(fn (Machine $record): string => static::getUrl('edit', ['record' => $record]))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Nama Mesin')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('type')
                    ->label('Tipe')
                    ->formatStateUsing(fn (string $state): string => $state === 'pengering' ? 'Mesin Pengering' : 'Mesin Cuci')
                    ->badge(),
                Tables\Columns\TextColumn::make('capacity_kg')
                    ->label('Kapasitas')
                    ->suffix(' kg')
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'available' => 'Tersedia',
                        'washing' => 'Sedang Mencuci',
                        'drying' => 'Sedang Mengering',
                        'maintenance' => 'Maintenance',
                        default => 'Offline',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'available' => 'success',
                        'washing', 'drying' => 'warning',
                        default => 'danger',
                    }),
                Tables\Columns\TextColumn::make('current_order_queue')
                    ->label('Antrean')
                    ->state(fn (Machine $record): string => $record->currentOrder?->queue_label ?? '-')
                    ->badge()
                    ->color(fn (string $state): string => $state === '-' ? 'gray' : 'warning')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('current_order')
                    ->label('Order ID')
                    ->state(fn (Machine $record): string => $record->currentOrder?->order_number ?? '-')
                    ->copyable(fn (Machine $record): bool => $record->currentOrder !== null)
                    ->toggleable(),
                Tables\Columns\TextColumn::make('current_order_customer')
                    ->label('Pelanggan')
                    ->state(fn (Machine $record): string => $record->currentOrder?->customer_name ?? '-')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('estimated_finish_time')
                    ->label('Estimasi')
                    ->state(fn (Machine $record): string => $record->estimated_status_label)
                    ->badge()
                    ->color(function (Machine $record): string {
                        if ($record->isEstimateOverdue()) {
                            return 'danger';
                        }

                        if ($record->effective_estimated_finish_time === null) {
                            return $record->isProcessing() ? 'warning' : 'gray';
                        }

                        return 'gray';
                    }),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'available' => 'Tersedia',
                        'washing' => 'Sedang Mencuci',
                        'drying' => 'Sedang Mengering',
                        'maintenance' => 'Maintenance',
                        'offline' => 'Offline',
                    ]),
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Status aktif'),
            ])
            ->actions([
                Tables\Actions\Action::make('finish_process')
                    ->authorize(fn (Machine $record): bool => static::canFinishProcess($record))
                    ->label(fn (Machine $record): string => match ($record->activeAssignment?->process_type) {
                        'washing' => 'Selesaikan Cuci',
                        'drying' => 'Selesaikan Pengering',
                        default => 'Selesaikan Proses',
                    })
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('Pastikan proses fisik mesin sudah selesai. Proses tanpa order hanya mengembalikan mesin menjadi tersedia; status order yang terkait mengikuti alur operasional.')
                    ->visible(fn (Machine $record): bool => app(LaundryMachineWorkflowService::class)->canFinishMachineProcess($record))
                    ->action(function (Machine $record): void {
                        $record->load(['currentOrder', 'activeAssignment.order']);
                        abort_unless(static::canFinishProcess($record), 403);

                        try {
                            $workflow = app(LaundryMachineWorkflowService::class);
                            if ($record->activeAssignment !== null) {
                                $workflow->finishActiveProcessForMachine($record);
                            } else {
                                $workflow->finishUnassignedProcess($record);
                            }

                            Notification::make()
                                ->title('Proses mesin selesai. Mesin kembali tersedia.')
                                ->success()
                                ->send();
                        } catch (\Throwable $exception) {
                            Notification::make()
                                ->title('Gagal menyelesaikan proses mesin')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ]);
    }

    public static function canFinishProcess(Machine $record): bool
    {
        $user = auth()->user();

        return $user !== null && $user->can('update', $record)
            && ($record->currentOrder === null || $user->can('processOrder', $record->currentOrder))
            && ($record->activeAssignment?->order === null || $user->can('processOrder', $record->activeAssignment->order));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMachines::route('/'),
            'create' => Pages\CreateMachine::route('/create'),
            'edit' => Pages\EditMachine::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['currentOrder', 'activeAssignment.order']);
    }

    protected static function getMachineStatusFormOptions(?Machine $record = null): array
    {
        $options = [
            'available' => 'Tersedia',
            'maintenance' => 'Maintenance',
            'offline' => 'Offline',
        ];

        if ($record?->status === 'washing') {
            $options = ['washing' => 'Sedang Mencuci'] + $options;
        }

        if ($record?->status === 'drying') {
            $options = ['drying' => 'Sedang Mengering'] + $options;
        }

        return $options;
    }

    public static function normalizeFormData(array $data, ?Machine $record = null): array
    {
        if ($record?->exists && $record->isInUse()) {
            throw ValidationException::withMessages([
                'data.name' => 'Mesin sedang digunakan. Selesaikan proses mesin sebelum mengubah datanya.',
            ]);
        }
        $status = $data['status'] ?? $record?->status ?? 'available';

        if (($record?->isProcessing() ?? false) && $record->status === $status && ! array_key_exists('estimated_finish_minutes', $data)) {
            unset($data['estimated_finish_minutes']);

            return $data;
        }

        $minutes = (int) ($data['estimated_finish_minutes'] ?? 0);

        if (in_array($status, ['washing', 'drying'], true) && $minutes > 0) {
            $data['estimated_finish_time'] = now()->addMinutes($minutes);
        } else {
            $data['estimated_finish_time'] = null;
        }

        unset($data['estimated_finish_minutes']);

        return $data;
    }
}
