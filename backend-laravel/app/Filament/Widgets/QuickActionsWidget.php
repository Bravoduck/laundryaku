<?php

namespace App\Filament\Widgets;

use App\Services\DashboardInsightService;
use Filament\Widgets\Widget;

class QuickActionsWidget extends Widget
{
    protected static string $view = 'filament.widgets.quick-actions-widget';

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = [
        'default' => 'full',
        'lg' => 4,
    ];

    protected function getViewData(): array
    {
        return [
            'actions' => app(DashboardInsightService::class)->getQuickActions(),
        ];
    }
}
