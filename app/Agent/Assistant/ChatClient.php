<?php

namespace App\Agent\Assistant;

use App\Agent\ToolException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Cliente de chat compatible con OpenAI (/chat/completions con tools): xAI Grok, OpenAI, OpenRouter, etc.
 */
class ChatClient
{
    public static function configured(): bool
    {
        return filled(config('agent.assistant.api_key')) && filled(config('agent.assistant.model'));
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools  formato OpenAI (type function)
     * @return array<string, mixed> mensaje del asistente (role, content, tool_calls?)
     */
    public function complete(array $messages, array $tools): array
    {
        if (! self::configured()) {
            throw new ToolException('El asistente no está configurado (AI_API_KEY y AI_MODEL).');
        }

        $payload = [
            'model' => config('agent.assistant.model'),
            'messages' => $messages,
        ];
        if ($tools !== []) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = 'auto';
        }

        try {
            $response = Http::withToken((string) config('agent.assistant.api_key'))
                ->acceptJson()
                ->timeout((int) config('agent.assistant.timeout', 90))
                ->post(rtrim((string) config('agent.assistant.base_url'), '/').'/chat/completions', $payload);
        } catch (ConnectionException $e) {
            throw new ToolException('No se pudo conectar con el proveedor de IA: '.$e->getMessage());
        }

        if ($response->failed()) {
            $detail = $response->json('error.message') ?? $response->json('error') ?? mb_substr($response->body(), 0, 300);
            throw new ToolException('El proveedor de IA respondió '.$response->status().': '.(is_string($detail) ? $detail : json_encode($detail)));
        }

        $message = $response->json('choices.0.message');
        if (! is_array($message)) {
            throw new ToolException('Respuesta inesperada del proveedor de IA.');
        }

        $clean = ['role' => 'assistant', 'content' => $message['content'] ?? null];
        if (! empty($message['tool_calls'])) {
            $clean['tool_calls'] = array_map(fn ($call) => [
                'id' => (string) ($call['id'] ?? ''),
                'type' => 'function',
                'function' => [
                    'name' => (string) ($call['function']['name'] ?? ''),
                    'arguments' => (string) ($call['function']['arguments'] ?? '{}'),
                ],
            ], $message['tool_calls']);
        }

        return $clean;
    }
}
