<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Order extends Model
{
    use HasFactory;

    protected $attributes = [
        'payment_status' => self::PAYMENT_UNPAID,
        'intake_revision' => 1,
    ];

    public const PAYMENT_UNPAID = 'unpaid';

    public const PAYMENT_PAID = 'paid';

    public const PAYMENT_CANCELLED = 'cancelled';

    public const PAYMENT_FIELDS = [
        'payment_status',
        'payment_method',
        'paid_at',
        'paid_by',
        'payment_reference',
        'payment_note',
    ];

    public const WAITING_STATUSES = ['pending', 'picked_up'];

    public const PROCESSING_STATUSES = ['washing', 'drying', 'ironing'];

    public const ACTIVE_STATUSES = ['pending', 'picked_up', 'washing', 'drying', 'ironing', 'ready'];

    public ?string $auditReason = null;

    public ?string $auditAction = null;

    public bool $skipActivityLog = false;

    protected $fillable = [
        'order_number',
        'source_channel',
        'verification_status',
        'verification_code',
        'verified_at',
        'queue_date',
        'queue_number',
        'priority_level',
        'queued_at',
        'estimated_ready_at',
        'customer_name',
        'customer_phone',
        'customer_address',
        'service_id',
        'promo_id',
        'weight_kg',
        'item_quantity',
        'subtotal',
        'additional_fee_total',
        'discount_amount',
        'total_amount',
        'status',
        'pickup_type',
        'requested_pickup_time',
        'notes',
        'raw_order_message',
        'pickup_at',
        'completed_at',
        'ready_notification_sent_at',
        'service_price_per_kg',
        'service_price_per_item',
        'promo_snapshot',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $order): void {
            $order->order_number = Str::upper(trim((string) $order->order_number)) ?: static::generateUniqueOrderNumber();
        });

        static::updating(function (self $order): void {
            if ($order->isDirty('order_number')) {
                throw new \LogicException('Order ID tidak boleh diubah setelah order dibuat.');
            }

            if ($order->isDirty(self::PAYMENT_FIELDS)) {
                throw new \LogicException('Data pembayaran hanya boleh diubah melalui PaymentStatusService.');
            }
        });
    }

    protected $casts = [
        'verified_at' => 'datetime',
        'queue_date' => 'date',
        'queue_number' => 'integer',
        'priority_level' => 'integer',
        'queued_at' => 'datetime',
        'estimated_ready_at' => 'datetime',
        'weight_kg' => 'decimal:2',
        'item_quantity' => 'integer',
        'subtotal' => 'decimal:2',
        'additional_fee_total' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'requested_pickup_time' => 'datetime',
        'pickup_at' => 'datetime',
        'completed_at' => 'datetime',
        'ready_notification_sent_at' => 'datetime',
        'paid_at' => 'datetime',
        'intake_revision' => 'integer',
        'service_price_per_kg' => 'decimal:2',
        'service_price_per_item' => 'decimal:2',
        'promo_snapshot' => 'array',
    ];

    public function getRouteKeyName(): string
    {
        return 'order_number';
    }

    public function scopeForCustomerPhone(Builder $query, string $phone): Builder
    {
        if (! preg_match('/^62\d{8,13}$/', $phone)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('customer_phone', [$phone, '+'.$phone, '0'.substr($phone, 2), substr($phone, 2)]);
    }

    public function paidBy()
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function activities()
    {
        return $this->hasMany(OrderActivity::class)->latest('id');
    }

    public function canCorrectIntake(): bool
    {
        return in_array($this->status, self::WAITING_STATUSES, true)
            && $this->payment_status === self::PAYMENT_UNPAID
            && ! $this->paymentStatusAudits()->where('to_status', self::PAYMENT_PAID)->exists()
            && ! $this->machineAssignments()->exists()
            && ! $this->activities()->whereIn('action', ['status_changed', 'reopened'])
                ->whereNotIn('after_data->status', self::WAITING_STATUSES)->exists();
    }

    public function paymentStatusAudits()
    {
        return $this->hasMany(PaymentStatusAudit::class);
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function promo()
    {
        return $this->belongsTo(Promo::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function additionalFees()
    {
        return $this->hasMany(OrderAdditionalFee::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function machineAssignments()
    {
        return $this->hasMany(OrderMachineAssignment::class);
    }

    public function activeMachineAssignment()
    {
        return $this->hasOne(OrderMachineAssignment::class)
            ->where('status', OrderMachineAssignment::STATUS_ACTIVE)
            ->latest('started_at')
            ->latest('id');
    }

    public function latestMachineAssignment()
    {
        return $this->hasOne(OrderMachineAssignment::class)
            ->latest('started_at')
            ->latest('id');
    }

    public function machines()
    {
        return $this->hasMany(Machine::class, 'current_order_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    public function scopeWaiting(Builder $query): Builder
    {
        return $query->whereIn('status', self::WAITING_STATUSES);
    }

    public function scopeProcessing(Builder $query): Builder
    {
        return $query->whereIn('status', self::PROCESSING_STATUSES);
    }

    public function scopeReady(Builder $query): Builder
    {
        return $query->where('status', 'ready');
    }

    public function scopePendingVerification(Builder $query): Builder
    {
        return $query->where('status', 'pending_verification');
    }

    public function scopeQueueOrdered(Builder $query): Builder
    {
        return $query
            ->orderByDesc('priority_level')
            ->orderBy('queued_at')
            ->orderBy('queue_number')
            ->orderBy('id');
    }

    public function getQueueLabelAttribute(): ?string
    {
        if ($this->queue_number === null) {
            return null;
        }

        $date = $this->queue_date?->format('Ymd') ?? $this->created_at?->format('Ymd') ?? now()->format('Ymd');

        return $date.'-'.str_pad((string) $this->queue_number, 3, '0', STR_PAD_LEFT);
    }

    public function getQueuePositionAttribute(): ?int
    {
        if (array_key_exists('queue_position_value', $this->attributes)) {
            return $this->attributes['queue_position_value'] === null ? null : (int) $this->attributes['queue_position_value'];
        }
        if (! in_array($this->status, self::WAITING_STATUSES, true) || $this->queued_at === null) {
            return null;
        }

        $ahead = static::query()
            ->waiting()
            ->where('id', '!=', $this->id)
            ->where(function (Builder $query) {
                $query
                    ->where('priority_level', '>', $this->priority_level)
                    ->orWhere(function (Builder $query) {
                        $query
                            ->where('priority_level', $this->priority_level)
                            ->where('queued_at', '<', $this->queued_at);
                    })
                    ->orWhere(function (Builder $query) {
                        $query
                            ->where('priority_level', $this->priority_level)
                            ->where('queued_at', $this->queued_at)
                            ->where('queue_number', '<', $this->queue_number);
                    })
                    ->orWhere(function (Builder $query) {
                        $query
                            ->where('priority_level', $this->priority_level)
                            ->where('queued_at', $this->queued_at)
                            ->where('queue_number', $this->queue_number)
                            ->where('id', '<', $this->id);
                    });
            })
            ->count();

        return $ahead + 1;
    }

    public function scopeWithQueuePosition(Builder $query): Builder
    {
        $placeholders = implode(',', array_fill(0, count(self::WAITING_STATUSES), '?'));

        return $query->select('orders.*')->selectRaw(
            "CASE WHEN orders.status IN ({$placeholders}) AND orders.queued_at IS NOT NULL THEN
            (SELECT COUNT(*) FROM orders AS ahead WHERE ahead.status IN ({$placeholders}) AND ahead.id != orders.id AND
                (ahead.priority_level > orders.priority_level OR
                (ahead.priority_level = orders.priority_level AND ahead.queued_at < orders.queued_at) OR
                (ahead.priority_level = orders.priority_level AND ahead.queued_at = orders.queued_at AND ahead.queue_number < orders.queue_number) OR
                (ahead.priority_level = orders.priority_level AND ahead.queued_at = orders.queued_at AND ahead.queue_number = orders.queue_number AND ahead.id < orders.id))) + 1
            ELSE NULL END AS queue_position_value",
            array_merge(self::WAITING_STATUSES, self::WAITING_STATUSES),
        );
    }

    public function getVerificationLabelAttribute(): string
    {
        return match ($this->verification_status) {
            'awaiting_customer_confirmation' => 'Menunggu Konfirmasi Pelanggan',
            'rejected' => 'Ditolak',
            default => 'Terverifikasi',
        };
    }

    public static function generateUniqueOrderNumber(): string
    {
        do {
            $orderNumber = 'ORD-'.Str::upper(Str::random(6));
        } while (static::query()->where('order_number', $orderNumber)->exists());

        return $orderNumber;
    }
}
