<?php

namespace Tests\Feature;

use App\Models\OAuthAccessToken;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class McpOAuthTest extends TestCase
{
    use RefreshDatabase;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://crm.test', 'agent.mcp_token' => '']);
    }

    private function user(bool $admin, array $permissions = []): User
    {
        $role = Role::query()->create(['name' => 'R'.uniqid(), 'is_admin' => $admin, 'permissions' => $permissions]);

        return User::factory()->create([
            'username' => 'u'.uniqid(), 'role_id' => $role->id, 'is_active' => true, 'must_change_password' => false,
        ]);
    }

    private static function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /**
     * @return array{client_id: string, access_token: string, refresh_token: string}
     */
    private function connect(User $user): array
    {
        $clientId = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])
            ->assertCreated()->json('client_id');

        $verifier = Str::random(64);
        $params = [
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => self::REDIRECT,
            'code_challenge' => self::challenge($verifier), 'code_challenge_method' => 'S256', 'state' => 'xyz',
        ];

        $this->actingAs($user)->get('/oauth/authorize?'.http_build_query($params))->assertOk()->assertSee('Autorizar');
        $location = $this->actingAs($user)->post('/oauth/authorize', $params + ['decision' => 'approve'])->assertRedirect()->headers->get('Location');

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('xyz', $query['state']);
        $this->assertStringStartsWith(self::REDIRECT, $location);

        $tokens = $this->post('/oauth/token', [
            'grant_type' => 'authorization_code', 'code' => $query['code'], 'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier,
        ])->assertOk()->json();

        $this->post('/oauth/token', [
            'grant_type' => 'authorization_code', 'code' => $query['code'], 'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier,
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        return ['client_id' => $clientId] + $tokens;
    }

    private function mcp(string $token, string $method, array $params = [])
    {
        return $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], ['Authorization' => 'Bearer '.$token]);
    }

    public function test_discovery_metadata_and_challenge(): void
    {
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="https://crm.test/.well-known/oauth-protected-resource/api/mcp", scope="crm"');

        $this->getJson('/.well-known/oauth-protected-resource/api/mcp')->assertOk()
            ->assertJsonPath('resource', 'https://crm.test/api/mcp')
            ->assertJsonPath('authorization_servers.0', 'https://crm.test');
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()
            ->assertJsonPath('token_endpoint', 'https://crm.test/oauth/token')
            ->assertJsonPath('code_challenge_methods_supported.0', 'S256');
    }

    public function test_full_flow_uses_user_permissions(): void
    {
        $seller = $this->user(false, ['assistant.use', 'inventory.view']);
        $tokens = $this->connect($seller);

        $names = collect($this->mcp($tokens['access_token'], 'tools/list')->assertOk()->json('result.tools'))->pluck('name');
        $this->assertTrue($names->contains('search_products'));
        $this->assertFalse($names->contains('create_product'));

        $this->postJson('/api/mcp/old-url-token', ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'ping'], ['Authorization' => 'Bearer '.$tokens['access_token']])
            ->assertOk()->assertJsonPath('id', 3);

        $this->mcp($tokens['access_token'], 'tools/call', ['name' => 'create_product', 'arguments' => ['code' => 'X-1', 'name' => 'x', 'sale_price_with_vat' => 1]])
            ->assertOk()->assertJsonPath('result.isError', true);
    }

    public function test_refresh_rotates_and_revoke_blocks(): void
    {
        $admin = $this->user(true);
        $tokens = $this->connect($admin);

        $new = $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $tokens['client_id']])
            ->assertOk()->json();
        $this->mcp($tokens['access_token'], 'ping')->assertUnauthorized();
        $this->mcp($new['access_token'], 'ping')->assertOk();

        $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']])->assertStatus(400);

        $row = OAuthAccessToken::query()->whereNull('revoked_at')->firstOrFail();
        $this->actingAs($admin)->get('/asistente')->assertOk()->assertSee('Claude');
        $this->actingAs($admin)->post(route('oauth.revoke', $row))->assertRedirect();
        $this->mcp($new['access_token'], 'ping')->assertUnauthorized();
    }

    public function test_rejects_bad_pkce_unknown_redirect_and_users_without_permission(): void
    {
        $clientId = $this->postJson('/oauth/register', ['redirect_uris' => [self::REDIRECT]])->json('client_id');
        $this->postJson('/oauth/register', ['redirect_uris' => ['http://evil.example/cb']])->assertStatus(400);
        $this->postJson('/oauth/register', ['redirect_uris' => ['javascript:alert(1)']])->assertStatus(400);
        $this->postJson('/oauth/register', ['redirect_uris' => ['claude://oauth/callback', 'com.anthropic.claude:/cb']])->assertCreated();

        $user = $this->user(true);
        $params = ['response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => 'https://evil.example/cb',
            'code_challenge' => self::challenge('v'.str_repeat('a', 50)), 'code_challenge_method' => 'S256'];
        $this->actingAs($user)->get('/oauth/authorize?'.http_build_query($params))->assertOk()->assertSee('no es válida');

        $params['redirect_uri'] = self::REDIRECT;
        $location = $this->actingAs($user)->post('/oauth/authorize', $params + ['decision' => 'approve'])->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $query['code'], 'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT, 'code_verifier' => 'wrong-verifier'])->assertStatus(400);

        $nobody = $this->user(false, ['inventory.view']);
        $this->actingAs($nobody)->get('/oauth/authorize?'.http_build_query($params))->assertOk()->assertSee('no tiene el permiso');
        $location = $this->actingAs($nobody)->post('/oauth/authorize', $params + ['decision' => 'approve'])->headers->get('Location');
        $this->assertStringContainsString('error=access_denied', $location);

        auth()->logout();
        $this->get('/oauth/authorize?'.http_build_query($params))->assertRedirect('/login');
    }
}
