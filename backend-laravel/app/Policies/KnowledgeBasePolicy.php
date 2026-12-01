<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class KnowledgeBasePolicy extends OwnerOnlyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasStaffPermission('knowledge.view');
    }

    public function view(User $user, Model $model): bool
    {
        return $user->hasStaffPermission('knowledge.view');
    }

    public function create(User $user): bool
    {
        return $user->hasStaffPermission('knowledge.manage');
    }

    public function update(User $user, Model $model): bool
    {
        return $user->hasStaffPermission('knowledge.manage');
    }

    public function restore(User $user, Model $model): bool
    {
        return $user->hasStaffPermission('knowledge.manage');
    }
}
