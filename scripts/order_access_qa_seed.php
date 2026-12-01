<?php

require __DIR__.'/../backend-laravel/vendor/autoload.php';
$app = require __DIR__.'/../backend-laravel/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (config('database.default') !== 'sqlite' || ! str_contains(config('database.connections.sqlite.database'), 'order-role-access-20261009')) {
    throw new RuntimeException('Seed hanya boleh dijalankan pada database SQLite QA akses order.');
}

use App\Models\Machine;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Services\LaundryMachineWorkflowService;
use App\Services\PaymentStatusService;
use App\Services\WhatsAppInboxService;

foreach (['owner', 'staff'] as $role) {
    $users[$role] = User::firstOrCreate(['email' => $role.'@order-access.test'], [
        'name' => ucfirst($role).' QA', 'role' => $role, 'password' => 'qa-password',
    ]);
}
$service = Service::firstOrCreate(['name' => 'Cuci Kering Kiloan'], ['price_per_kg' => 8000, 'category' => 'kiloan', 'is_active' => true]);
foreach (['ORD-QA0001' => ['Benny', 'completed'], 'ORD-QA0002' => ['Zahra', 'ready'], 'ORD-QA0003' => ['Alya', 'pending'], 'ORD-QA0004' => ['Raka', 'pending']] as $number => [$name, $status]) {
    $order = Order::firstOrCreate(['order_number' => $number], [
        'customer_name' => $name, 'customer_phone' => '6281234567890', 'customer_address' => 'Alamat pelanggan untuk pengujian',
        'service_id' => $service->id, 'weight_kg' => 2, 'subtotal' => 16000, 'total_amount' => 16000, 'status' => $status,
        'queue_date' => now()->toDateString(), 'queue_number' => (int) substr($number, -1), 'queued_at' => now()->subMinutes(15),
        'notes' => 'Pisahkan pakaian putih. Data khusus pengujian.',
    ]);
    if ($status !== 'pending' && $order->payment_status !== 'paid') {
        app(PaymentStatusService::class)->markPaid($order, $users['owner'], 'Cash');
    }
    if ($number === 'ORD-QA0004' && $order->status === 'pending') {
        $machine = Machine::firstOrCreate(['name' => 'Mesin Cuci QA'], ['type' => 'cuci', 'capacity_kg' => 10, 'status' => 'available', 'is_active' => true]);
        app(LaundryMachineWorkflowService::class)->startWashing($order, $machine, 30);
    }
}
app(WhatsAppInboxService::class)->open('6281234567890', 'Pelanggan QA');
echo "Database QA akses order siap.\n";
