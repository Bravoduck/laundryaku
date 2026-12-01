<?php

namespace App\Filament\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

abstract class ReadOnlyMasterRecord extends ViewRecord
{
    public function getBreadcrumb(): string
    {
        return 'Detail';
    }

    public function getSubheading(): string
    {
        $updatedAt = $this->getRecord()->updated_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i');

        return 'Akses hanya baca. Terakhir diubah: '.($updatedAt ?? 'Belum tersedia').'.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Kembali ke daftar')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(static::getResource()::getUrl('index')),
        ];
    }
}
