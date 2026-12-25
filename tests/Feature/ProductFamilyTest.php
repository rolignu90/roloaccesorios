<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductFamily;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FifoInventoryService;
use App\Services\ProductFamilyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductFamilyTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $moto;

    private Supplier $todo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->moto = Supplier::query()->create(['code' => 'MOTOEXP', 'name' => 'MOTO EXPERT SL', 'is_active' => true]);
        $this->todo = Supplier::query()->create(['code' => 'TODO-I', 'name' => 'TODO IMPORT', 'is_active' => true]);
    }

    private function admin(): User
    {
        $role = Role::query()->create(['name' => 'Admin'.uniqid(), 'is_admin' => true, 'permissions' => []]);

        return User::factory()->create(['username' => 'a'.uniqid(), 'role_id' => $role->id, 'is_active' => true, 'must_change_password' => false]);
    }

    private function product(string $code, string $name, float $price = 20.354, array $extra = []): Product
    {
        $product = Product::query()->create($extra + [
            'code' => $code, 'name' => $name, 'unit' => 'unidad', 'sale_price_without_vat' => $price,
            'min_stock' => 5, 'is_active' => true, 'free_shipping' => true,
        ]);
        $product->syncSuppliers([
            ['supplier_id' => $this->moto->id, 'purchase_price' => 15.10, 'is_preferred' => false],
            ['supplier_id' => $this->todo->id, 'purchase_price' => 11.00, 'is_preferred' => true],
        ]);

        return $product;
    }

    /**
     * @return array{0: ProductFamily, 1: Product, 2: Product, 3: Product}
     */
    private function acerbis(): array
    {
        $a = $this->product('ACELE-RA-ACERBIS-A', 'ACELERADOR 1/4 ACERBIS AZUL');
        $n = $this->product('ACELE-RA-ACERBIS-N', 'ACELERADOR 1/4 ACERBIS NEGRO');
        $r = $this->product('ACELE-RA-ACERBIS-R', 'ACELERADOR 1/4 ACERBIS ROJO');
        $family = app(ProductFamilyService::class)->create('ACELERADOR 1/4 ACERBIS', [$a->id, $n->id, $r->id]);

        return [$family, $a->fresh(), $n->fresh(), $r->fresh()];
    }

    public function test_suggests_and_creates_family_choosing_differences(): void
    {
        $a = $this->product('ACELE-RA-ACERBIS-A', 'ACELERADOR 1/4 ACERBIS AZUL');
        $t = $this->product('ACELE-RA-ACERBIS-TORNA', 'ACELERADOR 1/4 ACERBIS TORNASOL', 17.70, ['free_shipping' => false]);
        $t->syncSuppliers([['supplier_id' => $this->moto->id, 'purchase_price' => 14, 'is_preferred' => true]]);
        $this->product('OTRO-1', 'Otra cosa');

        $service = app(ProductFamilyService::class);
        $suggestion = $service->suggestions()->firstWhere('key', 'ACELE-RA-ACERBIS');
        $this->assertSame('ACELERADOR 1/4 ACERBIS', $suggestion['name']);
        $this->assertCount(2, $suggestion['products']);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('inventory.families.index'))->assertOk()->assertSee('Revisar y crear');
        $this->actingAs($admin)->get(route('inventory.families.create', ['products' => [$a->id, $t->id], 'name' => $suggestion['name']]))
            ->assertOk()->assertSee('Precio de venta')->assertSee('Proveedores y precio de compra')->assertSee('TORNASOL');

        $this->actingAs($admin)->post(route('inventory.families.store'), [
            'name' => 'ACELERADOR 1/4 ACERBIS',
            'products' => [$a->id, $t->id],
            'choices' => ['sale_price_without_vat' => $a->id, 'free_shipping' => $a->id, 'suppliers' => $a->id],
            'variants' => [$a->id => 'AZUL', $t->id => 'TORNASOL'],
        ])->assertRedirect();

        $t->refresh();
        $this->assertNotNull($t->product_family_id);
        $this->assertSame('TORNASOL', $t->variant);
        $this->assertSame('ACELERADOR 1/4 ACERBIS TORNASOL', $t->name);
        $this->assertEquals(23.00, $t->salePriceWithVat());
        $this->assertTrue($t->free_shipping);
        $this->assertSame(2, $t->productSuppliers()->count());
        $this->assertEmpty($service->suggestions()->firstWhere('key', 'ACELE-RA-ACERBIS'));
    }

    public function test_editing_one_variant_updates_the_family_but_not_its_own_fields(): void
    {
        [$family, $a, $n, $r] = $this->acerbis();
        $base = [
            'code' => $a->code, 'name' => $a->name, 'unit' => 'unidad', 'sale_price_with_vat' => 25, 'min_stock' => 3,
            'free_shipping' => '0', 'is_active' => '1',
            'suppliers' => [['supplier_id' => $this->todo->id, 'purchase_price' => 10.50, 'is_preferred' => '1']],
            'promo_store' => '1', 'promo_store_type' => 'amount', 'promo_store_value' => 21,
        ];

        $this->actingAs($this->admin())->put(route('inventory.products.update', $a), $base)
            ->assertSessionHas('success', fn ($m) => str_contains($m, '2 variantes'));

        foreach ([$n, $r] as $sibling) {
            $sibling->refresh();
            $this->assertEquals(25.00, $sibling->salePriceWithVat());
            $this->assertFalse($sibling->free_shipping);
            $this->assertSame(3, $sibling->min_stock);
            $this->assertSame([$this->todo->id], $sibling->productSuppliers()->pluck('supplier_id')->all());
            $this->assertEquals(10.50, (float) $sibling->productSuppliers()->first()->purchase_price);
            $this->assertFalse($sibling->hasActivePromo());
            $this->assertStringContainsString($sibling->variant, $sibling->name);
        }

        $this->actingAs($this->admin())->put(route('inventory.products.update', $a), ['promo_family' => '1'] + $base);
        $this->assertTrue($n->fresh()->hasActivePromo());
        $this->assertEquals(21, (float) $r->fresh()->promo_store_value);
    }

    public function test_bulk_prices_propagate_and_reject_conflicts(): void
    {
        [$family, $a, $n, $r] = $this->acerbis();
        $row = fn (Product $p, float $price) => ['id' => $p->id, 'sale_price_with_vat' => $price, 'wholesale_price_with_vat' => null];

        $this->actingAs($this->admin())->put(route('inventory.products.bulk-prices.update'), [
            'products' => [$row($a, 26), $row($n, 23)],
        ])->assertSessionHasNoErrors();
        $this->assertEquals(26.00, $n->fresh()->salePriceWithVat());
        $this->assertEquals(26.00, $r->fresh()->salePriceWithVat());

        $this->actingAs($this->admin())->put(route('inventory.products.bulk-prices.update'), [
            'products' => [$row($a, 30), $row($n, 31)],
        ])->assertSessionHasErrors('products');
        $this->assertEquals(26.00, $a->fresh()->salePriceWithVat());
    }

    public function test_free_shipping_page_and_stock_receipt_reach_the_family(): void
    {
        [$family, $a, $n, $r] = $this->acerbis();
        $admin = $this->admin();

        $this->actingAs($admin)->delete(route('inventory.free-shipping.destroy', $a));
        $this->assertFalse($r->fresh()->free_shipping);
        $this->actingAs($admin)->post(route('inventory.free-shipping.store'), ['product_ids' => [$n->id]]);
        $this->assertTrue($a->fresh()->free_shipping);

        app(FifoInventoryService::class)->receiveStock([
            'product_id' => $a->id, 'supplier_id' => $this->moto->id, 'quantity' => 4, 'purchase_price' => 14.25, 'received_at' => now(),
        ]);
        $this->assertSame(4, (int) $a->fresh()->inventoryLots()->sum('quantity_remaining'));
        $this->assertSame(0, (int) $r->fresh()->inventoryLots()->sum('quantity_remaining'));
        $this->assertEquals(14.25, (float) $r->productSuppliers()->where('supplier_id', $this->moto->id)->value('purchase_price'));
    }

    public function test_add_variant_attach_detach_and_dissolve(): void
    {
        [$family, $a, $n, $r] = $this->acerbis();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('inventory.families.show', $family))->assertOk()->assertSee('AZUL')->assertSee('Agregar color');
        $this->actingAs($admin)->post(route('inventory.families.variants.store', $family), ['variant' => 'VERDE', 'code' => 'acele-ra-acerbis-v'])
            ->assertRedirect();
        $green = Product::query()->where('code', 'ACELE-RA-ACERBIS-V')->firstOrFail();
        $this->assertSame('ACELERADOR 1/4 ACERBIS VERDE', $green->name);
        $this->assertEquals(23.00, $green->salePriceWithVat());
        $this->assertSame(2, $green->productSuppliers()->count());
        $this->assertSame(0, (int) $green->inventoryLots()->sum('quantity_remaining'));

        $loose = $this->product('ACELE-RA-ACERBIS-TORNA', 'ACELERADOR 1/4 ACERBIS TORNASOL', 15);
        $this->actingAs($admin)->get(route('inventory.families.merge', [$family, 'product' => $loose->id]))->assertOk()->assertSee('TORNASOL');
        $this->actingAs($admin)->post(route('inventory.families.merge.store', $family), ['product_id' => $loose->id, 'variant' => 'TORNASOL', 'keep' => 'family']);
        $this->assertSame($family->id, $loose->fresh()->product_family_id);
        $this->assertEquals(23.00, $loose->fresh()->salePriceWithVat());

        $this->actingAs($admin)->delete(route('inventory.families.detach', [$family, $r]));
        $this->assertNull($r->fresh()->product_family_id);

        $this->actingAs($admin)->get(route('inventory.products.show', $a))->assertOk()->assertSee('VERDE');
        $this->actingAs($admin)->get(route('inventory.products.edit', $a))->assertOk()->assertSee('se aplican también');
        $this->actingAs($admin)->get(route('inventory.products.index'))->assertOk()->assertSee('Familia · 4 variantes');

        $this->actingAs($admin)->delete(route('inventory.families.destroy', $family));
        $this->assertNull($a->fresh()->product_family_id);
        $this->assertEquals(23.00, $a->fresh()->salePriceWithVat());
        $this->assertSame(0, ProductFamily::query()->count());
    }

    public function test_family_can_keep_price_suppliers_and_shipping_per_variant(): void
    {
        $red = $this->product('ESPE-DR', 'ESPEJO ALERON DIAMANTE ROJO', 14.159);
        $black = $this->product('ESPE-DN', 'ESPEJO ALERON DIAMANTE NEGRO', 9.726, ['free_shipping' => false]);
        $black->syncSuppliers([['supplier_id' => $this->todo->id, 'purchase_price' => 7, 'is_preferred' => true]]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('inventory.families.index'))->assertOk()->assertSee('Crear familia a mano');
        $this->actingAs($admin)->get(route('inventory.families.create', ['products' => [$red->id, $black->id]]))
            ->assertOk()->assertSee('ESPEJO ALERON DIAMANTE')->assertSee('Precio de venta y mayoreo');

        $this->actingAs($admin)->post(route('inventory.families.store'), [
            'name' => 'ESPEJO ALERON DIAMANTE',
            'products' => [$red->id, $black->id],
            'shared_present' => '1',
            'shared' => ['stock', 'details'],
            'choices' => ['sale_price_without_vat' => $red->id, 'suppliers' => $red->id],
        ])->assertRedirect();
        $family = ProductFamily::query()->firstOrFail();
        $this->assertSame(['stock', 'details'], $family->sharedGroups());
        $this->assertEquals(10.99, $black->fresh()->salePriceWithVat());
        $this->assertSame([$this->todo->id], $black->productSuppliers()->pluck('supplier_id')->all());

        $this->actingAs($admin)->put(route('inventory.products.update', $red), [
            'code' => $red->code, 'name' => $red->name, 'unit' => 'unidad', 'sale_price_with_vat' => 17, 'min_stock' => 2,
            'free_shipping' => '0', 'is_active' => '1',
            'suppliers' => [['supplier_id' => $this->moto->id, 'purchase_price' => 7.47, 'is_preferred' => '1']],
        ]);
        $black->refresh();
        $this->assertEquals(10.99, $black->salePriceWithVat());
        $this->assertSame(2, $black->min_stock);
        $this->assertFalse($black->free_shipping);
        $this->assertSame([$this->todo->id], $black->productSuppliers()->pluck('supplier_id')->all());

        $this->actingAs($admin)->post(route('inventory.free-shipping.store'), ['product_ids' => [$black->id]]);
        $this->assertFalse($red->fresh()->free_shipping);

        $this->actingAs($admin)->put(route('inventory.products.bulk-prices.update'), ['products' => [
            ['id' => $red->id, 'sale_price_with_vat' => 18, 'wholesale_price_with_vat' => null],
            ['id' => $black->id, 'sale_price_with_vat' => 12, 'wholesale_price_with_vat' => null],
        ]])->assertSessionHasNoErrors();
        $this->assertEquals(12.00, $black->fresh()->salePriceWithVat());

        $this->actingAs($admin)->get(route('inventory.families.show', $family))->assertOk()->assertSee('$18.00')->assertSee('$12.00');
        $this->actingAs($admin)->put(route('inventory.families.update', $family), ['name' => $family->name, 'shared_present' => '1', 'shared' => ['price']]);
        $this->assertSame(['price'], $family->fresh()->sharedGroups());
    }

    public function test_ai_tools_see_family_and_variant(): void
    {
        [$family, $a, $n] = $this->acerbis();
        $ctx = \App\Agent\ToolContext::assistant($this->admin());

        $search = app(\App\Agent\Tools\SearchProductsTool::class)->run(['query' => 'acelerador acerbis'], $ctx);
        $this->assertSame(3, $search['count']);
        $this->assertSame('ACELERADOR 1/4 ACERBIS', $search['products'][0]['family']);
        $this->assertContains($search['products'][0]['variant'], ['AZUL', 'NEGRO', 'ROJO']);

        $detail = app(\App\Agent\Tools\GetProductTool::class)->run(['code' => $a->code], $ctx);
        $this->assertSame('AZUL', $detail['family']['variant']);
        $this->assertCount(3, $detail['family']['variants']);

        $loose = $this->product('SUELTO-1', 'Producto suelto');
        $this->assertArrayNotHasKey('family', app(\App\Agent\Tools\SearchProductsTool::class)->run(['query' => 'SUELTO-1'], $ctx)['products'][0]);

        $tool = app(\App\Agent\Tools\UpdateProductTool::class);
        $this->assertStringContainsString('2 variantes', $tool->preview(['code' => $a->code, 'sale_price_with_vat' => 27], $ctx)['summary']);
        $tool->run(['code' => $a->code, 'sale_price_with_vat' => 27], $ctx);
        $this->assertEquals(27.00, $n->fresh()->salePriceWithVat());
    }

    public function test_viewers_cannot_change_families(): void
    {
        [$family, $a] = $this->acerbis();
        $role = Role::query()->create(['name' => 'Ver'.uniqid(), 'is_admin' => false, 'permissions' => ['inventory.view']]);
        $viewer = User::factory()->create(['username' => 'v'.uniqid(), 'role_id' => $role->id, 'is_active' => true, 'must_change_password' => false]);

        $this->actingAs($viewer)->get(route('inventory.families.show', $family))->assertOk()->assertDontSee('Agregar color');
        $this->actingAs($viewer)->delete(route('inventory.families.destroy', $family))->assertForbidden();
        $this->actingAs($viewer)->post(route('inventory.families.variants.store', $family), ['variant' => 'X', 'code' => 'X-1'])->assertForbidden();
        $this->assertNotNull($family->fresh());
    }
}
