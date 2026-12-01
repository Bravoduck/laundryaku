<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\MachineResource;
use App\Filament\Resources\OrderResource;
use App\Services\DashboardInsightService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class BusinessSnapshotWidget extends BaseWidget
{
    protected static bool $isLazy = false;

    protected static ?string $pollingInterval = '30s.visible';

    protected ?string $heading = 'Ringkasan Hari Ini';

    protected ?string $description = 'Gambaran cepat order, nilai transaksi, dan kondisi mesin yang paling penting untuk dicek.';

    public static function canView(): bool
    {
        return auth()->user()?->hasStaffPermission('orders.view') ?? false;
    }

    protected function getStats(): array
    {
        abort_unless(static::canView(), 403);
        $snapshot = app(DashboardInsightService::class)->getBusinessSnapshot();

        return [
            Stat::make('Order Aktif', (string) $snapshot['active_orders'])
                ->description($snapshot['orders_today'].' order baru masuk hari ini')
                ->descriptionIcon('heroicon-m-clipboard-document-list')
                ->color('primary')
                ->url(OrderResource::getUrl(panel: 'admin')),
            Stat::make('Selesai Hari Ini', (string) $snapshot['completed_today'])
                ->description('Order yang benar-benar tuntas di hari ini')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success')
                ->url(OrderResource::getUrl(panel: 'admin')),
            Stat::make('Nilai Order Hari Ini', $this->formatCurrency($snapshot['orders_today_value']))
                ->description('Akumulasi total order yang dibuat hari ini')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('info')
                ->url(OrderResource::getUrl(panel: 'admin')),
            Stat::make('Mesin Perlu Dicek', (string) $snapshot['overdue_machines'])
                ->description($snapshot['available_machines'].' mesin masih tersedia untuk order berikutnya')
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color($snapshot['overdue_machines'] > 0 ? 'danger' : 'gray')
                ->url(MachineResource::getUrl(panel: 'admin')),
        ];
    }

    protected function formatCurrency(float|int|string $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }
}
