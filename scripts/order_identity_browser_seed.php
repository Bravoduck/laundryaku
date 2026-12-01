<?php

require __DIR__.'/../backend-laravel/vendor/autoload.php';
$app = require __DIR__.'/../backend-laravel/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (config('database.default') !== 'sqlite' || ! str_contains(config('database.connections.sqlite.database'), 'order-identity-20261008')) {
    throw new RuntimeException('Seed hanya boleh dijalankan pada database SQLite QA Order ID.');
}

use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Services\WhatsAppInboxService;

foreach (['owner', 'staff'] as $role) {
    User::query()->firstOrCreate(['email' => $role.'@order-identity.test'], [
        'name' => ucfirst($role).' QA', 'role' => $role, 'password' => 'password',
    ]);
}
$service = Service::query()->firstOrCreate(['name' => 'Cuci Kering Kiloan QA'], ['price_per_kg' => 8000, 'category' => 'kiloan', 'is_active' => true]);
foreach (['ORD-QA0123' => ['Alya QA', 'ready', 1], 'ORD-QA0456' => ['Sari QA', 'completed', 123]] as $number => [$name, $status, $queue]) {
    Order::query()->firstOrCreate(['order_number' => $number], [
        'customer_name' => $name, 'customer_phone' => '6281234567890', 'service_id' => $service->id,
        'weight_kg' => 1, 'subtotal' => 8000, 'total_amount' => 8000, 'status' => $status,
        'queue_date' => '2026-10-08', 'queue_number' => $queue, 'queued_at' => '2026-10-08 09:00:00',
        'source_channel' => 'admin_panel', 'verification_status' => 'verified',
    ]);
}
app(WhatsAppInboxService::class)->open('6281234567890', 'Kontak QA Order ID');
echo "Database QA Order ID siap.\n";
