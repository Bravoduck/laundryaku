<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LaundryChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatbotController extends Controller
{
    public function __construct(
        protected LaundryChatbotService $chatbotService,
    ) {}

    public function reply(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'sender' => ['nullable', 'string', 'max:255'],
            'channel' => ['nullable', 'string', 'max:50'],
            'debug' => ['nullable', 'boolean'],
        ]);

        $payload = $this->chatbotService->getReply(
            $validated['message'],
            [
                'sender' => $validated['sender'] ?? null,
                'channel' => $validated['channel'] ?? 'api',
                'debug' => false,
            ],
        );

        return response()->json($payload);
    }

    public function debug(Request $request): JsonResponse
    {
        abort_unless($request->user()?->isOwner(), 403);
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'sender' => ['nullable', 'string', 'max:255'],
            'channel' => ['nullable', 'string', 'max:50'],
        ]);

        $payload = $this->chatbotService->getReply(
            $validated['message'],
            [
                'sender' => $validated['sender'] ?? null,
                'channel' => $validated['channel'] ?? 'api-debug',
                'debug' => true,
            ],
        );

        return response()->json($payload);
    }
}
