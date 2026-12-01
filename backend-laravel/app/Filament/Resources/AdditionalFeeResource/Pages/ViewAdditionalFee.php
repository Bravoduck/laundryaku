<?php

namespace App\Filament\Resources\AdditionalFeeResource\Pages;

use App\Filament\Pages\ReadOnlyMasterRecord;
use App\Filament\Resources\AdditionalFeeResource;

class ViewAdditionalFee extends ReadOnlyMasterRecord
{
    protected static string $resource = AdditionalFeeResource::class;

    public function getTitle(): string
    {
        return 'Detail Biaya Tambahan';
    }
}
