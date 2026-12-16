<?php

namespace App\Agent\Assistant;

use App\Agent\AgentInstructions;
use App\Agent\AgentToolbox;
use App\Agent\ToolContext;
use App\Agent\ToolException;
use App\Models\AgentAction;
use App\Models\AssistantConversation;
use App\Models\User;
use Throwable;

/**
 * Chat del asistente dentro del CRM. Los mensajes se guardan en formato OpenAI; las entradas con
 * role "meta" (tarjetas de acción) y la llave "meta" solo sirven para pintar la pantalla y no se envían.
 */
class AssistantService
{
    public function __construct(
        private AgentToolbox $toolbox,
        private ChatClient $client,
    ) {}

    public function conversation(User $user): AssistantConversation
    {
        return AssistantConversation::query()->firstOrCreate(['user_id' => $user->id], ['messages' => []]);
    }

    public function send(User $user, string $text): void
    {
        $conversation = $this->conversation($user);
        $messages = $conversation->messages ?? [];
        $messages[] = ['role' => 'user', 'content' => $text];

        $this->runLoop($user, $conversation, $messages);
    }

    public function confirm(User $user, AgentAction $action): void
    {
        $ctx = ToolContext::assistant($user);
        $this->guardOwnership($user, $action);

        try {
            $outcome = $this->toolbox->confirm((string) $action->confirmation_token, $ctx);
        } catch (ToolException $e) {
            $outcome = ['status' => 'failed', 'tool' => $action->tool, 'summary' => $action->summary, 'error' => $e->getMessage()];
        }

        $conversation = $this->conversation($user);
        $messages = $conversation->messages ?? [];
        $messages[] = [
            'role' => 'user',
            'content' => '(Sistema) El usuario confirmó la acción «'.$action->summary.'». Resultado: '
                .json_encode($outcome, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                .'. Dile en pocas líneas qué quedó hecho (números de venta, códigos, enlaces) o qué falló.',
            'meta' => ['type' => 'action_result', 'action_id' => $action->id, 'status' => $outcome['status'] ?? 'failed'],
        ];

        $this->runLoop($user, $conversation, $messages);
    }

    public function cancel(User $user, AgentAction $action): void
    {
        $this->guardOwnership($user, $action);
        try {
            $this->toolbox->cancel((string) $action->confirmation_token, ToolContext::assistant($user));
        } catch (ToolException) {
            // Ya no estaba pendiente: no hay nada que cancelar.
        }

        $conversation = $this->conversation($user);
        $messages = $conversation->messages ?? [];
        $messages[] = [
            'role' => 'user',
            'content' => '(Sistema) El usuario canceló la acción «'.$action->summary.'». No la vuelvas a preparar salvo que lo pida.',
            'meta' => ['type' => 'action_result', 'action_id' => $action->id, 'status' => 'cancelled'],
        ];
        $conversation->update(['messages' => $this->trim($messages)]);
    }

    public function reset(User $user): void
    {
        AgentAction::query()
            ->where('channel', AgentAction::CHANNEL_ASSISTANT)
            ->where('user_id', $user->id)
            ->where('status', AgentAction::STATUS_PENDING)
            ->update(['status' => AgentAction::STATUS_CANCELLED, 'confirmation_token' => null, 'error' => 'Conversación reiniciada.']);

        AssistantConversation::query()->where('user_id', $user->id)->delete();
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     */
    private function runLoop(User $user, AssistantConversation $conversation, array $messages): void
    {
        $ctx = ToolContext::assistant($user);
        $tools = array_map(fn (array $def) => [
            'type' => 'function',
            'function' => [
                'name' => $def['name'],
                'description' => $def['description'],
                'parameters' => $def['inputSchema'],
            ],
        ], $this->toolbox->definitions($ctx, false));

        $rounds = max(1, (int) config('agent.assistant.max_tool_rounds', 6));

        try {
            for ($round = 0; $round <= $rounds; $round++) {
                $reply = $this->client->complete($this->forApi($messages), $round < $rounds ? $tools : []);
                $messages[] = $reply;

                if (empty($reply['tool_calls'])) {
                    break;
                }

                foreach ($reply['tool_calls'] as $call) {
                    array_push($messages, ...$this->runToolCall($call, $ctx));
                }
            }
        } catch (ToolException $e) {
            $messages[] = ['role' => 'assistant', 'content' => '⚠️ '.$e->getMessage(), 'meta' => ['type' => 'error']];
        } catch (Throwable $e) {
            report($e);
            $messages[] = ['role' => 'assistant', 'content' => '⚠️ Error interno: '.$e->getMessage(), 'meta' => ['type' => 'error']];
        } finally {
            $conversation->update(['messages' => $this->trim($messages)]);
        }
    }

    /**
     * @param  array<string, mixed>  $call
     * @return list<array<string, mixed>>
     */
    private function runToolCall(array $call, ToolContext $ctx): array
    {
        $name = $call['function']['name'] ?? '';
        $args = json_decode($call['function']['arguments'] ?? '{}', true);
        $extra = [];

        try {
            if (! is_array($args)) {
                throw new ToolException('Los argumentos no son JSON válido.');
            }
            $data = $this->toolbox->call($name, $args, $ctx);

            if (($data['status'] ?? null) === 'needs_confirmation') {
                $action = AgentAction::query()->where('confirmation_token', $data['confirmation_token'])->first();
                $extra[] = [
                    'role' => 'meta',
                    'meta' => [
                        'type' => 'action',
                        'action_id' => $action?->id,
                        'tool' => $name,
                        'summary' => $data['summary'],
                        'warnings' => $this->warnings($data['details'] ?? []),
                    ],
                ];
                $data = [
                    'status' => 'needs_confirmation',
                    'summary' => $data['summary'],
                    'details' => $data['details'] ?? null,
                    'note' => 'Aún no se guardó nada. El usuario ve botones Confirmar / Cancelar en pantalla; dile en una o dos líneas qué va a pasar y menciona los avisos. No repitas la acción.',
                ];
            }
        } catch (ToolException $e) {
            $data = ['error' => $e->getMessage()];
        } catch (Throwable $e) {
            report($e);
            $data = ['error' => 'Error interno del CRM: '.$e->getMessage()];
        }

        return [
            [
                'role' => 'tool',
                'tool_call_id' => $call['id'] ?? '',
                'content' => mb_substr(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 60000),
            ],
            ...$extra,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     * @return list<array<string, mixed>>
     */
    private function forApi(array $messages): array
    {
        $out = [['role' => 'system', 'content' => AgentInstructions::text()]];
        foreach ($messages as $message) {
            if (($message['role'] ?? null) === 'meta' || ($message['meta']['type'] ?? null) === 'error') {
                continue;
            }
            unset($message['meta']);
            $out[] = $message;
        }

        return $out;
    }

    /**
     * Conserva los últimos N mensajes empezando siempre en un mensaje del usuario, para no dejar
     * respuestas de herramientas huérfanas.
     *
     * @param  list<array<string, mixed>>  $messages
     * @return list<array<string, mixed>>
     */
    private function trim(array $messages): array
    {
        $limit = max(10, (int) config('agent.assistant.history_messages', 40));
        if (count($messages) <= $limit) {
            return $messages;
        }

        $start = count($messages) - $limit;
        while ($start < count($messages) && ($messages[$start]['role'] ?? null) !== 'user') {
            $start++;
        }

        return array_values(array_slice($messages, $start));
    }

    /**
     * @return list<string>
     */
    private function warnings(mixed $details): array
    {
        $found = [];
        $walk = function (mixed $node) use (&$walk, &$found) {
            if (! is_array($node)) {
                return;
            }
            foreach ($node as $key => $value) {
                if ($key === 'warnings' && is_array($value)) {
                    foreach ($value as $warning) {
                        if (is_string($warning)) {
                            $found[] = $warning;
                        }
                    }
                } else {
                    $walk($value);
                }
            }
        };
        $walk($details);

        return array_slice(array_values(array_unique($found)), 0, 30);
    }

    private function guardOwnership(User $user, AgentAction $action): void
    {
        if ($action->channel !== AgentAction::CHANNEL_ASSISTANT || $action->user_id !== $user->id) {
            abort(404);
        }
    }
}
