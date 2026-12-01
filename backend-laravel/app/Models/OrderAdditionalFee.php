<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderAdditionalFee extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'additional_fee_id',
        'fee_name',
        'fee_type',
        'unit_amount',
        'unit_amount_per_kg',
        'unit_amount_per_item',
        'calculation_basis',
        'calculation_basis_kg',
        'calculation_basis_item',
        'calculated_total',
        'sort_order',
    ];

    protected $casts = [
        'additional_fee_id' => 'integer',
        'unit_amount' => 'decimal:2',
        'unit_amount_per_kg' => 'decimal:2',
        'unit_amount_per_item' => 'decimal:2',
        'calculation_basis' => 'decimal:2',
        'calculation_basis_kg' => 'decimal:2',
        'calculation_basis_item' => 'decimal:2',
        'calculated_total' => 'decimal:2',
        'sort_order' => 'integer',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function additionalFee()
    {
        return $this->belongsTo(AdditionalFee::class);
    }
}
