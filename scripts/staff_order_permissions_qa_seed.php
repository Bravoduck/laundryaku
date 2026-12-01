<?php

require __DIR__.'/../backend-laravel/vendor/autoload.php';
$app = require __DIR__.'/../backend-laravel/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (config('database.default') !== 'sqlite' || ! str_contains(config('database.connections.sqlite.database'), 'staff-order-permissions-20261009')) {
    throw new RuntimeException('Seed hanya untuk SQLite QA izin staff.');
}

use App\Models\Machine;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Services\PaymentStatusService;
use Illuminate\Support\Facades\DB;

if (in_array('--reset', $argv, true)) {
    DB::table('machines')->where('name', 'like', 'Mesin QA %')->update(['current_order_id' => null, 'status' => 'available', 'estimated_finish_time' => null]);
    DB::table('orders')->whereIn('order_number', ['ORD-SP0001', 'ORD-SP0002', 'ORD-SP0003', 'ORD-SP0004'])->delete();
}

foreach (['owner', 'staff', 'cashier'] as $role) {
    $users[$role] = User::firstOrCreate(['email' => $role.'@staff-permissions.test'], [
        'name' => ucfirst($role).' QA', 'role' => $role === 'owner' ? 'owner' : 'staff', 'password' => 'qa-password',
    ]);
    $users[$role]->forceFill(['can_record_payments' => $role === 'cashier'])->save();
}
$service = Service::firstOrCreate(['name' => 'Cuci Kering Kiloan'], ['price_per_kg' => 8000, 'price_per_item' => 0, 'category' => 'kiloan', 'is_active' => true]);
$iron = Service::firstOrCreate(['name' => 'Setrika Saja'], ['price_per_kg' => 5000, 'price_per_item' => 0, 'category' => 'setrika', 'is_active' => true]);
foreach (['ORD-SP0001' => ['Alya', 'pending'], 'ORD-SP0002' => ['Benny', 'ready'], 'ORD-SP0003' => ['Zahra', 'completed'], 'ORD-SP0004' => ['Raka', 'pending']] as $number => [$name, $status]) {
    $selectedService = $number === 'ORD-SP0004' ? $iron : $service;
    $order = Order::firstOrCreate(['order_number' => $number], [
        'customer_name' => $name, 'customer_phone' => '6281234567890', 'customer_address' => 'Jl. Melati No. 12',
        'service_id' => $selectedService->id, 'weight_kg' => 2, 'item_quantity' => 0,
        'service_price_per_kg' => $selectedService->price_per_kg, 'service_price_per_item' => 0,
        'subtotal' => 2 * $selectedService->price_per_kg, 'total_amount' => 2 * $selectedService->price_per_kg,
        'status' => $status, 'queue_date' => now()->toDateString(), 'queue_number' => (int) substr($number, -1),
        'queued_at' => now(), 'estimated_ready_at' => now()->addDays(2), 'notes' => 'Pisahkan pakaian putih. Periksa noda pada kerah.',
    ]);
    if ($status === 'completed' && $order->payment_status !== 'paid') {
        app(PaymentStatusService::class)->markPaid($order, $users['owner'], 'Cash');
    }
}
foreach (['cuci', 'pengering'] as $type) {
    Machine::firstOrCreate(['name' => 'Mesin QA '.$type], ['type' => $type, 'capacity_kg' => 10, 'is_active' => true, 'status' => 'available']);
}
echo "Fixture QA izin staff siap.\n";
