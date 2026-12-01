<?php

use App\Http\Controllers\Api\ChatbotController;
use App\Http\Controllers\WhatsAppController;
use App\Http\Controllers\WhatsAppMediaController;
use App\Http\Middleware\RequireBridgeToken;
use App\Services\CosineSimilarityService;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/test-cosine', function (CosineSimilarityService $service) {
    abort_unless(auth()->user()?->isOwner(), 403);
    $result = $service->getBestAnswer('berapa harga laundry per kilo?');

    return response()->json($result);
})->middleware('auth');

Route::match(['get', 'post'], '/whatsapp/webhook', [WhatsAppController::class, 'webhook'])->middleware(RequireBridgeToken::class);

Route::post('/api/chatbot/debug', [ChatbotController::class, 'debug'])->middleware('auth');

Route::redirect('/knowledge-base', '/api/knowledge-base');

Route::middleware('auth')->prefix('admin/whatsapp')->group(function (): void {
    Route::get('/avatar/{conversation}', [WhatsAppMediaController::class, 'avatar'])->name('whatsapp.avatar');
    Route::get('/media/{message}', [WhatsAppMediaController::class, 'show'])->name('whatsapp.media');
});
