<?php

namespace App\Services;

use App\Filament\Resources\KnowledgeBaseResource;
use App\Filament\Resources\MachineResource;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\PromoResource;
use App\Models\AdditionalFee;
use App\Models\KnowledgeBase;
use App\Models\Machine;
use App\Models\Order;
use App\Models\Promo;
use App\Models\Service;
use Illuminate\Support\Facades\Cache;

class DashboardInsightService
{
    public function forgetOperationalSnapshots(): void
    {
        foreach ([
            'dashboard.business_snapshot.'.now()->toDateString(),
            'dashboard.operations_snapshot',
            'dashboard.attention_items.v2.owner',
            'dashboard.attention_items.v2.staff',
        ] as $key) {
            Cache::forget($key);
        }
    }

    protected const CORE_CHATBOT_CATEGORIES = [
        'harga',
        'layanan',
        'promo',
        'order',
        'status',
        'mesin',
        'lokasi',
        'pembayaran',
        'keluhan',
        'perawatan',
    ];

    public function getBusinessSnapshot(): array
    {
        if (app()->environment('testing')) {
            return $this->buildBusinessSnapshot();
        }

        return Cache::remember('dashboard.business_snapshot.'.now()->toDateString(), 15, fn (): array => $this->buildBusinessSnapshot());
    }

    protected function buildBusinessSnapshot(): array
    {
        $today = now()->toDateString();
        $ordersToday = Order::query()->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()])
            ->selectRaw('COUNT(*) AS total, COALESCE(SUM(total_amount), 0) AS amount')->first();
        $overdueMachines = $this->getOverdueMachineCount();

        return [
            'active_orders' => Order::query()->active()->count(),
            'orders_today' => (int) $ordersToday->total,
            'orders_today_value' => round((float) $ordersToday->amount, 2),
            'completed_today' => Order::query()->whereBetween('completed_at', [now()->startOfDay(), now()->endOfDay()])->count(),
            'overdue_machines' => $overdueMachines,
            'available_machines' => Machine::query()->active()->where('status', 'available')->count(),
        ];
    }

    public function getOperationsSnapshot(): array
    {
        if (app()->environment('testing')) {
            return $this->buildOperationsSnapshot();
        }

        return Cache::remember('dashboard.operations_snapshot', 15, fn (): array => $this->buildOperationsSnapshot());
    }

    protected function buildOperationsSnapshot(): array
    {
        $totals = Order::query()->whereIn('status', [...Order::ACTIVE_STATUSES, 'pending_verification'])->selectRaw("COALESCE(SUM(CASE WHEN status IN ('pending','picked_up') THEN 1 ELSE 0 END),0) AS waiting,
            COALESCE(SUM(CASE WHEN status IN ('pending','picked_up') AND priority_level > 0 THEN 1 ELSE 0 END),0) AS priority_waiting,
            COALESCE(SUM(CASE WHEN status IN ('washing','drying','ironing') THEN 1 ELSE 0 END),0) AS processing,
            COALESCE(SUM(CASE WHEN status = 'ready' THEN 1 ELSE 0 END),0) AS ready,
            COALESCE(SUM(CASE WHEN status = 'pending_verification' THEN 1 ELSE 0 END),0) AS pending_verification,
            COALESCE(SUM(CASE WHEN status IN ('pending','picked_up','washing','drying','ironing','ready') AND payment_status IN ('unpaid','partial') THEN 1 ELSE 0 END),0) AS unpaid_active")
            ->first();

        return collect($totals->getAttributes())->map(fn ($value): int => (int) $value)->all();
    }

    public function getAttentionItems(): array
    {
        if (app()->environment('testing')) {
            return $this->buildAttentionItems();
        }

        return Cache::remember('dashboard.attention_items.v2.'.(auth()->user()?->isOwner() ? 'owner' : 'staff'), 15, fn (): array => $this->buildAttentionItems());
    }

    protected function buildAttentionItems(): array
    {
        $isOwner = auth()->user()?->isOwner() ?? false;
        $expiringPromos = $isOwner ? Promo::query()
            ->current()
            ->whereNotNull('end_date')
            ->whereDate('end_date', '>=', now()->toDateString())
            ->whereDate('end_date', '<=', now()->addDays(3)->toDateString())
            ->count() : 0;

        $operations = $this->getOperationsSnapshot();
        $priorityWaiting = $operations['priority_waiting'];
        $readyOrders = $operations['ready'];
        $overdueMachines = $this->getBusinessSnapshot()['overdue_machines'];
        $unpaidActive = $operations['unpaid_active'];

        $items = [
            [
                'label' => 'mesin melewati estimasi selesai',
                'value' => $overdueMachines,
                'description' => 'Periksa kondisi mesin sebelum menyelesaikan proses laundry.',
                'url' => MachineResource::getUrl(panel: 'admin'),
                'tone' => 'danger',
                'action' => 'Periksa mesin',
            ],
            [
                'label' => 'pesanan prioritas masih menunggu',
                'value' => $priorityWaiting,
                'description' => 'Dahulukan pesanan ekspres atau prioritas yang belum mulai diproses.',
                'url' => OrderResource::getUrl(parameters: ['tableFilters' => ['waiting_queue' => ['isActive' => true]]], panel: 'admin'),
                'tone' => 'warning',
                'action' => 'Buka antrean',
            ],
            [
                'label' => 'pesanan menunggu validasi',
                'value' => $operations['pending_verification'],
                'description' => 'Periksa data pesanan sebelum memasukkannya ke antrean laundry.',
                'url' => OrderResource::getUrl(parameters: ['tableFilters' => ['status' => ['value' => 'pending_verification']]], panel: 'admin'),
                'tone' => 'warning',
                'action' => 'Periksa pesanan',
            ],
            [
                'label' => 'pesanan siap diambil',
                'value' => $readyOrders,
                'description' => 'Laundry sudah selesai. Hubungi pelanggan untuk pengambilan.',
                'url' => OrderResource::getUrl(parameters: ['tableFilters' => ['status' => ['value' => 'ready']]], panel: 'admin'),
                'tone' => 'success',
                'action' => 'Lihat pesanan',
            ],
            [
                'label' => 'pesanan aktif belum lunas',
                'value' => $unpaidActive,
                'description' => 'Periksa pembayaran pesanan yang belum lunas atau baru dibayar sebagian.',
                'url' => OrderResource::getUrl(panel: 'admin'),
                'tone' => 'warning',
                'action' => 'Buka data order',
            ],
        ];

        if (auth()->user()?->isOwner()) {
            $items[] = [
                'label' => 'promo berakhir dalam 3 hari',
                'value' => $expiringPromos,
                'description' => 'Tinjau tanggal berakhir dan tentukan apakah promo perlu diperpanjang.',
                'url' => PromoResource::getUrl(panel: 'admin'),
                'tone' => 'warning',
                'action' => 'Tinjau promo',
            ];
        }

        return array_values(array_filter($items, fn (array $item): bool => $item['value'] > 0));
    }

    public function getChatbotReadiness(): array
    {
        if (app()->environment('testing')) {
            return $this->buildChatbotReadiness();
        }

        return Cache::remember('dashboard.chatbot_readiness', 30, fn (): array => $this->buildChatbotReadiness());
    }

    protected function buildChatbotReadiness(): array
    {
        $categoryCounts = KnowledgeBase::query()
            ->customerVisible()
            ->selectRaw('category, COUNT(*) as total')
            ->groupBy('category')
            ->pluck('total', 'category')
            ->all();

        $coveredCategories = [];
        $missingCategories = [];
        $thinCategories = [];

        foreach (self::CORE_CHATBOT_CATEGORIES as $category) {
            $count = (int) ($categoryCounts[$category] ?? 0);

            if ($count <= 0) {
                $missingCategories[] = $category;

                continue;
            }

            $coveredCategories[] = $category;

            if ($count < 2) {
                $thinCategories[] = $category;
            }
        }

        return [
            'active_entries' => array_sum($categoryCounts),
            'pending_review_entries' => KnowledgeBase::query()->where('needs_review', true)->count(),
            'core_categories_total' => count(self::CORE_CHATBOT_CATEGORIES),
            'covered_core_categories' => count($coveredCategories),
            'covered_categories' => $coveredCategories,
            'missing_categories' => $missingCategories,
            'thin_categories' => $thinCategories,
            'active_services' => Service::query()->active()->count(),
            'current_promos' => Promo::query()->current()->count(),
            'active_additional_fees' => AdditionalFee::query()->active()->count(),
        ];
    }

    public function getQuickActions(): array
    {
        $actions = [
            [
                'label' => 'Tambah order laundry',
                'description' => 'Langsung input order baru dari meja admin.',
                'url' => OrderResource::getUrl('create', panel: 'admin'),
                'icon' => 'heroicon-o-plus-circle',
                'color' => 'primary',
            ],
            [
                'label' => 'Buka data order',
                'description' => 'Cek antrean, status, pembayaran, dan order yang siap diambil.',
                'url' => OrderResource::getUrl(panel: 'admin'),
                'icon' => 'heroicon-o-clipboard-document-list',
                'color' => 'gray',
            ],
            [
                'label' => 'Pantau mesin laundry',
                'description' => 'Lihat mesin tersedia, yang sedang jalan, dan yang perlu dicek.',
                'url' => MachineResource::getUrl(panel: 'admin'),
                'icon' => 'heroicon-o-cog-6-tooth',
                'color' => 'gray',
            ],
        ];

        if (auth()->user()?->isOwner()) {
            $actions[] = [
                'label' => 'Tambah promo',
                'description' => 'Buat promo baru lengkap dengan syarat berat atau item.',
                'url' => PromoResource::getUrl('create', panel: 'admin'),
                'icon' => 'heroicon-o-ticket',
                'color' => 'gray',
            ];

            $actions[] = [
                'label' => 'Tambah FAQ chatbot',
                'description' => 'Tambahkan jawaban untuk pertanyaan yang sering diajukan pelanggan.',
                'url' => KnowledgeBaseResource::getUrl('create', panel: 'admin'),
                'icon' => 'heroicon-o-book-open',
                'color' => 'gray',
            ];
        }

        if (! OrderResource::canCreate()) {
            unset($actions[0]);
        }
        if (! OrderResource::canViewAny()) {
            unset($actions[1]);
        }
        if (! MachineResource::canViewAny()) {
            unset($actions[2]);
        }

        return array_values($actions);
    }

    protected function getOverdueMachineCount(): int
    {
        return Machine::query()
            ->active()
            ->whereIn('status', Machine::PROCESSING_STATUSES)
            ->where(function ($query): void {
                $query
                    ->whereHas('activeAssignment', function ($assignmentQuery): void {
                        $assignmentQuery
                            ->whereNotNull('estimated_finish_at')
                            ->where('estimated_finish_at', '<', now());
                    })
                    ->orWhere(function ($fallbackQuery): void {
                        $fallbackQuery
                            ->whereDoesntHave('activeAssignment', function ($assignmentQuery): void {
                                $assignmentQuery->whereNotNull('estimated_finish_at');
                            })
                            ->whereNotNull('estimated_finish_time')
                            ->where('estimated_finish_time', '<', now());
                    });
            })
            ->count();
    }
}
