<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderDeletionService;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function getTitle(): string
    {
        return 'Detail Order Laundry';
    }

    public function getBreadcrumb(): string
    {
        return 'Detail';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make()->label('Ubah'),
            Actions\ActionGroup::make(OrderResource::getOrderActions(Actions\Action::class))
                ->label('Kelola Order')->icon('heroicon-o-adjustments-horizontal')->button(),
            Actions\DeleteAction::make()
                ->label('Hapus')
                ->modalHeading('Hapus order laundry?')
                ->modalDescription(fn (Order $record): string => OrderResource::getDeleteDescription($record))
                ->modalSubmitActionLabel('Hapus order')
                ->modalCancelActionLabel('Batal')
                ->successNotificationTitle('Order berhasil dihapus')
                ->using(fn (Order $record): bool => app(OrderDeletionService::class)->delete($record, auth()->user()))
                ->successRedirectUrl(OrderResource::getUrl('index')),
            Actions\Action::make('back')->label('Kembali ke daftar')->color('gray')
                ->url(OrderResource::getUrl('index')),
        ];
    }

    public function getSubheading(): ?string
    {
        if (! auth()->user()?->isStaff()) {
            return null;
        }

        return $this->getRecord()->canCorrectIntake()
            ? 'Data penerimaan dapat dikoreksi sebelum cucian diproses dan dibayar.'
            : 'Data penerimaan terkunci. Hubungi owner jika rincian transaksi perlu dikoreksi.';
    }
}
