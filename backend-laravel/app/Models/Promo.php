<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Promo extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'code',
        'discount_percent',
        'min_order_weight',
        'min_order_items',
        'start_date',
        'end_date',
        'is_active',
    ];

    protected $casts = [
        'discount_percent' => 'integer',
        'min_order_weight' => 'decimal:2',
        'min_order_items' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'is_active' => 'boolean',
    ];

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeCurrent(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query
            ->active()
            ->where(function (Builder $builder) use ($today) {
                $builder
                    ->whereNull('start_date')
                    ->orWhereDate('start_date', '<=', $today);
            })
            ->where(function (Builder $builder) use ($today) {
                $builder
                    ->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $today);
            });
    }

    public function isCurrent(?CarbonInterface $at = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $date = ($at ?? now())->toDateString();

        if (($this->start_date !== null) && $this->start_date->toDateString() > $date) {
            return false;
        }

        if (($this->end_date !== null) && $this->end_date->toDateString() < $date) {
            return false;
        }

        return true;
    }

    public function meetsMinimumWeight(float|int|string $weightKg): bool
    {
        $requiredWeight = max((float) ($this->min_order_weight ?? 0), 0);

        return max((float) $weightKg, 0) >= $requiredWeight;
    }

    public function meetsMinimumItems(int|string $itemQuantity): bool
    {
        $requiredItems = max((int) ($this->min_order_items ?? 0), 0);

        return max((int) $itemQuantity, 0) >= $requiredItems;
    }

    public function isEligibleForOrder(
        float|int|string $weightKg,
        int|string $itemQuantity = 0,
        ?CarbonInterface $at = null,
    ): bool {
        return $this->isCurrent($at)
            && $this->meetsMinimumWeight($weightKg)
            && $this->meetsMinimumItems($itemQuantity);
    }

    public function getRequirementSummary(): string
    {
        $requiredWeight = max((float) ($this->min_order_weight ?? 0), 0);
        $requiredItems = max((int) ($this->min_order_items ?? 0), 0);
        $parts = [];

        if ($requiredWeight > 0) {
            $parts[] = $this->formatWeight($requiredWeight).' kg';
        }

        if ($requiredItems > 0) {
            $parts[] = $this->formatItemCount($requiredItems).' item';
        }

        if ($parts === []) {
            return 'tanpa minimal order';
        }

        return 'min. '.implode(' dan ', $parts);
    }

    protected function formatWeight(float $weight): string
    {
        $weight = round($weight, 2);

        if (fmod($weight, 1.0) === 0.0) {
            return number_format($weight, 0, ',', '.');
        }

        return number_format($weight, 2, ',', '.');
    }

    protected function formatItemCount(int $items): string
    {
        return number_format(max($items, 0), 0, ',', '.');
    }
}
