<?php

namespace App\Services;

use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Support\StaffPermissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StaffManagementService
{
    public function save(User $owner, array $data, ?User $record = null): User
    {
        abort_unless($owner->isOwner(), 403);
        abort_if($record && ! $record->isStaff(), 403);
        $profile = validator($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($record?->id)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9\s().-]{8,30}$/'],
            'position' => ['nullable', 'string', 'max:100'], 'address' => ['nullable', 'string', 'max:2000'],
            'staff_notes' => ['nullable', 'string', 'max:2000'], 'joined_at' => ['nullable', 'date'],
            'is_active' => ['required', 'boolean'], 'password' => [$record ? 'nullable' : 'required', 'string', 'min:10', 'max:255'],
        ])->validate();
        if (empty($profile['password'])) {
            unset($profile['password']);
        }
        return DB::transaction(function () use ($owner, $record, $profile): User {
            $staff = $record ? User::query()->where('role', User::ROLE_STAFF)->lockForUpdate()->findOrFail($record->id) : new User;
            $before = $this->snapshot($staff);
            $staff->fill($profile);
            $staff->role = User::ROLE_STAFF;
            if (! $staff->exists) {
                $staff->staff_permissions = StaffPermissions::defaults();
                $staff->can_record_payments = false;
            }
            $staff->save();
            if (! $staff->is_active) {
                $this->releaseChats($staff, $owner);
            }
            $this->audit($staff, $owner, $before, $record ? 'profile_updated' : 'created', $record ? 'Profil staff diperbarui' : 'Staff baru ditambahkan');
            return $staff;
        }, 3);
    }

    public function permissions(User $owner, User $record, array $permissions, string $reason): void
    {
        abort_unless($owner->isOwner() && $record->isStaff(), 403);
        validator(['reason' => trim($reason)], ['reason' => ['required', 'string', 'max:2000']])->validate();
        DB::transaction(function () use ($owner, $record, $permissions, $reason): void {
            $staff = User::query()->where('role', User::ROLE_STAFF)->lockForUpdate()->findOrFail($record->id);
            $before = $this->snapshot($staff);
            $permissions = StaffPermissions::normalize($permissions);
            $staff->forceFill(['staff_permissions' => $permissions, 'can_record_payments' => $permissions['orders.payments']])->save();
            if (! $permissions['whatsapp.reply']) {
                $this->releaseChats($staff, $owner);
            }
            $this->audit($staff, $owner, $before, 'permissions_updated', trim($reason));
        }, 3);
    }

    public function delete(User $owner, User $record, string $reason): void
    {
        abort_unless($owner->isOwner() && $record->isStaff(), 403);
        validator(['reason' => trim($reason)], ['reason' => ['required', 'string', 'max:2000']])->validate();
        DB::transaction(function () use ($owner, $record, $reason): void {
            $staff = User::query()->where('role', User::ROLE_STAFF)->lockForUpdate()->findOrFail($record->id);
            $before = $this->snapshot($staff);
            $staff->forceFill(['is_active' => false])->save();
            $this->releaseChats($staff, $owner);
            $this->audit($staff, $owner, $before, 'deleted', trim($reason));
            $staff->delete();
        }, 3);
    }

    private function releaseChats(User $staff, User $owner): void
    {
        foreach (WhatsAppConversation::query()->where('assigned_user_id', $staff->id)->get() as $conversation) {
            app(WhatsAppInboxService::class)->release($conversation, $owner);
        }
    }

    private function snapshot(User $staff): array
    {
        return $staff->only(['name', 'email', 'phone', 'position', 'address', 'staff_notes', 'joined_at', 'is_active', 'staff_permissions', 'can_record_payments']);
    }

    private function audit(User $staff, User $owner, array $before, string $action, string $reason): void
    {
        DB::table('staff_permission_audits')->insert([
            'user_id' => $staff->id, 'changed_by' => $owner->id, 'can_record_payments' => $staff->can_record_payments,
            'reason' => $reason, 'action' => $action, 'before_data' => json_encode($before),
            'after_data' => json_encode($this->snapshot($staff)), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
