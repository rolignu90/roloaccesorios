<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExpressInvitationTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'llave-de-prueba-con-mas-de-32-caracteres';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.express_conector.url' => 'https://conector.test', 'services.express_conector.key' => self::KEY]);
    }

    private function user(bool $admin, array $permissions = []): User
    {
        $role = Role::query()->create(['name' => 'R'.uniqid(), 'is_admin' => $admin, 'permissions' => $permissions]);

        return User::factory()->create([
            'username' => 'u'.uniqid(), 'role_id' => $role->id, 'is_active' => true, 'must_change_password' => false,
        ]);
    }

    public function test_admin_lists_creates_and_revokes(): void
    {
        Http::fake([
            'conector.test/api/admin/invitaciones/7/anular' => Http::response(['data' => ['id' => 7, 'estado' => 'anulada']]),
            'conector.test/api/admin/invitaciones' => fn (Request $request) => $request->method() === 'POST'
                ? Http::response(['data' => ['id' => 8, 'estado' => 'pendiente', 'enlace' => 'https://conector.test/registro?invitacion=abc']], 201)
                : Http::response(['data' => [[
                    'id' => 7, 'nota' => 'Tienda de Ana', 'estado' => 'pendiente', 'tienda' => null,
                    'vence' => now()->addDays(3)->toIso8601String(), 'usada' => null, 'creada' => now()->toIso8601String(),
                ]]]),
        ]);
        $admin = $this->user(true);

        $this->actingAs($admin)->get(route('settings.express-invitations.index'))
            ->assertOk()
            ->assertSee('Tienda de Ana')
            ->assertSee('Anular');

        $this->actingAs($admin)->post(route('settings.express-invitations.store'), ['nota' => 'Beto', 'dias' => 5])
            ->assertRedirect(route('settings.express-invitations.index'))
            ->assertSessionHas('invitation_link', 'https://conector.test/registro?invitacion=abc');

        $this->actingAs($admin)->post(route('settings.express-invitations.revoke', 7))->assertSessionHas('success');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'https://conector.test/api/admin/invitaciones'
            && $r['nota'] === 'Beto' && (int) $r['dias'] === 5 && $r->hasHeader('Authorization', 'Bearer '.self::KEY));
    }

    public function test_conector_errors_are_shown(): void
    {
        Http::fake(['conector.test/*' => Http::response(['message' => 'Llave inválida.'], 401)]);

        $this->actingAs($this->user(true))->get(route('settings.express-invitations.index'))
            ->assertOk()
            ->assertSee('Llave inválida.');
    }

    public function test_users_without_permission_cannot_see_it(): void
    {
        Http::fake();

        $this->actingAs($this->user(false, ['sales.create']))->get(route('settings.express-invitations.index'))->assertForbidden();
        Http::assertNothingSent();
    }
}
