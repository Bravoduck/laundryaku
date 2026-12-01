<?php

namespace App\Filament\Resources\AdditionalFeeResource\Pages;

use App\Filament\Resources\AdditionalFeeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAdditionalFee extends CreateRecord
{
    protected static string $resource = AdditionalFeeResource::class;

    public function getTitle(): string
    {
        return 'Tambah biaya tambahan';
    }

    public function getBreadcrumb(): string
    {
        return 'Buat';
    }
}
