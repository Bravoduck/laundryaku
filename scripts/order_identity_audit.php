<?php

// Read-only audit; no customer data or credentials are included in the output.
require __DIR__.'/../backend-laravel/vendor/autoload.php';
$app = require __DIR__.'/../backend-laravel/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$invalidIds = 0;
DB::table('orders')->select(['id', 'order_number'])->chunkById(500, function ($orders) use (&$invalidIds): void {
    foreach ($orders as $order) {
        if (! is_string($order->order_number) || preg_match('/^ORD-[A-Z0-9]{6}$/', $order->order_number) !== 1) {
            $invalidIds++;
        }
    }
});
$duplicates = DB::query()->fromSub(
    DB::table('orders')->select('order_number')->groupBy('order_number')->havingRaw('COUNT(*) > 1'),
    'duplicates',
)->count();
$indexes = collect(Schema::getIndexes('orders'));
$sample = Order::query()->orderBy('id')->first();
$orphans = [];
foreach (['order_items' => 'order_id', 'order_additional_fees' => 'order_id', 'order_machine_assignments' => 'order_id', 'payment_status_audits' => 'order_id', 'machines' => 'current_order_id'] as $table => $column) {
    if (Schema::hasTable($table)) {
        $orphans[$table] = DB::table($table)->leftJoin('orders', $table.'.'.$column, '=', 'orders.id')
            ->whereNotNull($table.'.'.$column)->whereNull('orders.id')->count();
    }
}

echo json_encode([
    'database_driver' => DB::connection()->getDriverName(),
    'orders_count' => Order::query()->count(),
    'invalid_order_ids' => $invalidIds,
    'duplicate_order_ids' => $duplicates,
    'unique_order_id_index' => $indexes->contains(fn (array $index): bool => $index['unique'] && $index['columns'] === ['order_number']),
    'customer_lookup_index' => $indexes->contains('name', 'orders_customer_lookup_idx'),
    'sample_order_url' => $sample ? OrderResource::getUrl('edit', ['record' => $sample], panel: 'admin') : null,
    'order_id_binding_matches_primary_key' => $sample ? OrderResource::resolveRecordRouteBinding($sample->order_number)?->getKey() === $sample->getKey() : null,
    'numeric_url_binding_rejected' => $sample ? OrderResource::resolveRecordRouteBinding($sample->getKey()) === null : null,
    'orphan_order_relations' => $orphans,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
