<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Agent\StoreWhatsAppOrdersRequest;
use App\Models\Customer;
use App\Models\WhatsAppCloudMessage;
use App\Services\WhatsAppCloudWebhookService;
use App\Services\WhatsAppOrderImportService;
use App\Services\WhatsAppOrderParser;
use App\Support\WhatsAppProductCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class WhatsAppOrderController extends Controller
{
    public function ping(): JsonResponse
    {
        return response()->json(['ok' => true, 'service' => 'whatsapp-import']);
    }

    public function aliases(): JsonResponse
    {
        return response()->json([
            'aliases' => config('whatsapp.aliases', []),
            'geo_aliases' => config('whatsapp.geo_aliases', []),
            'sellers' => config('whatsapp.sellers', []),
        ]);
    }

    public function resolve(Request $request): JsonResponse
    {
        $query = trim((string) $request->input('query', ''));

        return response()->json([
            'query' => $query,
            'match' => $query !== '' ? WhatsAppProductCatalog::resolve($query) : null,
        ]);
    }

    public function inbox(Request $request, WhatsAppCloudWebhookService $webhooks): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:32'],
            'since' => ['nullable', 'date'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $query = WhatsAppCloudMessage::query()->orderBy('received_at')->orderBy('id');

        if (! empty($data['phone'])) {
            $phone = Customer::normalizePhone($data['phone']);
            if ($phone) {
                $query->where(function ($inner) use ($phone) {
                    $inner->where('conversation_key', $phone)
                        ->orWhere('wa_from', 'like', '%'.$phone);
                });
            }
        }

        if (! empty($data['since'])) {
            $query->where('received_at', '>=', $data['since']);
        }

        $messages = $query->limit((int) ($data['limit'] ?? 200))->get();

        return response()->json([
            'configured' => $webhooks->isConfigured(),
            'count' => $messages->count(),
            'messages' => $messages->map(fn (WhatsAppCloudMessage $message) => [
                'id' => $message->id,
                'wamid' => $message->wamid,
                'direction' => $message->direction,
                'conversation_key' => $message->conversation_key,
                'name' => $message->contact_name,
                'phone' => $message->localPhone() ?: $message->wa_from,
                'type' => $message->type,
                'body' => $message->body,
                'received_at' => $message->received_at?->toIso8601String(),
            ]),
        ]);
    }

    public function parse(Request $request, WhatsAppOrderParser $parser): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:20000'],
            'seller' => ['nullable', 'string', 'max:50'],
        ]);

        return response()->json($parser->parse($data['text'], $data['seller'] ?? null));
    }

    public function store(StoreWhatsAppOrdersRequest $request, WhatsAppOrderImportService $import): JsonResponse
    {
        try {
            $results = $import->import($request->validated());
        } catch (InvalidArgumentException|RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'No se pudieron importar los pedidos.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }

        $created = collect($results)->where('status', 'created')->count();

        return response()->json([
            'created' => $created,
            'results' => $results,
        ], $created > 0 ? 201 : 200);
    }
}
