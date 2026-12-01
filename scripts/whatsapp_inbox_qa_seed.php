<?php

// Run only on the isolated SQLite database created for this feature's browser QA.
require __DIR__.'/../backend-laravel/vendor/autoload.php';
$app = require __DIR__.'/../backend-laravel/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || ! str_contains(config('database.connections.sqlite.database'), 'whatsapp-inbox-20261007')) {
    throw new RuntimeException('This seed is restricted to the isolated WhatsApp inbox QA database.');
}
$owner = App\Models\User::query()->firstOrCreate(['email' => 'admin@laundryaku.test'], [
    'name' => 'Owner Laundryaku', 'role' => 'owner', 'password' => Illuminate\Support\Facades\Hash::make('password'),
]);
$staff = App\Models\User::query()->firstOrCreate(['email' => 'staff@laundryaku.test'], [
    'name' => 'Staff Laundryaku', 'role' => 'staff', 'password' => Illuminate\Support\Facades\Hash::make('password'),
]);
$service = App\Models\Service::query()->firstOrCreate(['name' => 'Cuci & Setrika Reguler'], ['price_per_kg' => 8000, 'category' => 'kiloan', 'is_active' => true]);
$inbox = app(App\Services\WhatsAppInboxService::class);
Illuminate\Support\Facades\DB::table('whatsapp_messages')->delete();
Illuminate\Support\Facades\DB::table('whatsapp_conversations')->delete();
$names = ['Alya Putri', 'Bima Pratama', 'Citra Maharani', 'Dimas Saputra', 'Eva Lestari', 'Farhan Akbar'];
foreach ($names as $index => $name) {
    $phone = '62812345678'.str_pad((string) (90 + $index), 2, '0', STR_PAD_LEFT);
    $time = now()->subMinutes(7 + $index * 24);
    $conversation = $inbox->open($phone, $index === 0 ? 'Keluarga Bu Sari' : ($index === 1 ? null : $name));
    $texts = [
        ['inbound', 'customer', 'Halo, selamat pagi. Saya mau menanyakan cucian saya.'],
        ['outbound', 'bot', 'Halo '.$name.'! Selamat datang di Laundryaku. Kirim nomor order untuk mengecek status cucian Anda.'],
        ['inbound', 'customer', 'Nomor order saya ORD-QA100'.$index.'. Apakah sudah bisa diambil hari ini?'],
        ['outbound', 'bot', 'Order ORD-QA100'.$index.' sudah siap diambil di outlet. Terima kasih sudah menunggu.'],
        ['inbound', 'customer', $index === 0 ? 'Baik, terima kasih. Saya ambil sekitar pukul 16.00 ya 😊' : ['Apakah outlet masih buka sore ini?', 'Boleh sekalian tambah layanan setrika?', 'Terima kasih, saya segera ke outlet.', 'Bisa dibantu cek status order saya?', 'Baik, saya tunggu kabarnya.'][$index - 1]],
    ];
    foreach ($texts as $offset => [$direction, $source, $text]) {
        $inbox->ingest(['type' => 'message', 'phone' => $phone, 'provider_id' => 'QA-'.$index.'-'.$offset,
            'name' => $name, 'direction' => $direction, 'source' => $source, 'body' => $text,
            'timestamp' => $time->copy()->addMinutes($offset)->timestamp]);
    }
    if ($index > 1) $inbox->markRead($conversation, $conversation->messages()->max('id'));
    if ($index === 2) $inbox->claim($conversation, $staff);
    if ($index === 5) $conversation->update(['is_closed' => true]);
    App\Models\Order::query()->firstOrCreate(['order_number' => 'ORD-QA100'.$index], [
        'customer_name' => $name, 'customer_phone' => $phone, 'service_id' => $service->id, 'weight_kg' => 5,
        'subtotal' => 40000, 'total_amount' => 40000, 'status' => $index === 0 ? 'ready' : 'washing',
        'source_channel' => 'admin', 'verification_status' => 'verified', 'queued_at' => now(),
    ]);
}

App\Models\Order::query()->firstOrCreate(['order_number' => 'ORD-QA-FAMILY'], [
    'customer_name' => 'Sari Wulandari', 'customer_phone' => '081234567890', 'service_id' => $service->id,
    'weight_kg' => 2, 'subtotal' => 16000, 'total_amount' => 16000, 'status' => 'washing',
    'source_channel' => 'admin', 'verification_status' => 'verified', 'queued_at' => now(),
]);
echo "Isolated conversations ready. No business records changed.\n";
