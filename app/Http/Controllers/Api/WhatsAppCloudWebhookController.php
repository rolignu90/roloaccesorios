<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WhatsAppCloudWebhookService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class WhatsAppCloudWebhookController extends Controller
{
    public function verify(Request $request, WhatsAppCloudWebhookService $webhooks): Response
    {
        $challenge = $webhooks->verifyToken($request);

        if ($challenge === null) {
            return response('Forbidden', SymfonyResponse::HTTP_FORBIDDEN);
        }

        return response($challenge, SymfonyResponse::HTTP_OK)
            ->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request, WhatsAppCloudWebhookService $webhooks): SymfonyResponse
    {
        if (! $webhooks->signatureIsValid($request)) {
            return response('Forbidden', SymfonyResponse::HTTP_FORBIDDEN);
        }

        $payload = $request->json()->all();
        if (! is_array($payload)) {
            return response()->json(['ok' => true]);
        }

        try {
            $webhooks->ingest($payload);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['ok' => false], SymfonyResponse::HTTP_INTERNAL_SERVER_ERROR);
        }

        return response()->json(['ok' => true]);
    }
}
