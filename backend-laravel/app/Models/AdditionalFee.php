<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AdditionalFee extends Model
{
    use HasFactory;

    public const TYPE_FIXED = 'fixed';

    public const TYPE_PER_KG = 'per_kg';

    public const TYPE_PER_ITEM = 'per_item';

    public const TYPE_PER_KG_AND_ITEM = 'per_kg_and_item';

    protected $fillable = [
        'name',
        'description',
        'amount',
        'amount_per_kg',
        'amount_per_item',
        'fee_type',
        'is_active',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'amount_per_kg' => 'decimal:2',
        'amount_per_item' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function orderAdditionalFees()
    {
        return $this->hasMany(OrderAdditionalFee::class);
    }

    public static function getFeeTypeOptions(): array
    {
        return [
            self::TYPE_FIXED => 'Nominal Tetap',
            self::TYPE_PER_KG => 'Per Kg',
            self::TYPE_PER_ITEM => 'Per Item',
            self::TYPE_PER_KG_AND_ITEM => 'Gabungan Kg + Item',
        ];
    }

    public static function getFeeTypeLabel(?string $feeType): string
    {
        return static::getFeeTypeOptions()[$feeType] ?? ($feeType ?? '-');
    }

    public static function usesCombinedAmounts(?string $feeType): bool
    {
        return $feeType === self::TYPE_PER_KG_AND_ITEM;
    }

    public static function calculateChargeForType(
        ?string $feeType,
        float|int|string $unitAmount,
        float|int|string $weightKg = 0,
        int|string $itemQuantity = 0,
        float|int|string $unitAmountPerKg = 0,
        float|int|string $unitAmountPerItem = 0,
    ): array {
        $unitAmount = (float) $unitAmount;
        $weightKg = max((float) $weightKg, 0);
        $itemQuantity = max((int) $itemQuantity, 0);
        $unitAmountPerKg = (float) $unitAmountPerKg;
        $unitAmountPerItem = (float) $unitAmountPerItem;

        if (static::usesCombinedAmounts($feeType)) {
            $weightBasis = round($weightKg, 2);
            $itemBasis = round((float) $itemQuantity, 2);
            $weightTotal = round($unitAmountPerKg * $weightBasis, 2);
            $itemTotal = round($unitAmountPerItem * $itemBasis, 2);

            return [
                'basis' => 0.0,
                'weight_basis' => $weightBasis,
                'item_basis' => $itemBasis,
                'weight_total' => $weightTotal,
                'item_total' => $itemTotal,
                'total' => round($weightTotal + $itemTotal, 2),
            ];
        }

        $basis = match ($feeType) {
            self::TYPE_PER_KG => $weightKg,
            self::TYPE_PER_ITEM => (float) $itemQuantity,
            default => 1.0,
        };

        $basis = round($basis, 2);
        $total = round($unitAmount * $basis, 2);

        return [
            'basis' => $basis,
            'weight_basis' => $feeType === self::TYPE_PER_KG ? $basis : 0.0,
            'item_basis' => $feeType === self::TYPE_PER_ITEM ? $basis : 0.0,
            'weight_total' => $feeType === self::TYPE_PER_KG ? $total : 0.0,
            'item_total' => $feeType === self::TYPE_PER_ITEM ? $total : 0.0,
            'total' => $total,
        ];
    }

    public function calculateCharge(float|int|string $weightKg = 0, int|string $itemQuantity = 0): array
    {
        return static::calculateChargeForType(
            $this->fee_type,
            $this->amount,
            $weightKg,
            $itemQuantity,
            $this->amount_per_kg,
            $this->amount_per_item,
        );
    }

    public static function formatAmountSummary(
        ?string $feeType,
        float|int|string $amount = 0,
        float|int|string $amountPerKg = 0,
        float|int|string $amountPerItem = 0,
    ): string {
        if (static::usesCombinedAmounts($feeType)) {
            return sprintf(
                '%s/kg + %s/item',
                static::formatCurrency($amountPerKg),
                static::formatCurrency($amountPerItem),
            );
        }

        return static::formatCurrency($amount);
    }

    protected static function formatCurrency(float|int|string $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }
}
