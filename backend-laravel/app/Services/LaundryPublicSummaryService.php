<?php

namespace App\Services;

use App\Models\AdditionalFee;
use App\Models\Machine;
use App\Models\Order;
use App\Models\Promo;
use App\Models\Service;

class LaundryPublicSummaryService
{
    public function getOverview(): array
    {
        return [
            'prices' => $this->getPriceSnapshot(serviceLimit: 30, promoLimit: 10, additionalFeeLimit: 20),
            'queue' => [
                'waiting' => Order::query()->waiting()->count(),
                'processing' => Order::query()->processing()->count(),
            ],
        ];
    }

    public function getPriceSnapshot(int $serviceLimit = 3, int $promoLimit = 2, int $additionalFeeLimit = 2): array
    {
        $services = Service::query()
            ->active()
            ->orderByRaw('CASE WHEN price_per_kg > 0 THEN 0 ELSE 1 END')
            ->orderBy('category')
            ->orderBy('name')
            ->limit($serviceLimit)
            ->get()
            ->map(fn (Service $service): array => [
                'name' => $service->name,
                'price_summary' => $this->formatServicePrice($service),
            ])
            ->values()
            ->all();

        $promos = Promo::query()
            ->current()
            ->orderByDesc('discount_percent')
            ->orderBy('name')
            ->limit($promoLimit)
            ->get()
            ->map(fn (Promo $promo): array => [
                'name' => $promo->name,
                'discount_percent' => (int) $promo->discount_percent,
                'requirement_summary' => $promo->getRequirementSummary(),
            ])
            ->values()
            ->all();

        $additionalFees = AdditionalFee::query()
            ->active()
            ->orderBy('name')
            ->limit($additionalFeeLimit)
            ->get()
            ->map(fn (AdditionalFee $fee): array => [
                'name' => $fee->name,
                'fee_type' => $fee->fee_type,
                'amount_summary' => $this->formatAdditionalFeeSummary($fee),
            ])
            ->values()
            ->all();

        return [
            'services' => $services,
            'promos' => $promos,
            'additional_fees' => $additionalFees,
        ];
    }

    public function getMachineSnapshot(): array
    {
        $machines = Machine::query()
            ->active()
            ->orderBy('type')
            ->orderBy('name')
            ->get();

        $nextReady = $machines
            ->filter(fn (Machine $machine): bool => $machine->estimated_finish_time !== null)
            ->sortBy('estimated_finish_time')
            ->first();

        return [
            'total' => $machines->count(),
            'available' => $machines->where('status', 'available')->count(),
            'busy' => $machines->whereIn('status', Machine::PROCESSING_STATUSES)->count(),
            'maintenance' => $machines->whereIn('status', ['maintenance', 'offline'])->count(),
            'overdue' => $machines->filter(fn (Machine $machine): bool => $machine->isEstimateOverdue())->count(),
            'next_ready' => $nextReady ? [
                'name' => $nextReady->name,
                'type' => $nextReady->type,
                'minutes_remaining' => $nextReady->estimated_finish_minutes,
                'status_label' => $nextReady->estimated_status_label,
                'is_overdue' => $nextReady->isEstimateOverdue(),
            ] : null,
        ];
    }

    public function getOrderSnapshot(): array
    {
        return [
            'total' => Order::query()->count(),
            'active' => Order::query()->active()->count(),
            'completed_today' => Order::query()->whereDate('completed_at', now()->toDateString())->count(),
        ];
    }

    public function formatServicePrice(Service $service): string
    {
        $prices = collect();

        if ((float) $service->price_per_kg > 0) {
            $prices->push($this->formatCurrency($service->price_per_kg).'/kg');
        }

        if ((float) $service->price_per_item > 0) {
            $prices->push($this->formatCurrency($service->price_per_item).'/item');
        }

        return $prices->isEmpty() ? 'Hubungi admin' : $prices->implode(' | ');
    }

    public function formatAdditionalFeeSummary(AdditionalFee $fee): string
    {
        if (AdditionalFee::usesCombinedAmounts($fee->fee_type)) {
            return sprintf(
                '%s/kg + %s/item',
                $this->formatCurrency($fee->amount_per_kg),
                $this->formatCurrency($fee->amount_per_item),
            );
        }

        return $this->formatCurrency($fee->amount).match ($fee->fee_type) {
            AdditionalFee::TYPE_PER_KG => '/kg',
            AdditionalFee::TYPE_PER_ITEM => '/item',
            default => '',
        };
    }

    public function formatCurrency(float|int|string $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }
}
