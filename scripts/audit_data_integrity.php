<?php

// Read-only checks against the configured local database; no customer details are printed.
require __DIR__.'/../backend-laravel/vendor/autoload.php';
$app = require __DIR__.'/../backend-laravel/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Machine;
use App\Models\Order;
use App\Models\OrderMachineAssignment;
use App\Models\Promo;
use App\Models\Service;

$active = OrderMachineAssignment::query()->where('status', 'active');
$checks = [
    'invalid_service_prices' => Service::query()->where('price_per_kg', '<', 0)->orWhere('price_per_item', '<', 0)->count(),
    'invalid_promo_discounts' => Promo::query()->where('discount_percent', '<', 0)->orWhere('discount_percent', '>', 100)->count(),
    'invalid_promo_dates' => Promo::query()->whereColumn('end_date', '<', 'start_date')->count(),
    'negative_order_totals' => Order::query()->where('total_amount', '<', 0)->count(),
    'duplicate_active_order_assignments' => (clone $active)->select('order_id')->groupBy('order_id')->havingRaw('COUNT(*) > 1')->get()->count(),
    'duplicate_active_machine_assignments' => (clone $active)->select('machine_id')->groupBy('machine_id')->havingRaw('COUNT(*) > 1')->get()->count(),
    'processing_machines_with_order_without_assignment' => Machine::query()->whereIn('status', ['washing', 'drying'])->whereNotNull('current_order_id')->whereDoesntHave('activeAssignment')->count(),
    'unoccupied_machines_with_assignment' => Machine::query()->whereNotIn('status', ['washing', 'drying'])->whereHas('activeAssignment')->count(),
    'assignment_state_mismatches' => (clone $active)->with(['order', 'machine'])->get()->filter(fn ($assignment) => ! $assignment->order || ! $assignment->machine
        || $assignment->order->status !== $assignment->process_type
        || $assignment->machine->status !== $assignment->process_type
        || $assignment->machine->current_order_id !== $assignment->order_id)->count(),
];
$document = ['kind' => 'read_only_local_database_integrity', 'checks' => $checks, 'all_passed' => array_sum($checks) === 0,
    'manual_processing_without_order' => Machine::query()->whereIn('status', ['washing', 'drying'])->whereNull('current_order_id')->whereDoesntHave('activeAssignment')->count()];
echo json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
file_put_contents(__DIR__.'/../docs/verification/data-integrity-20261003.json', json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
exit($document['all_passed'] ? 0 : 1);
