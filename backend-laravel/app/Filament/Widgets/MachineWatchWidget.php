<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\MachineResource;
use App\Models\Machine;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class MachineWatchWidget extends BaseWidget
{
    // Eager loading avoids stale intersection callbacks after SPA history navigation on mobile.
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = [
        'default' => 'full',
        'lg' => 8,
    ];

    public function table(Table $table): Table
    {
        abort_unless(static::canView(), 403);
        return $table
            ->query(
                Machine::query()
                    ->active()
                    ->with(['currentOrder', 'activeAssignment.order'])
                    ->structureOrder()
            )
            ->heading('Pantauan Mesin')
            ->poll('30s.visible')
            ->description('Status mesin, estimasi selesai, dan pesanan yang sedang diproses.')
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->recordUrl(fn (Machine $record): string => MachineResource::getUrl('edit', ['record' => $record], panel: 'admin'))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Mesin')
                    ->weight('600')
                    ->searchable(),
                Tables\Columns\TextColumn::make('type')
                    ->label('Tipe')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'pengering' ? 'Pengering' : 'Mesin Cuci'),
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
                Tables\Columns\TextColumn::make('estimated_status')
                    ->label('Estimasi')
                    ->state(fn (Machine $record): string => $record->estimated_status_label)
                    ->badge()
                    ->color(fn (Machine $record): string => $record->isEstimateOverdue() ? 'danger' : (($record->effective_estimated_finish_time === null && $record->isProcessing()) ? 'warning' : 'gray')),
                Tables\Columns\TextColumn::make('active_order_queue')
                    ->label('Antrean')
                    ->state(fn (Machine $record): string => $record->currentOrder?->queue_label ?? $record->activeAssignment?->order?->queue_label ?? '-')
                    ->badge()
                    ->color(fn (string $state): string => $state === '-' ? 'gray' : 'warning')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('current_order')
                    ->label('Order ID')
                    ->state(fn (Machine $record): string => $record->currentOrder?->order_number ?? $record->activeAssignment?->order?->order_number ?? '-')
                    ->toggleable(),
            ])
            ->emptyStateHeading('Belum ada mesin yang perlu dipantau')
            ->emptyStateDescription('Saat data mesin sudah masuk, pantauan operasional akan tampil di sini.');
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasStaffPermission('machines.view') ?? false;
    }
}
