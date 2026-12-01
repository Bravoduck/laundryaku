<?php

namespace App\Filament\Resources\PromoResource\Pages;

use App\Filament\Pages\ReadOnlyMasterRecord;
use App\Filament\Resources\PromoResource;

class ViewPromo extends ReadOnlyMasterRecord
{
    protected static string $resource = PromoResource::class;

    public function getTitle(): string
    {
        return 'Detail Promo Laundry';
    }
}
