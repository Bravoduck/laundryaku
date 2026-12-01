<?php

use App\Http\Controllers\Api\ChatbotController;
use App\Http\Controllers\Api\KnowledgeBaseController;
use App\Http\Controllers\Api\LaundrySummaryController;
use App\Http\Controllers\Api\OrderQueueStatusController;
use Illuminate\Support\Facades\Route;

Route::middleware([\App\Http\Middleware\RequireBridgeToken::class, 'throttle:300,1'])->group(function (): void {
Route::get('/knowledge-base', [KnowledgeBaseController::class, 'index']);
Route::get('/knowledge-base/sync-status', [KnowledgeBaseController::class, 'syncStatus']);
Route::get('/laundry/summary', [LaundrySummaryController::class, 'index']);
Route::match(['get', 'post'], '/orders/queue-status', [OrderQueueStatusController::class, 'show']);
Route::post('/chatbot/reply', [ChatbotController::class, 'reply']);
Route::post('/whatsapp/inbox/events', [\App\Http\Controllers\Api\WhatsAppInboxController::class, 'event']);
Route::get('/whatsapp/inbox/automation', [\App\Http\Controllers\Api\WhatsAppInboxController::class, 'automation']);
Route::post('/whatsapp/inbox/automation/send', [\App\Http\Controllers\Api\WhatsAppInboxController::class, 'sendAutomation']);
});
