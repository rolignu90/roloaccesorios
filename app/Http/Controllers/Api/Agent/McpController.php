<?php

namespace App\Http\Controllers\Api\Agent;

use App\Agent\AgentInstructions;
use App\Agent\AgentToolbox;
use App\Agent\ToolContext;
use App\Agent\ToolException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\OAuthController;
use App\Models\OAuthAccessToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Servidor MCP (Streamable HTTP, sin sesión, respuestas JSON) para Claude, ChatGPT, Cursor, etc.
 */
class McpController extends Controller
{
    private const PROTOCOL_VERSIONS = ['2025-06-18', '2025-11-25', '2025-03-26', '2024-11-05'];

    private ToolContext $ctx;

    public function __construct(private AgentToolbox $toolbox) {}

    /**
     * Token fijo (AGENT_MCP_TOKEN, en la ruta o Bearer) = acceso total sin usuario.
     * Bearer OAuth = el usuario que autorizó, con sus permisos.
     */
    private function authenticate(Request $request, ?string $pathToken): ?ToolContext
    {
        $bearer = preg_match('/^Bearer\s+(\S+)$/i', (string) $request->header('Authorization', ''), $m) ? $m[1] : '';
        $configured = (string) config('agent.mcp_token', '');

        foreach (array_filter([$pathToken, $bearer]) as $given) {
            if ($configured !== '' && hash_equals($configured, $given)) {
                return ToolContext::mcp();
            }
        }

        if ($bearer !== '') {
            $token = OAuthAccessToken::findActive($bearer);
            if ($token) {
                if (! $token->last_used_at || $token->last_used_at->lt(now()->subMinutes(5))) {
                    $token->forceFill(['last_used_at' => now()])->save();
                }

                return ToolContext::mcp($token->user);
            }
        }

        return null;
    }

    public function handle(Request $request, ?string $token = null): JsonResponse|Response
    {
        $ctx = $this->authenticate($request, $token);
        if (config('agent.mcp_debug')) {
            self::debugLog()->info('mcp hit', [
                'http' => $request->method(),
                'path_has_token' => $token !== null,
                'auth_header' => $request->hasHeader('Authorization') ? (str_starts_with(strtolower((string) $request->header('Authorization')), 'bearer ') ? 'bearer' : 'other') : 'none',
                'result' => $ctx ? ($ctx->user ? 'oauth:'.$ctx->user->id : 'static') : 'unauthorized',
                'ua' => $request->userAgent(),
            ]);
        }
        if (! $ctx) {
            return response()->json(['message' => 'No autorizado.'], 401, [
                'WWW-Authenticate' => 'Bearer resource_metadata="'.OAuthController::resourceMetadataUrl($request->path()).'", scope="crm"',
            ]);
        }
        $this->ctx = $ctx;

        $payload = json_decode($request->getContent(), true);
        if (config('agent.mcp_debug')) {
            $this->debugLog()->info('mcp request', [
                'method' => is_array($payload) ? ($payload['method'] ?? array_column($payload, 'method')) : null,
                'id' => $payload['id'] ?? null,
                'params' => is_array($payload) && ($payload['method'] ?? null) !== 'tools/call' ? ($payload['params'] ?? null) : null,
                'headers' => array_intersect_key($request->headers->all(), array_flip(['user-agent', 'accept', 'content-type', 'mcp-protocol-version', 'mcp-session-id'])),
            ]);
        }
        if (! is_array($payload)) {
            return response()->json($this->error(null, -32700, 'JSON inválido.'));
        }

        if (array_is_list($payload)) {
            $responses = array_values(array_filter(array_map(fn ($message) => $this->dispatch($message), $payload)));

            return $responses === [] ? response()->noContent(202) : response()->json($responses);
        }

        $response = $this->dispatch($payload);
        if ($response === null) {
            return response()->noContent(202);
        }

        $headers = ($payload['method'] ?? null) === 'initialize' ? ['Mcp-Session-Id' => (string) Str::uuid()] : [];
        if (config('agent.mcp_debug')) {
            $this->debugLog()->info('mcp response', ['method' => $payload['method'] ?? null, 'body' => mb_substr(json_encode($response, JSON_UNESCAPED_UNICODE), 0, 600)]);
        }

        return response()->json($response, 200, $headers);
    }

    public static function debugLog(): LoggerInterface
    {
        return Log::build(['driver' => 'single', 'path' => storage_path('logs/mcp.log'), 'level' => 'debug']);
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
            'tools/list' => $this->result($id, ['tools' => $this->toolbox->definitions($this->ctx, true)]),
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
            $data = $this->toolbox->call($name, $args, $this->ctx);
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
