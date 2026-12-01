<?php
require __DIR__.'/whatsapp_inbox_qa_seed.php';
$conversation = App\Models\WhatsAppConversation::where('phone', '6281234567890')->firstOrFail();
$conversation->messages()->oldest('id')->first()->update(['body' => 'referensi-arsip-unik: nota pelanggan Januari']);
$rows = [];
for ($i = 0; $i < 1050; $i++) {
    $rows[] = ['conversation_id' => $conversation->id, 'provider_id' => 'QA-ARCHIVE-'.$i, 'direction' => 'inbound',
        'source' => 'customer', 'kind' => 'text', 'body' => 'Catatan laundry '.$i, 'status' => 'received',
        'sent_at' => now()->subDays(5)->addSeconds($i), 'created_at' => now(), 'updated_at' => now()];
}
Illuminate\Support\Facades\DB::table('whatsapp_messages')->insert($rows);
$fixtures = __DIR__.'/../.codex-backups/whatsapp-interactions-20261009/fixtures';
$definitions = [
    ['image', '11111111-1111-4111-a111-111111111111', 'photo.jpg', 'image/jpeg', 'Kondisi pakaian sebelum dicuci.'],
    ['audio', '22222222-2222-4222-a222-222222222222', 'voice.ogg', 'audio/ogg', 'Pesan suara'],
    ['video', '33333333-3333-4333-a333-333333333333', 'video.mp4', 'video/mp4', 'Video'],
    ['document', '44444444-4444-4444-a444-444444444444', 'nota.pdf', 'application/pdf', ''],
];
foreach ($definitions as $index => [$kind,$id,$name,$mime,$body]) {
    $conversation->messages()->create(['direction'=>'inbound','source'=>'customer','provider_id'=>'MEDIA-QA-'.$index,
        'kind'=>$kind,'body'=>$body,'status'=>'received','sent_at'=>now()->subSeconds(90-$index*5),
        'media'=>['id'=>$id,'kind'=>$kind,'name'=>$name,'mime'=>$mime,'state'=>'ready','size'=>filesize($fixtures.'/'.$name),
            'voice'=>$kind==='audio','duration'=>$kind==='audio'?2:null,'quality'=>in_array($kind,['image','video'])?'original':null,
            'waveform'=>$kind==='audio'?[10,18,28,40,60,78,90,94,80,60,42,24,14,20,40,60,74,84,94,80,64,44,20,10]:[]]]);
}
app(App\Services\WhatsAppInboxService::class)->ingest(['type'=>'message','phone'=>$conversation->phone,'provider_id'=>'QA-LATEST',
    'direction'=>'inbound','body'=>'Halo, apakah cucian saya sudah siap diambil sore ini?']);
echo "Interaction fixtures ready. Isolated archive and media only.\n";
