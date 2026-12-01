<?php

namespace App\Policies;

use App\Models\Machine;
use App\Models\User;

class MachinePolicy
{
    public function before(User $user): ?bool
    {
        return $user->isOwner() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasStaffPermission('machines.view');
    }

    public function view(User $user, Machine $machine): bool
    {
        return $user->hasStaffPermission('machines.view');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Machine $machine): bool
    {
        return $user->hasStaffPermission('machines.manage');
    }

    public function delete(User $user, Machine $machine): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Machine $machine): bool
    {
        return false;
    }

    public function forceDelete(User $user, Machine $machine): bool
    {
        return false;
    }
}
