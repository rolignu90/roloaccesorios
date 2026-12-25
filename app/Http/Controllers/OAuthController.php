<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\Agent\McpController;
use App\Models\OAuthAccessToken;
use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * OAuth 2.1 mínimo para el conector MCP (Claude, ChatGPT): registro dinámico de cliente,
 * código de autorización con PKCE S256 y refresh token. El usuario autoriza con su sesión del CRM.
 */
class OAuthController extends Controller
{
    private const ACCESS_TTL_HOURS = 24;

    private const REFRESH_TTL_DAYS = 90;

    public static function baseUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    public static function resourceMetadataUrl(string $resourcePath = 'api/mcp'): string
    {
        return self::baseUrl().'/.well-known/oauth-protected-resource/'.self::resourcePath($resourcePath);
    }

    private static function resourcePath(?string $path): string
    {
        $path = trim((string) $path, '/');

        return preg_match('#^api/mcp(/[A-Za-z0-9_\-]{1,128})?$#', $path) ? $path : 'api/mcp';
    }

    public function protectedResource(?string $path = null): JsonResponse
    {
        return response()->json([
            'resource' => self::baseUrl().'/'.self::resourcePath($path),
            'authorization_servers' => [self::baseUrl()],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => ['crm'],
            'resource_name' => 'CRM ROLO',
        ]);
    }

    public function authorizationServer(): JsonResponse
    {
        $base = self::baseUrl();

        return response()->json([
            'issuer' => $base,
            'authorization_endpoint' => $base.'/oauth/authorize',
            'token_endpoint' => $base.'/oauth/token',
            'registration_endpoint' => $base.'/oauth/register',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => ['crm'],
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        $uris = $request->input('redirect_uris');
        if (config('agent.mcp_debug')) {
            McpController::debugLog()->info('oauth register', $request->except(['client_secret']));
        }
        if (! is_array($uris) || $uris === [] || count($uris) > 10) {
            return $this->oauthError('invalid_redirect_uri', 'Faltan redirect_uris.', 400);
        }
        foreach ($uris as $uri) {
            if (! is_string($uri) || ! $this->isAllowedRedirect($uri)) {
                return $this->oauthError('invalid_redirect_uri', 'redirect_uri no permitido.', 400);
            }
        }

        $client = OAuthClient::query()->create([
            'client_id' => 'mcp_'.Str::random(32),
            'name' => mb_substr((string) $request->input('client_name', ''), 0, 120) ?: null,
            'redirect_uris' => array_values($uris),
        ]);

        return response()->json([
            'client_id' => $client->client_id,
            'client_id_issued_at' => $client->created_at->timestamp,
            'client_name' => $client->name,
            'redirect_uris' => $client->redirect_uris,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ], 201, ['Cache-Control' => 'no-store']);
    }

    public function authorize(Request $request): View|RedirectResponse
    {
        [$client, $error] = $this->validateAuthorizeRequest($request);
        if ($error) {
            return $error;
        }

        return view('oauth.authorize', [
            'client' => $client,
            'params' => $request->only(['client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource', 'response_type']),
            'allowed' => $this->userMayConnect($request->user()),
        ]);
    }

    public function approve(Request $request): View|RedirectResponse
    {
        [$client, $error] = $this->validateAuthorizeRequest($request);
        if ($error) {
            return $error;
        }

        $redirect = (string) $request->input('redirect_uri');
        $state = $request->input('state');

        if ($request->input('decision') !== 'approve' || ! $this->userMayConnect($request->user())) {
            return redirect()->away($this->withQuery($redirect, array_filter(['error' => 'access_denied', 'state' => $state])));
        }

        $code = Str::random(48);
        DB::table('oauth_auth_codes')->insert([
            'code_hash' => hash('sha256', $code),
            'client_id' => $client->client_id,
            'user_id' => $request->user()->id,
            'redirect_uri' => $redirect,
            'code_challenge' => (string) $request->input('code_challenge'),
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->away($this->withQuery($redirect, array_filter(['code' => $code, 'state' => $state])));
    }

    public function token(Request $request): JsonResponse
    {
        $response = match ($request->input('grant_type')) {
            'authorization_code' => $this->exchangeCode($request),
            'refresh_token' => $this->refresh($request),
            default => $this->oauthError('unsupported_grant_type', 'grant_type no soportado.'),
        };

        if (config('agent.mcp_debug')) {
            $body = $response->getData(true);
            McpController::debugLog()->info('oauth token', [
                'grant_type' => $request->input('grant_type'),
                'fields' => array_keys($request->except(['code', 'code_verifier', 'refresh_token', 'client_secret'])),
                'resource' => $request->input('resource') ? 'sent' : null,
                'auth_header' => $request->hasHeader('Authorization') ? 'yes' : 'no',
                'content_type' => $request->header('Content-Type'),
                'status' => $response->getStatusCode(),
                'response_keys' => array_keys($body),
                'error' => $body['error_description'] ?? null,
            ]);
        }

        return $response;
    }

    public function revoke(Request $request, OAuthAccessToken $token): RedirectResponse
    {
        abort_unless($token->user_id === $request->user()->id || $request->user()->isAdmin(), 404);
        $token->update(['revoked_at' => now()]);

        return back()->with('success', 'Conexión revocada.');
    }

    private function exchangeCode(Request $request): JsonResponse
    {
        $code = (string) $request->input('code');
        $verifier = (string) $request->input('code_verifier');
        $row = DB::table('oauth_auth_codes')->where('code_hash', hash('sha256', $code))->first();

        if (! $row || $row->used_at !== null || now()->greaterThan($row->expires_at)) {
            return $this->oauthError('invalid_grant', 'Código inválido o vencido.');
        }
        if ($row->client_id !== $request->input('client_id') || $row->redirect_uri !== $request->input('redirect_uri')) {
            return $this->oauthError('invalid_grant', 'El código no corresponde a este cliente.');
        }
        if ($verifier === '' || ! hash_equals($row->code_challenge, $this->s256($verifier))) {
            return $this->oauthError('invalid_grant', 'PKCE inválido.');
        }

        $claimed = DB::table('oauth_auth_codes')->where('id', $row->id)->whereNull('used_at')->update(['used_at' => now()]);
        if ($claimed !== 1) {
            return $this->oauthError('invalid_grant', 'Código ya usado.');
        }

        $user = User::query()->find($row->user_id);
        if (! $user || ! $user->is_active || ! $this->userMayConnect($user)) {
            return $this->oauthError('invalid_grant', 'Usuario sin acceso.');
        }

        return $this->issueTokens($row->client_id, $user->id);
    }

    private function refresh(Request $request): JsonResponse
    {
        $token = OAuthAccessToken::query()
            ->where('refresh_token_hash', hash('sha256', (string) $request->input('refresh_token')))
            ->whereNull('revoked_at')
            ->where('refresh_expires_at', '>', now())
            ->with('user')
            ->first();

        if (! $token || ($request->filled('client_id') && $token->client_id !== $request->input('client_id'))) {
            return $this->oauthError('invalid_grant', 'Refresh token inválido.');
        }
        if (! $token->user?->is_active || ! $this->userMayConnect($token->user)) {
            return $this->oauthError('invalid_grant', 'Usuario sin acceso.');
        }

        $revoked = OAuthAccessToken::query()->whereKey($token->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        if ($revoked !== 1) {
            return $this->oauthError('invalid_grant', 'Refresh token ya usado.');
        }

        return $this->issueTokens($token->client_id, $token->user_id);
    }

    private function issueTokens(string $clientId, int $userId): JsonResponse
    {
        $access = Str::random(64);
        $refresh = Str::random(64);

        OAuthAccessToken::query()->create([
            'client_id' => $clientId,
            'user_id' => $userId,
            'access_token_hash' => hash('sha256', $access),
            'refresh_token_hash' => hash('sha256', $refresh),
            'expires_at' => now()->addHours(self::ACCESS_TTL_HOURS),
            'refresh_expires_at' => now()->addDays(self::REFRESH_TTL_DAYS),
        ]);

        return response()->json([
            'access_token' => $access,
            'token_type' => 'Bearer',
            'expires_in' => self::ACCESS_TTL_HOURS * 3600,
            'refresh_token' => $refresh,
            'scope' => 'crm',
        ], 200, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    /**
     * @return array{0: OAuthClient|null, 1: View|RedirectResponse|null}
     */
    private function validateAuthorizeRequest(Request $request): array
    {
        $client = OAuthClient::query()->where('client_id', (string) $request->input('client_id'))->first();
        $redirect = (string) $request->input('redirect_uri');

        if (! $client || ! $client->allowsRedirect($redirect)) {
            return [null, view('oauth.error', ['message' => 'Esta solicitud de conexión no es válida. Vuelve a intentarlo desde la app.'])];
        }

        $state = $request->input('state');
        if ($request->input('response_type') !== 'code') {
            return [$client, redirect()->away($this->withQuery($redirect, array_filter(['error' => 'unsupported_response_type', 'state' => $state])))];
        }
        if ($request->input('code_challenge_method') !== 'S256' || strlen((string) $request->input('code_challenge')) < 43) {
            return [$client, redirect()->away($this->withQuery($redirect, array_filter(['error' => 'invalid_request', 'error_description' => 'Se requiere PKCE S256.', 'state' => $state])))];
        }

        return [$client, null];
    }

    private function userMayConnect(?User $user): bool
    {
        return $user !== null && ($user->isAdmin() || $user->hasPermission('assistant.use'));
    }

    /**
     * https, http solo en loopback, o esquema propio de app nativa (RFC 8252, p. ej. claude://callback).
     */
    private function isAllowedRedirect(string $uri): bool
    {
        if (! preg_match('/^([a-z][a-z0-9+.\-]*):/i', $uri, $m) || str_contains($uri, '#')) {
            return false;
        }
        $scheme = strtolower($m[1]);
        $host = parse_url($uri, PHP_URL_HOST);

        return match ($scheme) {
            'https' => ! empty($host),
            'http' => in_array($host, ['localhost', '127.0.0.1', '[::1]'], true),
            'javascript', 'data', 'vbscript', 'file', 'blob', 'about', 'ftp', 'ws', 'wss' => false,
            default => true,
        };
    }

    private function s256(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /**
     * @param  array<string, string>  $query
     */
    private function withQuery(string $uri, array $query): string
    {
        return $uri.(str_contains($uri, '?') ? '&' : '?').http_build_query($query);
    }

    private function oauthError(string $error, string $description, int $status = 400): JsonResponse
    {
        return response()->json(['error' => $error, 'error_description' => $description], $status, ['Cache-Control' => 'no-store']);
    }
}
