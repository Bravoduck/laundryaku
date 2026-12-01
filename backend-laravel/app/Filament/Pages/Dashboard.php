<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\BusinessSnapshotWidget;
use App\Filament\Widgets\MachineWatchWidget;
use App\Filament\Widgets\QueueOverviewWidget;
use App\Filament\Widgets\QuickActionsWidget;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Dasbor';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasStaffPermission('dashboard.view') ?? false;
    }

    public function getColumns(): int|string|array
    {
        return [
            'default' => 1,
            'lg' => 12,
        ];
    }

    public function getWidgets(): array
    {
        return [
            BusinessSnapshotWidget::class,
            QueueOverviewWidget::class,
            MachineWatchWidget::class,
            QuickActionsWidget::class,
        ];
    }
}
