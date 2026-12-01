<?php

namespace App\Policies;

use App\Models\AdditionalFee;
use App\Models\OutletSetting;
use App\Models\Promo;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class MasterLaundryPolicy extends OwnerOnlyPolicy
{
    /**
     * @return array{0:string,1:string} [izin lihat, izin kelola] per model.
     */
    private function keys(Model $model): array
    {
        return match ($model::class) {
            Service::class => ['services.view', 'services.manage'],
            AdditionalFee::class => ['fees.view', 'fees.manage'],
            Promo::class => ['promos.view', 'promos.manage'],
            OutletSetting::class => ['outlet.view', 'outlet.manage'],
            default => ['services.view', 'services.manage'],
        };
    }

    public function viewAny(User $user): bool
    {
        return $user->hasStaffPermission('services.view')
            || $user->hasStaffPermission('fees.view')
            || $user->hasStaffPermission('promos.view')
            || $user->hasStaffPermission('outlet.view');
    }

    public function view(User $user, Model $model): bool
    {
        return $user->hasStaffPermission($this->keys($model)[0]);
    }

    public function create(User $user): bool
    {
        return $user->hasStaffPermission('services.manage')
            || $user->hasStaffPermission('fees.manage')
            || $user->hasStaffPermission('promos.manage')
            || $user->hasStaffPermission('outlet.manage');
    }

    public function update(User $user, Model $model): bool
    {
        return $user->hasStaffPermission($this->keys($model)[1]);
    }

    public function restore(User $user, Model $model): bool
    {
        return $user->hasStaffPermission($this->keys($model)[1]);
    }
}
