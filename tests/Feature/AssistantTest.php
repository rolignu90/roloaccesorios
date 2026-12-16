<?php

namespace Tests\Feature;

use App\Models\AgentAction;
use App\Models\AssistantConversation;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AssistantTest extends TestCase
{
    use RefreshDatabase;

    private string $aiKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->aiKey = Str::random(24);
        config([
            'agent.assistant.base_url' => 'https://ai.test/v1',
            'agent.assistant.api_key' => $this->aiKey,
            'agent.assistant.model' => 'test-model',
        ]);
    }

    private function user(bool $admin = true, array $permissions = []): User
    {
        $role = Role::query()->create(['name' => 'R'.uniqid(), 'is_admin' => $admin, 'permissions' => $permissions]);

        return User::factory()->create([
            'username' => 'u'.uniqid(),
            'role_id' => $role->id,
            'is_active' => true,
            'must_change_password' => false,
        ]);
    }

    private static function toolCall(string $name, array $args, string $id = 'call_1'): array
    {
        return ['choices' => [['message' => [
            'role' => 'assistant',
            'content' => null,
            'tool_calls' => [['id' => $id, 'type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode($args)]]],
        ]]]];
    }

    private static function text(string $content): array
    {
        return ['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]]];
    }

    public function test_requires_permission(): void
    {
        $this->actingAs($this->user(false, ['inventory.view']))->get('/asistente')->assertForbidden();
        $this->actingAs($this->user(false, ['assistant.use']))->get('/asistente')->assertOk();
    }

    public function test_read_only_tool_round_trip(): void
    {
        Http::fake(['ai.test/*' => Http::sequence()
            ->push(self::toolCall('stock_report', ['mode' => 'out']))
            ->push(self::text('No hay productos **sin stock**.'))]);

        $user = $this->user();
        $this->actingAs($user)->post('/asistente', ['message' => '¿Qué está agotado?'])->assertRedirect();

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer '.$this->aiKey)
            && $request['model'] === 'test-model'
            && collect($request['tools'])->pluck('function.name')->contains('create_product')
            && ! collect($request['tools'])->pluck('function.name')->contains('confirm_action'));

        $messages = AssistantConversation::query()->where('user_id', $user->id)->first()->messages;
        $this->assertSame(['user', 'assistant', 'tool', 'assistant'], array_column($messages, 'role'));

        $this->actingAs($user)->get('/asistente')->assertOk()->assertSee('<strong>sin stock</strong>', false);
    }

    public function test_mutation_waits_for_button_then_runs(): void
    {
        Supplier::query()->create(['code' => 'PRV-A', 'name' => 'Proveedor Asistente', 'is_active' => true]);
        Http::fake(['ai.test/*' => Http::sequence()
            ->push(self::toolCall('create_product', [
                'code' => 'AST-001', 'name' => 'Producto asistente', 'sale_price_with_vat' => 7.5,
                'supplier' => 'Proveedor Asistente', 'purchase_price' => 2,
            ]))
            ->push(self::text('Te dejé el producto listo para confirmar.'))
            ->push(self::text('Listo, creé AST-001.'))]);

        $user = $this->user();
        $this->actingAs($user)->post('/asistente', ['message' => 'Crea AST-001'])->assertRedirect();

        $this->assertNull(Product::query()->where('code', 'AST-001')->first());
        $action = AgentAction::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(AgentAction::STATUS_PENDING, $action->status);
        $this->actingAs($user)->get('/asistente')->assertOk()->assertSee('Confirmar')->assertSee('Esperando tu confirmación');

        $other = $this->user();
        $this->actingAs($other)->post(route('assistant.confirm', $action))->assertNotFound();

        $this->actingAs($user)->post(route('assistant.confirm', $action))->assertRedirect();
        $this->assertNotNull(Product::query()->where('code', 'AST-001')->first());
        $this->assertSame(AgentAction::STATUS_DONE, $action->fresh()->status);
        $this->actingAs($user)->get('/asistente')->assertSee('Hecho')->assertSee('Listo, creé AST-001.');
    }

    public function test_tools_respect_user_permissions(): void
    {
        Http::fake(['ai.test/*' => Http::sequence()
            ->push(self::toolCall('create_product', ['code' => 'NOPE-1', 'name' => 'x', 'sale_price_with_vat' => 1]))
            ->push(self::text('No tienes permiso.'))]);

        $user = $this->user(false, ['assistant.use', 'inventory.view']);
        $this->actingAs($user)->post('/asistente', ['message' => 'crea'])->assertRedirect();

        Http::assertSent(fn ($request) => ! collect($request['tools'] ?? [])->pluck('function.name')->contains('create_product'));
        $tool = collect(AssistantConversation::query()->where('user_id', $user->id)->first()->messages)->firstWhere('role', 'tool');
        $this->assertStringContainsString('permiso', $tool['content']);
        $this->assertSame(0, AgentAction::query()->count());
    }

    public function test_reset_cancels_pending_actions(): void
    {
        Http::fake(['ai.test/*' => Http::sequence()
            ->push(self::toolCall('create_product', ['code' => 'RST-1', 'name' => 'x', 'sale_price_with_vat' => 1]))
            ->push(self::text('Listo para confirmar.'))]);

        $user = $this->user();
        $this->actingAs($user)->post('/asistente', ['message' => 'crea'])->assertRedirect();
        $this->actingAs($user)->post('/asistente/reiniciar')->assertRedirect();

        $this->assertSame(AgentAction::STATUS_CANCELLED, AgentAction::query()->first()->status);
        $this->assertNull(AssistantConversation::query()->where('user_id', $user->id)->first());
    }
}
