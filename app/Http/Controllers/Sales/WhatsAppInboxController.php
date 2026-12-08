<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Models\WhatsAppCloudMessage;
use App\Services\WhatsAppCloudWebhookService;
use App\Services\WhatsAppOrderParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WhatsAppInboxController extends Controller
{
    public function index(WhatsAppCloudWebhookService $webhooks): View
    {
        $latestIds = WhatsAppCloudMessage::query()
            ->selectRaw('MAX(id) as id')
            ->groupBy('conversation_key')
            ->pluck('id');

        $conversations = WhatsAppCloudMessage::query()
            ->whereIn('id', $latestIds)
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $counts = WhatsAppCloudMessage::query()
            ->selectRaw('conversation_key, COUNT(*) as messages_count')
            ->groupBy('conversation_key')
            ->pluck('messages_count', 'conversation_key');

        return view('sales.whatsapp.inbox', [
            'configured' => $webhooks->isConfigured(),
            'conversations' => $conversations,
            'counts' => $counts,
        ]);
    }

    public function show(string $conversation, WhatsAppCloudWebhookService $webhooks): View
    {
        $messages = WhatsAppCloudMessage::query()
            ->where('conversation_key', $conversation)
            ->orderBy('received_at')
            ->orderBy('id')
            ->limit(400)
            ->get();

        abort_if($messages->isEmpty(), 404);

        return view('sales.whatsapp.conversation', [
            'configured' => $webhooks->isConfigured(),
            'conversation' => $conversation,
            'messages' => $messages,
            'latest' => $messages->last(),
            'sellers' => Seller::query()->where('is_active', true)->orderBy('id')->get(),
            'text' => $webhooks->conversationText($conversation),
        ]);
    }

    public function import(
        Request $request,
        string $conversation,
        WhatsAppCloudWebhookService $webhooks,
        WhatsAppOrderParser $parser,
    ): View|RedirectResponse {
        $data = $request->validate([
            'seller' => ['required', 'string', 'max:50'],
            'text' => ['nullable', 'string', 'max:20000'],
        ]);

        $text = trim((string) ($data['text'] ?? ''));
        if ($text === '') {
            $text = $webhooks->conversationText($conversation);
        }

        if ($text === '') {
            return back()->withErrors(['text' => 'Esta conversación no tiene texto para importar.']);
        }

        $parsed = $parser->parse($text, $data['seller']);
        if ($parsed['orders'] === []) {
            return back()->withInput()->withErrors(['text' => 'No se detectó ningún pedido en el texto.']);
        }

        $request->session()->put('whatsapp_import', [
            'seller' => $data['seller'],
            'text' => $text,
            'parsed' => $parsed,
        ]);

        return view('sales.whatsapp.preview', [
            'seller' => $data['seller'],
            'sellers' => Seller::query()->where('is_active', true)->orderBy('id')->get(),
            'parsed' => $parsed,
        ]);
    }
}
