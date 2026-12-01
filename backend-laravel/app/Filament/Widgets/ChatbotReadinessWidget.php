<?php

namespace App\Filament\Widgets;

use App\Services\DashboardInsightService;
use Filament\Widgets\Widget;

class ChatbotReadinessWidget extends Widget
{
    protected static string $view = 'filament.widgets.chatbot-readiness-widget';

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->isOwner() ?? false;
    }

    protected function getViewData(): array
    {
        $readiness = app(DashboardInsightService::class)->getChatbotReadiness();
        $categoryLabels = [
            'harga' => 'Harga',
            'layanan' => 'Layanan',
            'promo' => 'Promo',
            'order' => 'Order',
            'status' => 'Status Laundry',
            'mesin' => 'Mesin & Operasional',
            'lokasi' => 'Lokasi & Jam Operasional',
            'pembayaran' => 'Pembayaran',
            'keluhan' => 'Keluhan',
            'perawatan' => 'Perawatan Khusus',
        ];

        return [
            'readiness' => $readiness,
            'missingCategoryLabels' => array_map(fn (string $category): string => $categoryLabels[$category], $readiness['missing_categories']),
        ];
    }
}
