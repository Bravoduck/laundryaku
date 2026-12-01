<?php

namespace App\Filament\Resources\ServiceResource\Pages;

use App\Filament\Pages\ReadOnlyMasterRecord;
use App\Filament\Resources\ServiceResource;

class ViewService extends ReadOnlyMasterRecord
{
    protected static string $resource = ServiceResource::class;

    public function getTitle(): string
    {
        return 'Detail Layanan Laundry';
    }
}
