<?php

namespace App\Filament\Pages;

use App\Services\KnowledgeBaseSyncService;
use App\Services\LaundryChatbotService;
use Filament\Pages\Page;

class ChatbotLab extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';
    protected static ?string $navigationGroup = 'Chatbot';
    protected static ?string $title = 'Uji Chatbot';
    protected static ?int $navigationSort = 2;
    protected static string $view = 'filament.pages.chatbot-lab';

    public string $message = '';
    public ?array $result = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasStaffPermission('chatbot.test') ?? false;
    }

    public function simulate(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['message' => ['required', 'string', 'max:2000']]);
        $this->result = app(LaundryChatbotService::class)->getReply($this->message, ['channel' => 'admin-lab', 'debug' => true]);
    }

    protected function getViewData(): array
    {
        return ['sync' => app(KnowledgeBaseSyncService::class)->getLastSyncStatus()];
    }
}
