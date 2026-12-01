<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Machine extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const PROCESSING_STATUSES = ['washing', 'drying'];

    protected $fillable = [
        'name',
        'type',
        'capacity_kg',
        'status',
        'current_order_id',
        'estimated_finish_time',
        'is_active',
    ];

    protected $casts = [
        'estimated_finish_time' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function delete()
    {
        // Use the same row lock as starting a process, including for stale models.
        return $this->getConnection()->transaction(function () {
            if ($this->exists) {
                $machine = $this->newQuery()->lockForUpdate()->find($this->getKey());

                if ($machine === null) {
                    return false;
                }

                if ($machine->isInUse()) {
                    throw new \LogicException('Mesin sedang digunakan. Selesaikan proses mesin sebelum menghapusnya.');
                }
            }

            return parent::delete();
        });
    }

    public function currentOrder()
    {
        return $this->belongsTo(Order::class, 'current_order_id');
    }

    public function assignments()
    {
        return $this->hasMany(OrderMachineAssignment::class);
    }

    public function activeAssignment()
    {
        return $this->hasOne(OrderMachineAssignment::class)
            ->where('status', OrderMachineAssignment::STATUS_ACTIVE)
            ->latest('started_at')
            ->latest('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeStructureOrder(Builder $query): Builder
    {
        // One shared natural order, also correct for names ending in 2 and 10.
        // Sorting this small catalogue in PHP keeps MySQL and SQLite consistent.
        $ids = $this->newQuery()->get(['id', 'name', 'type'])
            ->sort(function (Machine $left, Machine $right): int {
                $type = ($left->type === 'cuci' ? 0 : 1) <=> ($right->type === 'cuci' ? 0 : 1);

                return $type ?: strnatcasecmp($left->name, $right->name) ?: ($left->id <=> $right->id);
            })->pluck('id')->all();

        if ($ids === []) {
            return $query->orderBy('id');
        }

        $cases = implode(' ', array_map(fn (int $position): string => 'WHEN ? THEN '.$position, array_keys($ids)));

        return $query->orderByRaw('CASE machines.id '.$cases.' ELSE '.count($ids).' END', $ids)->orderBy('machines.id');
    }

    public function getEstimatedFinishMinutesAttribute(): ?int
    {
        $finishTime = $this->effective_estimated_finish_time;

        if ($finishTime === null) {
            return null;
        }

        return max(now()->diffInMinutes($finishTime, false), 0);
    }

    public function isProcessing(): bool
    {
        return in_array($this->status, self::PROCESSING_STATUSES, true);
    }

    public function isInUse(): bool
    {
        return $this->isProcessing()
            || $this->current_order_id !== null
            || ($this->exists && ($this->relationLoaded('activeAssignment')
                ? $this->activeAssignment !== null
                : $this->activeAssignment()->exists()));
    }

    public function isEstimateOverdue(): bool
    {
        $finishTime = $this->effective_estimated_finish_time;

        return $this->isProcessing()
            && ($finishTime !== null)
            && $finishTime->isPast();
    }

    public function getEstimatedStatusLabelAttribute(): string
    {
        if ($this->effective_estimated_finish_time === null) {
            return $this->isProcessing() ? 'Belum diatur' : '-';
        }

        if ($this->isEstimateOverdue()) {
            return 'Perlu dicek';
        }

        return $this->estimated_finish_minutes.' menit';
    }

    public function getEffectiveEstimatedFinishTimeAttribute()
    {
        return $this->activeAssignment?->estimated_finish_at ?? $this->estimated_finish_time;
    }
}
