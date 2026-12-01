<?php

namespace App\Http\Controllers;

use App\Services\LaundryChatbotService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppController extends Controller
{
    public function __construct(
        protected LaundryChatbotService $chatbotService,
    ) {}

    public function webhook(Request $request)
    {
        $data = $request->all();
        Log::info('Webhook WhatsApp diterima', $data);

        $from = $this->extractSender($data);
        $message = $this->extractMessage($data);

        if ($from !== '' && $message !== '') {
            $reply = $this->chatbotService->getReply($message, [
                'sender' => $from,
                'channel' => 'whatsapp-webhook',
            ]);

            $this->sendReply($from, $reply['answer']);
        }

        return response()->json(['status' => 'success'], 200);
    }

    private function sendReply(string $to, string $text): void
    {
        $apiKey = config('laundryaku.evolution.api_key');
        $instanceName = config('laundryaku.evolution.instance_name');
        $evolutionUrl = rtrim((string) config('laundryaku.evolution.url'), '/');

        if ($apiKey === null || $apiKey === '') {
            Log::warning('EVOLUTION_API_KEY belum diisi. Balasan WhatsApp tidak dikirim.');

            return;
        }

        $number = preg_replace('/@.+$/', '', $to) ?: $to;

        Http::withHeaders([
            'apikey' => $apiKey,
        ])->post("{$evolutionUrl}/message/sendText/{$instanceName}", [
            'number' => $number,
            'text' => $text,
        ]);
    }

    private function extractSender(array $data): string
    {
        return (string) (
            data_get($data, 'key.remoteJid')
            ?? data_get($data, 'message.key.remoteJid')
            ?? data_get($data, 'data.key.remoteJid')
            ?? data_get($data, 'from')
            ?? ''
        );
    }

    private function extractMessage(array $data): string
    {
        return trim((string) (
            data_get($data, 'message.conversation')
            ?? data_get($data, 'message.extendedTextMessage.text')
            ?? data_get($data, 'message.text')
            ?? data_get($data, 'data.message.conversation')
            ?? data_get($data, 'text')
            ?? ''
        ));
    }
}
