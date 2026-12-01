<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderMachineAssignment extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_FINISHED = 'finished';

    public const STATUS_CANCELLED = 'cancelled';

    public const PROCESS_WASHING = 'washing';

    public const PROCESS_DRYING = 'drying';

    protected $fillable = [
        'order_id',
        'machine_id',
        'process_type',
        'status',
        'started_at',
        'estimated_finish_at',
        'finished_at',
        'notes',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'estimated_finish_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function machine()
    {
        return $this->belongsTo(Machine::class)->withTrashed();
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeFinished($query)
    {
        return $query->where('status', self::STATUS_FINISHED);
    }

    public function getProcessLabelAttribute(): string
    {
        return match ($this->process_type) {
            self::PROCESS_WASHING => 'Cuci',
            self::PROCESS_DRYING => 'Pengeringan',
            default => 'Proses',
        };
    }
}
