<?php

namespace App\Filament\Resources\OutletSettingResource\Pages;

use App\Filament\Resources\OutletSettingResource;
use App\Models\OutletSetting;

class ListOutletSettings extends EditOutletSetting
{
    protected static string $resource = OutletSettingResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function mount(int|string|null $record = null): void
    {
        abort_unless(OutletSettingResource::canViewAny(), 403);

        $outlet = OutletSetting::query()->first();

        if (! $outlet && OutletSettingResource::canCreate()) {
            $outlet = OutletSetting::current();
        }

        abort_unless($outlet, 404, 'Pengaturan outlet belum tersedia. Hubungi pemilik laundry.');

        parent::mount($outlet->getKey());
    }

    protected function authorizeAccess(): void
    {
        abort_unless(OutletSettingResource::canView($this->getRecord()), 403);
    }
}
