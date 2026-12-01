<?php

namespace App\Filament\Resources\AdditionalFeeResource\Pages;

use App\Filament\Resources\AdditionalFeeResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListAdditionalFees extends ListRecords
{
    protected static string $resource = AdditionalFeeResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Buat biaya tambahan'),
        ];
    }
}
