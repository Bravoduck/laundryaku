<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getTitle(): string
    {
        return 'Data Order Laundry';
    }

    public function getBreadcrumb(): string
    {
        return 'Daftar';
    }

    public function getSubheading(): ?string
    {
        return auth()->user()?->isStaff()
            ? 'Kelola penerimaan dan proses cucian. Koreksi data tersedia sebelum diproses dan dibayar.'
            : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Tambah Order Laundry'),
        ];
    }
}
