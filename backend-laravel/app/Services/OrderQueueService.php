<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\Order;
use App\Models\OrderMachineAssignment;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderQueueService
{
    public function __construct(
        protected ChatContextService $chatContextService,
    ) {}

    public function prepareOrderData(array $data, ?Order $order = null): array
    {
        $status = $data['status'] ?? $order?->status ?? 'pending';
        $priorityLevel = $data['priority_level'] ?? $order?->priority_level;

        if ($priorityLevel === null || $priorityLevel === '') {
            $priorityLevel = $this->inferPriorityLevel($data['service_id'] ?? $order?->service_id);
        }

        $data['customer_phone'] = $this->normalizePhone($data['customer_phone'] ?? $order?->customer_phone ?? '');
        $data['priority_level'] = (int) $priorityLevel;

        if ($status === 'pending_verification') {
            $data['queue_date'] = null;
            $data['queued_at'] = null;
            $data['queue_number'] = null;
            $data['estimated_ready_at'] = null;

            return $data;
        }

        $queueDate = $data['queue_date'] ?? $order?->queue_date?->toDateString() ?? now()->toDateString();
        $queuedAt = $data['queued_at'] ?? $order?->queued_at?->format('Y-m-d H:i:s') ?? now()->format('Y-m-d H:i:s');

        $data['queue_date'] = $queueDate;
        $data['queued_at'] = $queuedAt;
        $data['queue_number'] = $data['queue_number'] ?? $order?->queue_number ?? $this->generateNextQueueNumber($queueDate, $order);

        if ($status === 'completed' && empty($data['completed_at']) && $order?->status !== 'completed') {
            $data['completed_at'] = now();
        }

        if ($status === 'picked_up' && empty($data['pickup_at']) && $order?->pickup_at === null) {
            $data['pickup_at'] = now();
        }

        if (empty($data['estimated_ready_at']) || $order === null) {
            $data['estimated_ready_at'] = $this->estimateReadyAt(
                $data['service_id'] ?? $order?->service_id,
                $queuedAt,
                $priorityLevel,
            );
        }

        return $data;
    }

    public function advanceStatus(Order $order): void
    {
        $nextStatus = $this->resolveNextStatus($order);

        if ($nextStatus === null) {
            return;
        }

        $this->updateStatus($order, $nextStatus);
    }

    public function updateStatus(Order $order, string $status): void
    {
        if (! $this->canMoveToStatus($order, $status)) {
            return;
        }

        $payload = ['status' => $status];

        if (in_array($status, ['picked_up', 'washing', 'drying', 'ironing', 'ready', 'completed'], true) && $order->pickup_at === null) {
            $payload['pickup_at'] = now();
        }

        if (in_array($status, ['ready', 'completed'], true) && $order->estimated_ready_at === null) {
            $payload['estimated_ready_at'] = now();
        }

        if ($status === 'completed') {
            $payload['completed_at'] = now();
        }

        $order->update($this->prepareOrderData($payload, $order));
    }

    public function forceUpdateStatus(Order $order, string $status): void
    {
        if (! in_array($status, $this->getAllAvailableStatuses(), true)) {
            return;
        }

        if ($status === $order->status) {
            return;
        }

        $payload = ['status' => $status];

        if ($status === 'pending_verification') {
            $payload['pickup_at'] = null;
            $payload['completed_at'] = null;
            $order->update($this->prepareOrderData($payload, $order));

            return;
        }

        if (in_array($status, ['picked_up', 'washing', 'drying', 'ironing', 'ready', 'completed'], true) && $order->pickup_at === null) {
            $payload['pickup_at'] = now();
        }

        if (in_array($status, ['ready', 'completed'], true) && $order->estimated_ready_at === null) {
            $payload['estimated_ready_at'] = now();
        }

        if ($status === 'completed' && $order->completed_at === null) {
            $payload['completed_at'] = now();
        }

        if (($status !== 'completed') && ($order->completed_at !== null)) {
            $payload['completed_at'] = null;
        }

        $order->update($this->prepareOrderData($payload, $order));
    }

    public function canAdvanceStatus(Order $order): bool
    {
        return $this->resolveNextStatus($order) !== null;
    }

    public function canMoveToStatus(Order $order, string $status): bool
    {
        return in_array($status, $this->getAvailableStatusTargets($order), true);
    }

    public function getAvailableStatusTargets(Order $order): array
    {
        $workflow = ['pending', 'picked_up', 'washing', 'drying', 'ironing', 'ready', 'completed'];
        $currentIndex = array_search($order->status, $workflow, true);

        if ($order->status === 'completed' || $order->status === 'cancelled') {
            return [];
        }

        if ($currentIndex === false) {
            return ['cancelled'];
        }

        $targets = array_slice($workflow, $currentIndex + 1);
        $targets[] = 'cancelled';

        return array_values(array_unique($targets));
    }

    public function getAllAvailableStatuses(): array
    {
        return [
            'pending_verification',
            'pending',
            'picked_up',
            'washing',
            'drying',
            'ironing',
            'ready',
            'completed',
            'cancelled',
        ];
    }

    public function getStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pending',
            'picked_up' => 'Sudah Diterima',
            'washing' => 'Sedang Dicuci',
            'drying' => 'Sedang Dikeringkan',
            'ironing' => 'Sedang Disetrika',
            'ready' => 'Siap Diambil',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            'pending_verification' => 'Menunggu Validasi',
            default => Str::headline($status),
        };
    }

    public function getNextStatusLabel(Order $order): ?string
    {
        $nextStatus = $this->resolveNextStatus($order);

        return match ($nextStatus) {
            'picked_up', 'washing', 'drying', 'ironing', 'ready', 'completed' => $this->getStatusLabel($nextStatus),
            default => null,
        };
    }

    public function resolveChatQueueReply(string $message, ?string $sender = null): ?array
    {
        $normalized = $this->normalizeChatText($message);
        $context = $this->chatContextService->get($sender);
        $orderNumber = $this->extractOrderNumber($message);
        $phoneFromMessage = $this->extractPhoneFromMessage($message);
        $hasQueueIntent = $this->hasQueueIntent($normalized);
        $expectsQueueLookup = ($context['type'] ?? null) === 'queue_lookup';
        $isLookupValueOnly = $this->isLookupValueOnly($normalized, $orderNumber, $phoneFromMessage);

        if ($expectsQueueLookup && ! $hasQueueIntent && $orderNumber === null && ! $isLookupValueOnly) {
            $this->chatContextService->clear($sender);

            return null;
        }

        // Explanations of status terms belong to the FAQ retrieval, not a private lookup.
        if ($orderNumber === null && $phoneFromMessage === null && preg_match('/\b(arti|artinya|maksud|mengapa|kenapa|bagaimana|ditentukan)\b/', $normalized)) {
            return null;
        }

        if (! $hasQueueIntent && ! $expectsQueueLookup && $orderNumber === null && ! $isLookupValueOnly) {
            return null;
        }

        if ($orderNumber === null && $phoneFromMessage === null && $this->isGeneralQueueSnapshotRequest($normalized)) {
            $this->chatContextService->clear($sender);

            return [
                'answer' => $this->buildQueueSnapshotReply(),
                'response_type' => 'queue_snapshot',
                'found' => false,
            ];
        }

        if ($orderNumber === null && $phoneFromMessage === null) {
            $this->chatContextService->remember($sender, 'queue_lookup');

            return [
                'answer' => $this->buildQueueLookupPrompt(),
                'response_type' => 'queue_prompt',
                'found' => false,
            ];
        }

        $lookup = $this->lookupCustomerStatusData(
            orderNumber: $orderNumber,
            customerPhone: $phoneFromMessage,
            sender: $sender,
        );

        if ($lookup['found']) {
            $this->chatContextService->clear($sender);
        } else {
            $this->chatContextService->remember($sender, 'queue_lookup');
        }

        return [
            'answer' => $lookup['answer'],
            'response_type' => $lookup['response_type'] ?? ($lookup['found'] ? 'queue_status' : 'queue_prompt'),
            'found' => $lookup['found'],
            'data' => $lookup['data'] ?? null,
            'interactive' => $lookup['interactive'] ?? null,
        ];
    }

    public function lookupStatusData(?string $orderNumber = null, ?string $customerPhone = null, ?string $sender = null): array
    {
        if ($orderNumber !== null) {
            $order = Order::query()
                ->with($this->orderStatusRelations())
                ->where('order_number', Str::upper(trim($orderNumber)))
                ->when($customerPhone !== null, fn (Builder $query): Builder => $query->forCustomerPhone($this->normalizePhone($customerPhone)))
                ->first();

            if ($order === null) {
                return [
                    'found' => false,
                    'answer' => $this->buildMissingOrderReply($orderNumber),
                    'data' => null,
                    'response_type' => 'queue_prompt',
                ];
            }

            return [
                'found' => true,
                'answer' => $this->buildOrderStatusReply($order),
                'data' => $this->formatOrderStatusData($order),
                'response_type' => 'queue_status',
            ];
        }

        $phone = $customerPhone !== null
            ? $this->normalizePhone($customerPhone)
            : $this->normalizePhone($sender ?? '');

        if ($phone === '') {
            return [
                'found' => false,
                'answer' => $this->buildMissingOrderReply(),
                'data' => null,
                'response_type' => 'queue_prompt',
            ];
        }

        $orders = $this->findOrdersByPhone($phone);

        if ($orders->isEmpty()) {
            return [
                'found' => false,
                'answer' => $this->buildMissingOrderReply(),
                'data' => null,
                'response_type' => 'queue_prompt',
            ];
        }

        if ($orders->count() === 1) {
            $order = $orders->first();

            return [
                'found' => true,
                'answer' => $this->buildOrderStatusReply($order),
                'data' => $this->formatOrderStatusData($order),
                'response_type' => 'queue_status',
            ];
        }

        return [
            'found' => true,
            'answer' => $this->buildOrderSelectionReply($orders, $phone),
            'data' => $this->formatMultipleOrderStatusData($orders, $phone),
            'interactive' => $this->buildOrderSelectionInteractive($orders, $phone),
            'response_type' => 'queue_order_selection',
        ];
    }

    public function lookupCustomerStatusData(?string $orderNumber = null, ?string $customerPhone = null, ?string $sender = null): array
    {
        $owner = $this->normalizePhone($sender ?? '');
        $denied = [
            'found' => false, 'data' => null, 'response_type' => 'queue_prompt',
            'answer' => 'Order belum dapat ditemukan untuk nomor WhatsApp pengirim. Kirim Order ID dari nomor yang dicatat pada order, atau hubungi kasir jika nomor berbeda.',
        ];
        if ($owner === '' || ($customerPhone !== null && $this->normalizePhone($customerPhone) !== $owner)) {
            return $denied;
        }
        $lookup = $this->lookupStatusData($orderNumber, $owner, $owner);
        if (! $lookup['found']) {
            return $denied;
        }
        $allowed = array_flip(['order_number', 'status', 'status_label', 'queue_label', 'queue_position', 'estimated_ready_at', 'service_name', 'total_amount', 'payment_status', 'payment_status_label', 'created_at', 'ordered_at']);
        $data = $lookup['data'] ?? [];
        if (isset($data['order_number'])) {
            $data = array_intersect_key($data, $allowed);
            $lines = ['Status order '.$data['order_number'].': '.$data['status_label'], 'Layanan: '.($data['service_name'] ?? '-')];
            if ($data['queue_label'] ?? null) {
                $lines[] = 'Nomor antrean: '.$data['queue_label'];
            }
            if ($data['queue_position'] ?? null) {
                $lines[] = 'Posisi antrean: '.$data['queue_position'];
            }
            if ($data['estimated_ready_at'] ?? null) {
                $lines[] = 'Perkiraan selesai: '.Carbon::parse($data['estimated_ready_at'])->format('d/m/Y H:i').' (dapat berubah).';
            }
            $lines[] = 'Pembayaran: '.($data['payment_status_label'] ?? '-').'. Pembayaran ditangani kasir.';
            $lookup['answer'] = implode("\n", $lines);
        } else {
            $data = ['orders' => array_map(fn (array $row): array => array_intersect_key($row, $allowed), $data['orders'] ?? [])];
        }
        $lookup['data'] = $data;

        return $lookup;
    }

    public function getQueueSnapshot(): array
    {
        return [
            'waiting' => Order::query()->waiting()->count(),
            'processing' => Order::query()->processing()->count(),
            'ready' => Order::query()->ready()->count(),
            'active' => Order::query()->active()->count(),
            'completed_today' => Order::query()->whereDate('completed_at', now()->toDateString())->count(),
            'available_machines' => Machine::query()->active()->where('status', 'available')->count(),
        ];
    }

    public function normalizePhone(string $phone): string
    {
        if (str_contains($phone, '@') && ! preg_match('/^\d+(?::\d+)?@(s\.whatsapp\.net|c\.us)$/', $phone)) {
            return '';
        }
        $phone = preg_replace('/(?::\d+)?@.*$/', '', $phone) ?? $phone;
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($digits === '') {
            return '';
        }

        if (Str::startsWith($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (Str::startsWith($digits, '8')) {
            $digits = '62'.$digits;
        }

        return preg_match('/^62\d{8,13}$/', $digits) ? $digits : '';
    }

    public function formatPhoneForDisplay(?string $phone): string
    {
        $phone = $this->normalizePhone((string) $phone);

        if ($phone === '') {
            return '-';
        }

        if (Str::startsWith($phone, '62')) {
            return '0'.substr($phone, 2);
        }

        return $phone;
    }

    public function previewQueueNumber(?string $queueDate = null): int
    {
        return $this->generateNextQueueNumber($queueDate ?? now()->toDateString());
    }

    public function allocateQueueNumber(string $queueDate): int
    {
        return DB::transaction(function () use ($queueDate): int {
            DB::table('order_queue_counters')->insertOrIgnore(['queue_date' => $queueDate, 'last_number' => 0]);
            $counter = DB::table('order_queue_counters')->where('queue_date', $queueDate)->lockForUpdate()->first();
            $maxExisting = Order::query()->whereDate('queue_date', $queueDate)->max('queue_number');
            $number = max((int) $counter->last_number, (int) $maxExisting) + 1;
            DB::table('order_queue_counters')->where('queue_date', $queueDate)->update(['last_number' => $number]);

            return $number;
        }, 3);
    }

    public function inferPriorityLevel(int|string|null $serviceId): int
    {
        if ($serviceId === null || $serviceId === '') {
            return 0;
        }

        $service = Service::query()->find($serviceId);

        if ($service === null) {
            return 0;
        }

        $haystack = Str::lower($service->name.' '.$service->category);

        return Str::contains($haystack, ['express', 'prioritas', 'priority']) ? 1 : 0;
    }

    protected function generateNextQueueNumber(string $queueDate, ?Order $order = null): int
    {
        if ($order?->queue_number !== null) {
            return (int) $order->queue_number;
        }

        $maxQueueNumber = Order::query()
            ->whereDate('queue_date', $queueDate)
            ->max('queue_number');

        $lastIssued = DB::table('order_queue_counters')->where('queue_date', $queueDate)->value('last_number');

        return max((int) $maxQueueNumber, (int) $lastIssued) + 1;
    }

    protected function estimateReadyAt(int|string|null $serviceId, string $queuedAt, int|string|null $priorityLevel = null): Carbon
    {
        $service = $serviceId ? Service::query()->find($serviceId) : null;
        $priority = (int) ($priorityLevel ?? 0);
        $estimatedHours = (int) config('laundryaku.queue.regular_estimated_hours', 24);

        if ($service !== null) {
            $haystack = Str::lower($service->name.' '.$service->category);

            $estimatedHours = match (true) {
                Str::contains($haystack, ['express']) => (int) config('laundryaku.queue.express_estimated_hours', 6),
                Str::contains($haystack, ['setrika']) => (int) config('laundryaku.queue.ironing_estimated_hours', 8),
                Str::contains($haystack, ['sepatu', 'selimut', 'bed cover', 'bedcover']) => (int) config('laundryaku.queue.item_estimated_hours', 12),
                default => (int) config('laundryaku.queue.regular_estimated_hours', 24),
            };
        }

        if ($priority > 0) {
            $estimatedHours = max($estimatedHours - 2, 2);
        }

        return Carbon::parse($queuedAt)->addHours($estimatedHours);
    }

    protected function findLatestOrderByPhone(string $phone): ?Order
    {
        return $this->findOrdersByPhone($phone)->first();
    }

    protected function findOrdersByPhone(string $phone, int $limit = 5): Collection
    {
        if ($phone === '') {
            return collect();
        }

        return Order::query()
            ->with($this->orderStatusRelations())
            ->forCustomerPhone($phone)
            ->orderByRaw("CASE
                WHEN status IN ('pending', 'picked_up', 'washing', 'drying', 'ironing', 'ready') THEN 0
                WHEN status = 'completed' THEN 1
                WHEN status = 'cancelled' THEN 2
                ELSE 3
            END")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    protected function buildOrderStatusReply(Order $order): string
    {
        if ($order->status === 'pending_verification') {
            return $this->buildPendingVerificationReply($order);
        }

        $orderedAt = $order->queued_at ?? $order->created_at;
        $lines = [
            'DETAIL STATUS ORDER LAUNDRY',
            '- Order ID: '.$order->order_number,
            '- Nama Pelanggan: '.$order->customer_name,
            '- No. WhatsApp: '.$this->formatPhoneForDisplay($order->customer_phone),
        ];

        if ($order->service !== null) {
            $lines[] = '- Layanan: '.$order->service->name;
        }

        $lines[] = '- Status Saat Ini: '.Str::ucfirst($this->statusLabel($order->status));
        $lines = array_merge($lines, $this->buildMachineProgressLines($order));

        if ($order->queue_label !== null) {
            $lines[] = '- Nomor Antrean: '.$order->queue_label;
        }

        if ($order->queue_position !== null) {
            $lines[] = '- Posisi Antrean: '.$order->queue_position;

            $ahead = max($order->queue_position - 1, 0);
            if ($ahead > 0) {
                $lines[] = '- Order di depan Anda: '.$ahead;
            }
        }

        $lines[] = '- Waktu Order: '.$orderedAt?->format('d/m/Y H:i');

        if ($order->estimated_ready_at !== null) {
            $lines[] = '- Estimasi Selesai: '.$order->estimated_ready_at->format('d/m/Y H:i');
        }

        if ($order->payment_status !== null) {
            $lines[] = '- Status Pembayaran: '.$this->paymentStatusLabel($order->payment_status);
        }

        $lines[] = '- Ringkasan Status: '.$this->buildOperationalSummary($order);

        return implode("\n", $lines);
    }

    protected function buildPendingVerificationReply(Order $order): string
    {
        $orderedAt = $order->queued_at ?? $order->created_at;
        $lines = [
            'DETAIL STATUS ORDER LAUNDRY',
            '- Order ID: '.$order->order_number,
            '- Nama Pelanggan: '.$order->customer_name,
            '- No. WhatsApp: '.$this->formatPhoneForDisplay($order->customer_phone),
            '- Status Saat Ini: Sedang divalidasi admin',
        ];

        if ($order->service !== null) {
            $lines[] = '- Layanan: '.$order->service->name;
        }

        $lines[] = '- Waktu Order: '.$orderedAt?->format('d/m/Y H:i');
        $lines[] = '- Ringkasan Status: Data order ini belum selesai divalidasi petugas outlet. Silakan hubungi admin laundry jika status antrean belum tampil.';

        return implode("\n", $lines);
    }

    protected function buildOrderSelectionReply(Collection $orders, string $phone): string
    {
        $lines = [
            'RINGKASAN ORDER BERDASARKAN NOMOR WHATSAPP',
            '- Nomor WhatsApp: '.$this->formatPhoneForDisplay($phone),
            '- Jumlah Order Ditemukan: '.$orders->count(),
            '',
        ];

        foreach ($orders->values() as $index => $order) {
            $orderedAt = $order->queued_at ?? $order->created_at;
            $lines[] = ($index + 1).'. Order ID: '.$order->order_number;
            $lines[] = '   Layanan: '.($order->service?->name ?? '-');
            $lines[] = '   Status: '.Str::ucfirst($this->statusLabel($order->status));
            $lines[] = '   Tahap: '.$this->buildShortOperationalStage($order);
            $lines[] = '   Nomor Antrean: '.($order->queue_label ?? '-');
            $lines[] = '   Waktu Order: '.($orderedAt?->format('d/m/Y H:i') ?? '-');

            if ($order->payment_status !== null) {
                $lines[] = '   Pembayaran: '.$this->paymentStatusLabel($order->payment_status);
            }

            $lines[] = '';
        }

        $lines[] = $orders->count() === 1
            ? 'Silakan tekan tombol Order ID di WhatsApp untuk melihat detail status order.'
            : 'Silakan pilih salah satu Order ID di WhatsApp untuk melihat detail status order.';

        return trim(implode("\n", $lines));
    }

    protected function buildOrderSelectionInteractive(Collection $orders, string $phone): array
    {
        return [
            'type' => 'order_selection',
            'title' => 'Pilih Order',
            'body' => $orders->count() === 1
                ? 'Saya menemukan 1 order dari nomor '.$this->formatPhoneForDisplay($phone).'. Tekan tombol berikut untuk melihat detailnya.'
                : 'Saya menemukan '.$orders->count().' order dari nomor '.$this->formatPhoneForDisplay($phone).'. Pilih Order ID yang ingin dicek.',
            'items' => $orders
                ->values()
                ->map(fn (Order $order): array => [
                    'id' => 'ORDER_SELECT:'.$order->order_number,
                    'title' => $order->order_number,
                    'description' => trim(implode(' | ', array_filter([
                        $order->service?->name,
                        Str::ucfirst($this->statusLabel($order->status)),
                        $order->queue_label,
                    ]))),
                    'value' => $order->order_number,
                ])
                ->all(),
        ];
    }

    protected function formatOrderStatusData(Order $order): array
    {
        return [
            'order_number' => $order->order_number,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'customer_phone_display' => $this->formatPhoneForDisplay($order->customer_phone),
            'status' => $order->status,
            'status_label' => $this->statusLabel($order->status),
            'operational_stage' => $this->buildShortOperationalStage($order),
            'active_machine' => $this->formatActiveMachineData($order),
            'verification_status' => $order->verification_status,
            'verification_label' => $order->verification_label,
            'queue_label' => $order->queue_label,
            'queue_position' => $order->queue_position,
            'estimated_ready_at' => $order->estimated_ready_at?->toIso8601String(),
            'service_name' => $order->service?->name,
            'total_amount' => $order->total_amount,
            'payment_status' => $order->payment_status,
            'payment_status_label' => $this->paymentStatusLabel($order->payment_status),
            'source_channel' => $order->source_channel,
            'pickup_type' => $order->pickup_type,
            'pickup_type_label' => $this->pickupTypeLabel($order->pickup_type),
            'created_at' => $order->created_at?->toIso8601String(),
            'ordered_at' => ($order->queued_at ?? $order->created_at)?->toIso8601String(),
        ];
    }

    protected function orderStatusRelations(): array
    {
        return [
            'service',
            'activeMachineAssignment.machine',
            'latestMachineAssignment.machine',
        ];
    }

    protected function buildMachineProgressLines(Order $order): array
    {
        $activeAssignment = $this->activeAssignment($order);

        if ($activeAssignment !== null) {
            $machineName = $activeAssignment->machine?->name ?? 'mesin laundry';
            $processLabel = match ($activeAssignment->process_type) {
                OrderMachineAssignment::PROCESS_WASHING => 'Sedang dicuci',
                OrderMachineAssignment::PROCESS_DRYING => 'Sedang dikeringkan',
                default => 'Sedang diproses',
            };

            $lines = [
                '- Tahap Mesin: '.$processLabel.' di '.$machineName,
            ];

            if ($activeAssignment->estimated_finish_at !== null) {
                $lines[] = '- Estimasi Mesin Selesai: '.$activeAssignment->estimated_finish_at->format('d/m/Y H:i');
            }

            return $lines;
        }

        if ($order->status === 'washing') {
            return ['- Tahap Operasional: Proses cuci selesai dan menunggu masuk mesin pengering.'];
        }

        if ($order->status === 'drying') {
            return ['- Tahap Operasional: Proses pengeringan selesai dan menunggu tahap setrika.'];
        }

        if ($order->status === 'ironing') {
            return ['- Tahap Operasional: Laundry sedang atau akan disetrika oleh tim operasional.'];
        }

        if ($order->status === 'ready') {
            return ['- Tahap Operasional: Laundry sudah selesai dan siap diambil di outlet.'];
        }

        return [];
    }

    protected function buildOperationalSummary(Order $order): string
    {
        $activeAssignment = $this->activeAssignment($order);

        if ($activeAssignment !== null) {
            return match ($activeAssignment->process_type) {
                OrderMachineAssignment::PROCESS_WASHING => 'Laundry Anda sedang masuk proses cuci.',
                OrderMachineAssignment::PROCESS_DRYING => 'Laundry Anda sedang masuk proses pengeringan.',
                default => 'Laundry Anda sedang diproses oleh tim operasional.',
            };
        }

        return match ($order->status) {
            'pending', 'picked_up' => 'Order Anda sudah masuk sistem dan sedang menunggu giliran proses.',
            'washing' => 'Proses cuci selesai dan order sedang menunggu pengeringan.',
            'drying' => 'Proses pengeringan selesai dan order sedang menunggu setrika.',
            'ironing' => 'Laundry Anda sedang atau akan disetrika oleh tim operasional.',
            'ready' => 'Laundry Anda sudah siap diambil di outlet.',
            'completed' => 'Order Anda sudah selesai diproses. Jika belum diterima, silakan hubungi admin outlet.',
            default => 'Status order mengikuti pembaruan terbaru dari admin.',
        };
    }

    protected function buildShortOperationalStage(Order $order): string
    {
        $activeAssignment = $this->activeAssignment($order);

        if ($activeAssignment !== null) {
            $machineName = $activeAssignment->machine?->name ?? 'mesin';

            return match ($activeAssignment->process_type) {
                OrderMachineAssignment::PROCESS_WASHING => 'Sedang dicuci di '.$machineName,
                OrderMachineAssignment::PROCESS_DRYING => 'Sedang dikeringkan di '.$machineName,
                default => 'Sedang diproses di '.$machineName,
            };
        }

        return match ($order->status) {
            'pending' => 'Menunggu mulai cuci',
            'picked_up' => 'Siap masuk mesin cuci',
            'washing' => 'Menunggu pengeringan',
            'drying' => 'Menunggu setrika',
            'ironing' => 'Tahap setrika',
            'ready' => 'Siap diambil',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            default => 'Menunggu proses',
        };
    }

    protected function formatActiveMachineData(Order $order): ?array
    {
        $activeAssignment = $this->activeAssignment($order);

        if ($activeAssignment === null) {
            return null;
        }

        return [
            'machine_id' => $activeAssignment->machine_id,
            'machine_name' => $activeAssignment->machine?->name,
            'process_type' => $activeAssignment->process_type,
            'process_label' => $activeAssignment->process_label,
            'started_at' => $activeAssignment->started_at?->toIso8601String(),
            'estimated_finish_at' => $activeAssignment->estimated_finish_at?->toIso8601String(),
        ];
    }

    protected function activeAssignment(Order $order): ?OrderMachineAssignment
    {
        return $order->relationLoaded('activeMachineAssignment')
            ? $order->activeMachineAssignment
            : $order->activeMachineAssignment()->with('machine')->first();
    }

    protected function formatMultipleOrderStatusData(Collection $orders, string $phone): array
    {
        return [
            'customer_phone' => $phone,
            'customer_phone_display' => $this->formatPhoneForDisplay($phone),
            'order_count' => $orders->count(),
            'orders' => $orders
                ->map(fn (Order $order) => $this->formatOrderStatusData($order))
                ->values()
                ->all(),
        ];
    }

    protected function buildMissingOrderReply(?string $orderNumber = null): string
    {
        if ($orderNumber !== null) {
            return 'Order ID '.strtoupper($orderNumber).' belum ditemukan. Silakan cek kembali Order ID tersebut atau kirim nomor WhatsApp yang dipakai saat pendataan order di outlet.';
        }

        return 'Data order belum saya temukan. Silakan kirim Order ID atau nomor WhatsApp yang dipakai saat pendataan order di outlet, misalnya `0812xxxxxxx` atau `62812xxxxxxx`.';
    }

    protected function buildQueueSnapshotReply(): string
    {
        $snapshot = $this->getQueueSnapshot();

        return implode("\n", [
            'RINGKASAN ANTREAN LAUNDRYAKU',
            '- Menunggu Diproses: '.$snapshot['waiting'],
            '- Sedang Diproses: '.$snapshot['processing'],
        ]);
    }

    protected function buildQueueLookupPrompt(): string
    {
        return 'Siap, saya bantu cek antreannya. Kirim Order ID Anda dari nomor WhatsApp yang tercatat pada order. Jika tidak punya Order ID, kirim nomor WhatsApp Anda sendiri. Untuk nomor yang berbeda, silakan hubungi kasir.';
    }

    protected function hasQueueIntent(string $normalized): bool
    {
        return Str::contains($normalized, [
            'antrian',
            'antrean',
            'queue',
            'status order',
            'status laundry',
            'cek status',
            'cek order',
            'progres',
            'progress',
            'siap diambil',
            'sudah selesai',
            'nomor order',
            'order id',
        ]);
    }

    protected function isGeneralQueueSnapshotRequest(string $normalized): bool
    {
        return Str::contains($normalized, [
            'antrian sekarang',
            'antrean sekarang',
            'antrian hari ini',
            'antrean hari ini',
            'berapa antrian',
            'kondisi antrian',
            'queue sekarang',
        ]);
    }

    protected function extractOrderNumber(string $message): ?string
    {
        if (preg_match('/\bORD-(?:\d{14}-[A-Z0-9]{4}|[A-Z0-9]{6})\b/i', $message, $matches) === 1) {
            return strtoupper($matches[0]);
        }

        return null;
    }

    protected function extractPhoneFromMessage(string $message): ?string
    {
        if (preg_match('/(?:\+?62|0)8(?:[\s\-]*\d){7,13}/', $message, $matches) === 1) {
            return preg_replace('/\D+/', '', $matches[0]);
        }

        if (preg_match('/(?<!\d)8(?:[\s\-]*\d){7,13}(?!\d)/', $message, $matches) === 1) {
            return preg_replace('/\D+/', '', $matches[0]);
        }

        return null;
    }

    protected function normalizeChatText(string $message): string
    {
        return Str::of($message)
            ->lower()
            ->ascii()
            ->replaceMatches('/[^a-z0-9\s]/', ' ')
            ->squish()
            ->toString();
    }

    protected function isLookupValueOnly(string $normalized, ?string $orderNumber, ?string $phoneFromMessage): bool
    {
        if ($orderNumber !== null && strtoupper($normalized) === strtoupper($orderNumber)) {
            return true;
        }

        if ($phoneFromMessage === null) {
            return false;
        }

        $digits = preg_replace('/\D+/', '', $normalized) ?? '';

        return $digits !== '' && $this->normalizePhone($digits) === $this->normalizePhone($phoneFromMessage);
    }

    protected function resolveNextStatus(Order $order): ?string
    {
        return match ($order->status) {
            'pending' => 'picked_up',
            'picked_up' => 'washing',
            'washing' => 'drying',
            'drying' => 'ironing',
            'ironing' => 'ready',
            'ready' => 'completed',
            default => null,
        };
    }

    protected function statusLabel(string $status): string
    {
        return match ($status) {
            'pending_verification' => 'sedang divalidasi admin',
            'pending' => 'sudah masuk antrean dan menunggu diproses',
            'picked_up' => 'sudah diterima dan menunggu masuk proses cuci',
            'washing' => 'sedang dicuci',
            'drying' => 'sedang dikeringkan',
            'ironing' => 'sedang disetrika',
            'ready' => 'sudah siap diambil',
            'completed' => 'sudah selesai',
            'cancelled' => 'dibatalkan',
            default => $status,
        };
    }

    protected function paymentStatusLabel(?string $paymentStatus): string
    {
        return match ($paymentStatus) {
            Order::PAYMENT_PAID => 'Lunas',
            Order::PAYMENT_CANCELLED => 'Dibatalkan',
            default => 'Belum Bayar',
        };
    }

    protected function pickupTypeLabel(?string $pickupType): string
    {
        return match ($pickupType) {
            'pickup_and_delivery' => 'Jemput + Antar',
            'delivery' => 'Antar',
            'dropoff' => 'Datang Sendiri',
            default => 'Datang Langsung',
        };
    }
}
