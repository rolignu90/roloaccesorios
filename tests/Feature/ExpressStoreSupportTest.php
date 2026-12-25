<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExpressStoreSupportTest extends TestCase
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

    /**
     * @return array<string, mixed>
     */
    private function store(): array
    {
        return [
            'id' => 4, 'mcp_url' => 'https://conector.test/mcp', 'nombre' => "Ana's <b>Shop</b>", 'tienda' => 'ana-shop', 'dueno' => ['nombre' => 'Ana', 'usuario' => 'ana'],
            'express_email' => 'ana@shop.test', 'express_estado' => 'verificada', 'express_error' => null,
            'usuarios' => 1, 'envios' => 3, 'enviados' => 2, 'apps' => 1, 'creada' => now()->toIso8601String(),
            'express_verificada' => now()->toIso8601String(), 'tiene_password' => true, 'origin_agency_id' => 606,
            'agencia' => 'Hub Ilopango', 'default_delivery_type' => 'DOOR_TO_DOOR', 'ai_instructions' => 'Siempre frágil',
            'lista_usuarios' => [['id' => 9, 'nombre' => 'Ana', 'usuario' => 'ana', 'dueno' => true]],
            'apps' => [['id' => 12, 'nombre' => 'Claude', 'usuario' => 'ana', 'ultimo_uso' => null, 'conectada' => now()->toIso8601String()]],
            'opciones' => [
                'agencias' => [['id' => 606, 'nombre' => 'Hub Ilopango']],
                'tipos_entrega' => ['DOOR_TO_DOOR' => 'Puerta a puerta', 'AGENCY_TO_AGENCY' => 'Agencia a agencia'],
            ],
        ];
    }

    public function test_admin_sees_list_and_detail(): void
    {
        $store = $this->store();
        Http::fake([
            'conector.test/api/admin/tiendas/4/envios*' => Http::response([
                'data' => [[
                    'id' => 1, 'referencia' => 'P-1', 'destinatario' => 'María López', 'telefono' => '7000-0001',
                    'direccion' => 'Col. Las Flores #5', 'punto_referencia' => 'Frente a la iglesia', 'municipio' => 'Soyapango',
                    'departamento' => 'San Salvador', 'tipo_entrega' => 'Puerta a puerta', 'agencia_destino' => null,
                    'descripcion' => 'Slider rojo x2', 'cobro' => 33.98, 'notas' => 'Pagado. Cobrar $0.00.', 'estado' => 'sent',
                    'estado_express' => 'CREATED', 'guia' => 'EXP1', 'rastreo' => 'https://xpress.test/r/EXP1', 'error' => null,
                    'enviado' => now()->toIso8601String(), 'creado' => now()->toIso8601String(),
                ]],
                'meta' => ['pagina' => 2, 'paginas' => 3, 'por_pagina' => 20, 'total' => 41],
            ]),
            'conector.test/api/admin/tiendas/4' => Http::response(['data' => $store]),
            'conector.test/api/admin/tiendas' => Http::response(['data' => [['apps' => 1] + $store]]),
        ]);
        $admin = $this->user(true);

        $this->actingAs($admin)->get(route('settings.express-stores.index'))
            ->assertOk()->assertSee('ana-shop')->assertSee('Conectada');

        $this->actingAs($admin)->get(route('settings.express-stores.show', [4, 'buscar' => 'maría', 'estado' => 'sent', 'page' => 2]))
            ->assertOk()
            ->assertSee('Slider rojo x2')
            ->assertSee('$33.98')
            ->assertSee('7000-0001')
            ->assertSee('Frente a la iglesia')
            ->assertSee('41 en total')
            ->assertSee('buscar=mar%C3%ADa&amp;estado=sent&amp;page=3', false)
            ->assertSee('Hub Ilopango')
            ->assertSee('Siempre frágil')
            ->assertSee('EXP1')
            ->assertSee('Desconectar')
            ->assertSee('https://conector.test/mcp')
            ->assertSee('Entrar como la tienda')
            ->assertDontSee("Ana's <b>Shop</b>", false)
            ->assertSee('Ana\u0027s \u003Cb\u003EShop', false);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/tiendas/4/envios?buscar=mar%C3%ADa&estado=sent&page=2'));
    }

    public function test_update_and_actions_forward_to_conector(): void
    {
        Http::fake([
            'conector.test/api/admin/tiendas/4/usuarios/9/contrasena' => Http::response(['message' => 'Contraseña cambiada.', 'password' => 'NuevaClave123']),
            'conector.test/api/admin/tiendas/4/soporte' => Http::response(['enlace' => 'https://conector.test/soporte/entrar/9?n=abc&signature=x', 'usuario' => 'ana']),
            'conector.test/api/admin/tiendas/4/*' => Http::response(['message' => 'Listo.']),
            'conector.test/api/admin/tiendas/4' => fn (Request $r) => $r->method() === 'DELETE'
                ? Http::response(['message' => 'Tienda eliminada.'])
                : Http::response(['message' => 'Guardado, pero Express rechazó el acceso: Credenciales inválidas']),
        ]);
        $admin = $this->user(true);
        $from = route('settings.express-stores.show', 4);

        $this->actingAs($admin)->from($from)->put(route('settings.express-stores.update', 4), [
            'nombre' => 'Ana', 'express_email' => 'ana@shop.test', 'express_password' => 'secreta',
            'origin_agency_id' => 606, 'default_delivery_type' => 'DOOR_TO_DOOR', 'probar' => '1',
        ])->assertRedirect($from)->assertSessionHas('error');

        $this->actingAs($admin)->from($from)->post(route('settings.express-stores.reset-password', [4, 9]))
            ->assertSessionHas('new_password', 'NuevaClave123');
        $this->actingAs($admin)->post(route('settings.express-stores.support', 4))
            ->assertRedirect('https://conector.test/soporte/entrar/9?n=abc&signature=x');
        $this->actingAs($admin)->from($from)->post(route('settings.express-stores.revoke-app', [4, 12]))->assertSessionHas('success', 'Listo.');
        $this->actingAs($admin)->from($from)->post(route('settings.express-stores.clear-credentials', 4))->assertSessionHas('success');
        $this->actingAs($admin)->from($from)->delete(route('settings.express-stores.destroy', 4), ['confirmar' => 'ana-shop'])
            ->assertRedirect(route('settings.express-stores.index'));

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r['express_password'] === 'secreta' && $r['probar'] === true
            && $r->hasHeader('Authorization', 'Bearer '.self::KEY));
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r['confirmar'] === 'ana-shop');
    }

    public function test_users_without_permission_cannot_see_it(): void
    {
        Http::fake();
        $user = $this->user(false, ['sales.create']);

        $this->actingAs($user)->get(route('settings.express-stores.index'))->assertForbidden();
        $this->actingAs($user)->delete(route('settings.express-stores.destroy', 4), ['confirmar' => 'x'])->assertForbidden();
        Http::assertNothingSent();
    }
}
