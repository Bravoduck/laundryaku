<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WhatsAppInboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WhatsAppInboxController extends Controller
{
    public function event(Request $request, WhatsAppInboxService $inbox): JsonResponse
    {
        if (! config('laundryaku.whatsapp_inbox.enabled')) {
            return response()->json(['enabled' => false, 'should_reply' => true]);
        }
        $event = $request->validate([
            'type' => ['required', Rule::in(['message', 'receipt', 'reaction', 'pin', 'delete'])],
            'phone' => ['required', 'string', 'max:30'],
            'provider_id' => ['required', 'string', 'max:150'],
            'name' => ['nullable', 'string', 'max:255'],
            'direction' => ['required_if:type,message', Rule::in(['inbound', 'outbound'])],
            'body' => ['required_if:type,message', 'string', 'max:10000'],
            'source' => ['nullable', Rule::in(['customer', 'bot', 'system', 'device'])],
            'kind' => ['nullable', Rule::in(['text', 'image', 'audio', 'video', 'document', 'sticker', 'other'])],
            'status' => ['required_if:type,receipt', Rule::in(['sent', 'delivered', 'read'])],
            'timestamp' => ['nullable', 'integer', 'min:0', 'max:4102444800'],
            'provider_key' => ['nullable', 'array'],
            'provider_key.id' => ['nullable', 'string', 'max:150'],
            'provider_key.remoteJid' => ['nullable', 'string', 'max:100'],
            'provider_key.fromMe' => ['nullable', 'boolean'],
            'provider_key.remoteJidAlt' => ['nullable', 'string', 'max:100'],
            'provider_key.participant' => ['nullable', 'string', 'max:100'],
            'quoted' => ['nullable', 'array:provider_id,body,name,kind'],
            'quoted.provider_id' => ['required_with:quoted', 'string', 'max:150'],
            'quoted.body' => ['nullable', 'string', 'max:1000'],
            'quoted.name' => ['nullable', 'string', 'max:100'],
            'quoted.kind' => ['nullable', 'string', 'max:15'],
            'is_forwarded' => ['nullable', 'boolean'],
            'actor' => ['required_if:type,reaction', Rule::in(['outlet', 'customer'])],
            'emoji' => ['present_if:type,reaction', 'nullable', 'string', 'max:16'],
            'reaction_at' => ['required_if:type,reaction', 'integer', 'min:0', 'max:4102444800000'],
            'pinned' => ['required_if:type,pin', 'boolean'],
            'media' => ['nullable', 'array:id,kind,mime,name,size,voice,state,quality,duration,waveform,error,gif,animated'],
            'media.id' => ['required_with:media', 'uuid'],
            'media.kind' => ['required_with:media', Rule::in(['image', 'video', 'audio', 'document', 'sticker'])],
            'media.mime' => ['required_with:media', 'string', 'max:100', 'regex:~^[a-z0-9.+-]+/[a-z0-9.+-]+$~i'],
            'media.name' => ['required_with:media', 'string', 'max:200', 'not_regex:~[\x00-\x1f\x7f/\\\\]~'],
            'media.gif' => ['nullable', 'boolean'],
            'media.animated' => ['nullable', 'boolean'],
            'media.size' => ['nullable', 'integer', 'min:0', 'max:67108864'],
            'media.voice' => ['nullable', 'boolean'],
            'media.state' => ['required_with:media', Rule::in(['pending', 'ready', 'unavailable'])],
            'media.quality' => ['nullable', Rule::in(['original'])],
            'media.duration' => ['nullable', 'numeric', 'min:0', 'max:86400'],
            'media.waveform' => ['nullable', 'array', 'max:64'],
            'media.waveform.*' => ['integer', 'min:0', 'max:100'],
            'media.error' => ['nullable', 'string', 'max:200'],
        ]);
        if ($event['type'] === 'reaction') {
            $event['emoji'] = $event['emoji'] ?? '';
        }

        return response()->json(['enabled' => true, ...$inbox->ingest($event)]);
    }

    public function automation(Request $request, WhatsAppInboxService $inbox): JsonResponse
    {
        $validated = $request->validate(['phone' => ['required', 'string', 'max:30'],
            'message_id' => ['nullable', 'integer', 'min:1'], 'automation_version' => ['nullable', 'integer', 'min:0']]);

        return response()->json(['should_reply' => ! config('laundryaku.whatsapp_inbox.enabled') || $inbox->shouldReply(
            $validated['phone'], isset($validated['message_id']) ? (int) $validated['message_id'] : null,
            isset($validated['automation_version']) ? (int) $validated['automation_version'] : null)]);
    }

    public function sendAutomation(Request $request, WhatsAppInboxService $inbox): JsonResponse
    {
        if (! config('laundryaku.whatsapp_inbox.enabled')) {
            return response()->json(['handled' => false]);
        }
        $validated = $request->validate(['phone' => ['required', 'string', 'max:30'],
            'message_id' => ['required', 'integer', 'min:1'], 'automation_version' => ['required', 'integer', 'min:0'],
            'body' => ['required', 'string', 'max:10000']]);

        return response()->json($inbox->sendBotReply($validated['phone'], (int) $validated['message_id'],
            (int) $validated['automation_version'], $validated['body']));
    }
}
