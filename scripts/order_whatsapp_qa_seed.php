<?php

require __DIR__.'/../backend-laravel/vendor/autoload.php';
$app = require __DIR__.'/../backend-laravel/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (config('database.default') !== 'sqlite' || ! str_contains(config('database.connections.sqlite.database'), 'order-whatsapp-navigation-qa')) {
    throw new RuntimeException('Seed hanya boleh dijalankan pada database SQLite QA navigasi WhatsApp.');
}

foreach (['owner', 'staff'] as $role) {
    App\Models\User::query()->firstOrCreate(['email' => $role.'@order-whatsapp.test'], [
        'name' => ucfirst($role).' QA', 'role' => $role, 'password' => 'password',
    ]);
}
foreach (['ORD-WA0001' => ['Anak QA', '081234567890'], 'ORD-WA0002' => ['Ibu QA', '+6281234567890'],
    'ORD-WA0003' => ['Kontak Baru QA', '081234567899']] as $number => [$name, $phone]) {
    App\Models\Order::query()->firstOrCreate(['order_number' => $number], [
        'customer_name' => $name, 'customer_phone' => $phone, 'status' => 'ready',
        'queue_date' => '2026-10-08', 'queue_number' => (int) substr($number, -1), 'queued_at' => '2026-10-08 09:00:00',
    ]);
}
$conversation = app(App\Services\WhatsAppInboxService::class)->open('081234567890', 'Kontak Keluarga QA');
$conversation->messages()->firstOrCreate(['provider_id' => 'WA-NAV-HISTORY'], ['direction' => 'inbound',
    'source' => 'customer', 'body' => 'Riwayat pelanggan terpilih', 'status' => 'received', 'sent_at' => now()]);
echo "Data QA navigasi WhatsApp siap.\n";
