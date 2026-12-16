<?php

namespace App\Http\Controllers\Api\Agent;

use App\Agent\AgentInstructions;
use App\Agent\AgentToolbox;
use App\Agent\ToolContext;
use App\Agent\ToolException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/**
 * Servidor MCP (Streamable HTTP, sin sesión, respuestas JSON) para Claude, ChatGPT, Cursor, etc.
 */
class McpController extends Controller
{
    private const PROTOCOL_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    public function __construct(private AgentToolbox $toolbox) {}

    public function handle(Request $request, ?string $token = null): JsonResponse|Response
    {
        $configured = (string) config('agent.mcp_token', '');
        if ($configured === '') {
            return response()->json(['message' => 'MCP no configurado (AGENT_MCP_TOKEN).'], 503);
        }

        $given = $token ?? (preg_match('/^Bearer\s+(\S+)$/i', (string) $request->header('Authorization', ''), $m) ? $m[1] : '');
        if ($given === '' || ! hash_equals($configured, $given)) {
            return response()->json(['message' => 'No autorizado.'], 401);
        }

        $payload = json_decode($request->getContent(), true);
        if (! is_array($payload)) {
            return response()->json($this->error(null, -32700, 'JSON inválido.'));
        }

        if (array_is_list($payload)) {
            $responses = array_values(array_filter(array_map(fn ($message) => $this->dispatch($message), $payload)));

            return $responses === [] ? response()->noContent(202) : response()->json($responses);
        }

        $response = $this->dispatch($payload);

        return $response === null ? response()->noContent(202) : response()->json($response);
    }

    public function info(): JsonResponse
    {
        return response()->json(['message' => 'Servidor MCP del CRM ROLO. Usa POST (JSON-RPC 2.0).'], 405, ['Allow' => 'POST']);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function dispatch(mixed $message): ?array
    {
        if (! is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || ! isset($message['method'])) {
            return $this->error($message['id'] ?? null, -32600, 'Solicitud inválida.');
        }

        $id = $message['id'] ?? null;
        $isNotification = ! array_key_exists('id', $message);
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        if ($isNotification) {
            return null;
        }

        return match ($message['method']) {
            'initialize' => $this->result($id, $this->initialize($params)),
            'ping' => $this->result($id, new \stdClass),
            'tools/list' => $this->result($id, ['tools' => $this->toolbox->definitions(ToolContext::mcp(), true)]),
            'tools/call' => $this->result($id, $this->callTool($params)),
            'resources/list' => $this->result($id, ['resources' => []]),
            'prompts/list' => $this->result($id, ['prompts' => []]),
            default => $this->error($id, -32601, 'Método no soportado: '.$message['method']),
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function initialize(array $params): array
    {
        $requested = (string) ($params['protocolVersion'] ?? '');

        return [
            'protocolVersion' => in_array($requested, self::PROTOCOL_VERSIONS, true) ? $requested : self::PROTOCOL_VERSIONS[0],
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => ['name' => 'rolo-crm', 'title' => 'CRM ROLO', 'version' => '1.0.0'],
            'instructions' => AgentInstructions::text(),
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function callTool(array $params): array
    {
        $name = (string) ($params['name'] ?? '');
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        try {
            $data = $this->toolbox->call($name, $args, ToolContext::mcp());
            $isError = ($data['status'] ?? null) === 'failed';
        } catch (ToolException $e) {
            $data = ['error' => $e->getMessage()];
            $isError = true;
        } catch (Throwable $e) {
            report($e);
            $data = ['error' => 'Error interno del CRM: '.$e->getMessage()];
            $isError = true;
        }

        return [
            'content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)]],
            'isError' => $isError,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function result(mixed $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /**
     * @return array<string, mixed>
     */
    private function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
