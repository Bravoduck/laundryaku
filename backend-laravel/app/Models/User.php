<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Support\StaffPermissions;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    public const ROLE_OWNER = 'owner';

    public const ROLE_STAFF = 'staff';

    protected $fillable = [
        'name',
        'email',
        'role',
        'password',
        'phone', 'position', 'address', 'staff_notes', 'joined_at', 'is_active', 'staff_permissions', 'can_record_payments',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'can_record_payments' => 'boolean',
            'is_active' => 'boolean', 'staff_permissions' => 'array', 'joined_at' => 'date',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin'
            && in_array($this->role, [self::ROLE_OWNER, self::ROLE_STAFF], true)
            && ($this->exists ? static::query()->whereKey($this->id)->where('is_active', true)->exists() : ($this->is_active ?? true));
    }

    public function isOwner(): bool
    {
        return $this->role === self::ROLE_OWNER;
    }

    public function isStaff(): bool
    {
        return $this->role === self::ROLE_STAFF;
    }

    public function hasCashierAccess(): bool
    {
        return $this->hasStaffPermission('orders.payments');
    }

    public function hasStaffPermission(string $permission): bool
    {
        if ($this->isOwner()) {
            return true;
        }
        if (! $this->isStaff() || ! $this->exists || ! array_key_exists($permission, StaffPermissions::defaults())) {
            return false;
        }
        // Read the current grant on every authorization, including already open sessions.
        $current = static::query()->whereKey($this->id)->where('role', self::ROLE_STAFF)->where('is_active', true)->first();
        if (! $current) {
            return false;
        }
        $permissions = $current->staff_permissions ?? [];
        $enabled = static fn (string $key): bool => (bool) ($permissions[$key] ?? ($key === 'orders.payments' ? $current->can_record_payments : StaffPermissions::defaults()[$key]));
        $parent = match (explode('.', $permission)[0]) {
            'whatsapp' => 'whatsapp.view', 'orders' => 'orders.view', 'machines' => 'machines.view',
            'knowledge' => 'knowledge.view', 'services' => 'services.view', 'fees' => 'fees.view',
            'promos' => 'promos.view', 'outlet' => 'outlet.view', default => $permission,
        };

        return $enabled($parent) && $enabled($permission)
            && (! in_array($permission, ['whatsapp.media', 'whatsapp.forward'], true) || $enabled('whatsapp.reply'));
    }
}
