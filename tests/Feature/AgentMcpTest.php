<?php

namespace Tests\Feature;

use App\Models\AgentAction;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AgentMcpTest extends TestCase
{
    use RefreshDatabase;

    private string $mcp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mcp = Str::random(40);
        config(['agent.mcp_token' => $this->mcp, 'app.url' => 'http://crm.test']);
    }

    private function rpc(string $method, array $params = [], ?string $token = 'default', int $id = 1)
    {
        $token = $token === 'default' ? $this->mcp : $token;

        return $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params], $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    private function callTool(string $name, array $arguments): array
    {
        $response = $this->rpc('tools/call', ['name' => $name, 'arguments' => $arguments])->assertOk();

        return [json_decode($response->json('result.content.0.text'), true), (bool) $response->json('result.isError')];
    }

    public function test_requires_configured_token(): void
    {
        $this->rpc('ping', [], null)->assertUnauthorized();
        $this->rpc('ping', [], 'wrong')->assertUnauthorized();

        config(['agent.mcp_token' => '']);
        $this->rpc('ping')->assertUnauthorized();
    }

    public function test_initialize_and_list_tools(): void
    {
        $this->rpc('initialize', ['protocolVersion' => '2025-03-26', 'capabilities' => [], 'clientInfo' => ['name' => 'test']])
            ->assertOk()
            ->assertJsonPath('result.protocolVersion', '2025-03-26')
            ->assertJsonPath('result.serverInfo.name', 'rolo-crm');

        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], ['Authorization' => 'Bearer '.$this->mcp])
            ->assertStatus(202);

        $names = collect($this->rpc('tools/list')->assertOk()->json('result.tools'))->pluck('name');
        foreach (['search_products', 'create_product', 'receive_stock', 'import_whatsapp_orders', 'mark_sales_delivered', 'sales_summary', 'confirm_action', 'cancel_action'] as $name) {
            $this->assertTrue($names->contains($name), "Falta {$name}");
        }
        $this->assertFalse($names->contains(fn ($n) => str_contains($n, 'delete') || str_contains($n, 'void')));
    }

    public function test_token_in_url_path(): void
    {
        $this->postJson('/api/mcp/'.$this->mcp, ['jsonrpc' => '2.0', 'id' => 7, 'method' => 'ping'])
            ->assertOk()
            ->assertJsonPath('id', 7);
        $this->postJson('/api/mcp/nope', ['jsonrpc' => '2.0', 'id' => 7, 'method' => 'ping'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="http://crm.test/.well-known/oauth-protected-resource/api/mcp/nope", scope="crm"');
    }

    public function test_create_product_needs_confirmation_then_runs_once(): void
    {
        $supplier = Supplier::query()->create(['code' => 'PRV-T', 'name' => 'Proveedor Prueba', 'is_active' => true]);

        [$preview, $isError] = $this->callTool('create_product', [
            'code' => 'test-p-001',
            'name' => 'Producto de prueba',
            'sale_price_with_vat' => 9.99,
            'supplier' => 'Proveedor Prueba',
            'purchase_price' => 3.5,
            'initial_stock' => 5,
        ]);

        $this->assertFalse($isError, json_encode($preview));
        $this->assertSame('needs_confirmation', $preview['status']);
        $this->assertNull(Product::query()->where('code', 'TEST-P-001')->first());

        [$done, $isError] = $this->callTool('confirm_action', ['confirmation_token' => $preview['confirmation_token']]);
        $this->assertFalse($isError, json_encode($done));
        $this->assertSame('done', $done['status']);

        $product = Product::query()->where('code', 'TEST-P-001')->firstOrFail();
        $this->assertEqualsWithDelta(9.99, price_with_vat((float) $product->sale_price_without_vat), 0.01);
        $this->assertSame(5, $product->stockOnHand());
        $this->assertTrue($product->suppliers()->whereKey($supplier->id)->exists());

        [$again, $isError] = $this->callTool('confirm_action', ['confirmation_token' => $preview['confirmation_token']]);
        $this->assertTrue($isError);
        $this->assertSame(5, $product->fresh()->stockOnHand());

        $this->assertDatabaseHas('agent_actions', ['tool' => 'create_product', 'status' => AgentAction::STATUS_DONE, 'channel' => 'mcp']);
    }

    public function test_receive_stock_and_cancel(): void
    {
        $supplier = Supplier::query()->create(['code' => 'PRV-S', 'name' => 'Proveedor Stock', 'is_active' => true]);
        [$created] = $this->callTool('create_product', [
            'code' => 'TEST-S-001', 'name' => 'Stock prueba', 'sale_price_with_vat' => 5.99,
            'supplier' => (string) $supplier->id, 'purchase_price' => 1.2,
        ]);
        $this->callTool('confirm_action', ['confirmation_token' => $created['confirmation_token']]);

        [$preview, $isError] = $this->callTool('receive_stock', ['code' => 'TEST-S-001', 'quantity' => 12]);
        $this->assertFalse($isError, json_encode($preview));
        $this->assertSame(0, Product::query()->where('code', 'TEST-S-001')->first()->stockOnHand());

        [$cancelled] = $this->callTool('cancel_action', ['confirmation_token' => $preview['confirmation_token']]);
        $this->assertSame('cancelled', $cancelled['status']);
        [, $isError] = $this->callTool('confirm_action', ['confirmation_token' => $preview['confirmation_token']]);
        $this->assertTrue($isError);

        [$preview] = $this->callTool('receive_stock', ['code' => 'TEST-S-001', 'quantity' => 12]);
        $this->callTool('confirm_action', ['confirmation_token' => $preview['confirmation_token']]);
        $this->assertSame(12, Product::query()->where('code', 'TEST-S-001')->first()->stockOnHand());

        [$search] = $this->callTool('search_products', ['query' => 'TEST-S-001']);
        $this->assertSame('TEST-S-001', $search['products'][0]['code']);
        $this->assertSame(12, $search['products'][0]['stock']);
    }

    public function test_validation_errors_are_reported_to_the_ai(): void
    {
        [$result, $isError] = $this->callTool('create_product', ['code' => 'X']);
        $this->assertTrue($isError);
        $this->assertStringContainsString('Datos inválidos', $result['error']);
        $this->assertSame(0, AgentAction::query()->count());
    }
}
