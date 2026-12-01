<?php

namespace App\Filament\Resources\AdditionalFeeResource\Pages;

use App\Filament\Resources\AdditionalFeeResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditAdditionalFee extends EditRecord
{
    protected static string $resource = AdditionalFeeResource::class;

    public function getTitle(): string
    {
        return 'Ubah biaya tambahan';
    }

    public function getBreadcrumb(): string
    {
        return 'Ubah';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
