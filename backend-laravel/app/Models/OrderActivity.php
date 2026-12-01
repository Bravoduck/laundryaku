<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class OrderActivity extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['before_data' => 'array', 'after_data' => 'array'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Riwayat order tidak boleh diubah.'));
        static::deleting(fn () => throw new \LogicException('Riwayat order tidak boleh dihapus.'));
    }

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function getLabelAttribute(): string
    {
        return match ($this->action) {
            'created' => 'Order dibuat',
            'intake_corrected' => 'Data penerimaan dikoreksi',
            'status_changed' => 'Tahap operasional diperbarui',
            'machine_finished' => 'Proses mesin selesai',
            'note_added' => 'Catatan ditambahkan',
            'estimate_changed' => 'Estimasi selesai diperbarui',
            'payment_recorded' => 'Pembayaran dicatat',
            'payment_corrected' => 'Pembayaran dikoreksi',
            'cancelled' => 'Order dibatalkan',
            'reopened' => 'Order dibuka kembali',
            'credit_handover' => 'Penyerahan dengan persetujuan piutang',
            default => 'Data order diperbarui',
        };
    }

    public function getDisplayChangesAttribute(): array
    {
        $labels = [
            'customer_name' => 'Nama pelanggan', 'customer_phone' => 'No. WhatsApp', 'customer_address' => 'Alamat',
            'service_id' => 'Layanan', 'promo_id' => 'Promo', 'weight_kg' => 'Berat (kg)', 'item_quantity' => 'Jumlah item',
            'subtotal' => 'Subtotal', 'additional_fee_total' => 'Biaya tambahan', 'discount_amount' => 'Diskon', 'total_amount' => 'Total tagihan',
            'status' => 'Status order', 'payment_status' => 'Pembayaran', 'payment_method' => 'Metode pembayaran',
            'payment_reference' => 'Referensi pembayaran', 'paid_at' => 'Waktu bayar', 'estimated_ready_at' => 'Estimasi selesai',
            'priority_level' => 'Prioritas', 'intake_revision' => 'Revisi penerimaan', 'machine' => 'Mesin', 'process' => 'Proses',
            'additional_fee_lines' => 'Rincian biaya tambahan',
        ];
        $changes = [];
        foreach ($labels as $field => $label) {
            $before = $this->before_data[$field] ?? null;
            $after = $this->after_data[$field] ?? null;
            if (! array_key_exists($field, $this->after_data) || (string) json_encode($before) === (string) json_encode($after)) {
                continue;
            }
            $format = static function ($value) use ($field): string {
                if ($value === null || $value === '') {
                    return '—';
                }
                if (in_array($field, ['subtotal', 'additional_fee_total', 'discount_amount', 'total_amount'], true)) {
                    return 'Rp '.number_format((float) $value, 0, ',', '.');
                }
                if ($field === 'service_id') {
                    return Service::find($value)?->name ?? 'Layanan sebelumnya';
                }
                if ($field === 'promo_id') {
                    return Promo::find($value)?->name ?? 'Promo sebelumnya';
                }
                if ($field === 'additional_fee_lines') {
                    return collect($value)->map(fn ($line): string => ($line['fee_name'] ?? 'Biaya tambahan').' (Rp '.number_format((float) ($line['calculated_total'] ?? 0), 0, ',', '.').')')->implode(', ') ?: '—';
                }
                if (in_array($field, ['status', 'payment_status', 'process'], true)) {
                    return ['pending' => 'Pending', 'picked_up' => 'Sudah diterima', 'washing' => 'Cuci', 'drying' => 'Pengeringan',
                        'ironing' => 'Setrika', 'ready' => 'Siap diambil', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan',
                        'paid' => 'Lunas', 'unpaid' => 'Belum bayar'][$value] ?? (string) $value;
                }
                if (in_array($field, ['paid_at', 'estimated_ready_at'], true)) {
                    return Carbon::parse($value)->timezone(config('app.timezone'))->format('d/m/Y H:i');
                }

                return (string) $value;
            };
            $changes[] = ['label' => $label, 'before' => $format($before), 'after' => $format($after)];
        }

        return $changes;
    }
}
