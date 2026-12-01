<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\OrderResource;
use App\Services\DashboardInsightService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class QueueOverviewWidget extends BaseWidget
{
    protected static bool $isLazy = false;

    protected static ?string $pollingInterval = '30s.visible';

    protected ?string $heading = 'Fokus Operasional';

    protected ?string $description = 'Ringkas kondisi antrean, proses laundry, validasi, dan pembayaran yang masih perlu dipantau.';

    protected function getStats(): array
    {
        abort_unless(static::canView(), 403);
        $snapshot = app(DashboardInsightService::class)->getOperationsSnapshot();

        return [
            Stat::make('Menunggu Antrean', (string) $snapshot['waiting'])
                ->description($snapshot['priority_waiting'].' order prioritas masih menunggu')
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning')
                ->url(OrderResource::getUrl(panel: 'admin')),
            Stat::make('Sedang Diproses', (string) $snapshot['processing'])
                ->description('Tahap cuci, kering, atau setrika')
                ->descriptionIcon('heroicon-m-arrow-path')
                ->color('info')
                ->url(OrderResource::getUrl(panel: 'admin')),
            Stat::make('Siap Diambil', (string) $snapshot['ready'])
                ->description('Laundry selesai dan siap dikabari ke pelanggan')
                ->descriptionIcon('heroicon-m-check-badge')
                ->color('success')
                ->url(OrderResource::getUrl(panel: 'admin')),
            Stat::make('Pending Validasi', (string) $snapshot['pending_verification'])
                ->description('Masih perlu dicek admin sebelum masuk alur normal')
                ->descriptionIcon('heroicon-m-shield-exclamation')
                ->color($snapshot['pending_verification'] > 0 ? 'danger' : 'gray')
                ->url(OrderResource::getUrl(panel: 'admin')),
            Stat::make('Belum Lunas', (string) $snapshot['unpaid_active'])
                ->description('Order aktif dengan pembayaran belum lunas atau sebagian')
                ->descriptionIcon('heroicon-m-wallet')
                ->color($snapshot['unpaid_active'] > 0 ? 'warning' : 'gray')
                ->url(OrderResource::getUrl(panel: 'admin')),
        ];
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasStaffPermission('orders.view') ?? false;
    }
}
