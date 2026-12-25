<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Role;
use App\Models\Seller;
use App\Models\ShippingCarrier;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FifoInventoryService;
use App\Services\ProductFamilyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EcommerceStoreApiTest extends TestCase
{
    use RefreshDatabase;

    private ShippingCarrier $carrier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ecommerce.api_token' => 'test-store-token', 'ecommerce.seller_code' => 'WEB', 'ecommerce.default_shipping_amount' => 3]);
        Seller::query()->create(['code' => 'WEB', 'sale_prefix' => 'W-', 'name' => 'Tienda web', 'is_active' => true]);
        $this->carrier = ShippingCarrier::query()->firstOrCreate(['code' => 'EXPRESS-T'], ['name' => 'Express', 'shipping_cost' => 2.5, 'is_active' => true]);
        config(['ecommerce.carrier_id' => $this->carrier->id]);
    }

    private function api(): array
    {
        return ['Authorization' => 'Bearer test-store-token', 'Accept' => 'application/json'];
    }

    private function product(string $code, string $name, int $stock = 0, array $extra = []): Product
    {
        $product = Product::query()->create($extra + [
            'code' => $code, 'name' => $name, 'unit' => 'unidad', 'sale_price_without_vat' => 10,
            'min_stock' => 1, 'is_active' => true,
        ]);
        if ($stock > 0) {
            $supplier = Supplier::query()->firstOrCreate(['code' => 'SUP-T'], ['name' => 'Proveedor test', 'is_active' => true]);
            $product->syncSuppliers([['supplier_id' => $supplier->id, 'purchase_price' => 5, 'is_preferred' => true]]);
            app(FifoInventoryService::class)->receiveStock([
                'product_id' => $product->id, 'supplier_id' => $supplier->id, 'quantity' => $stock, 'purchase_price' => 5, 'received_at' => now(),
            ]);
        }

        return $product;
    }

    private function admin(): User
    {
        $role = Role::query()->create(['name' => 'Admin'.uniqid(), 'is_admin' => true, 'permissions' => []]);

        return User::factory()->create(['username' => 'a'.uniqid(), 'role_id' => $role->id, 'is_active' => true, 'must_change_password' => false]);
    }

    private function order(array $items, string $id = 'WEB-1'): array
    {
        return [
            'external_order_id' => $id,
            'payment_method' => 'cash',
            'shipping_carrier_id' => $this->carrier->id,
            'customer' => ['name' => 'Ana Pérez', 'phone' => '7777-1111', 'address' => 'Col. Escalón', 'department' => 'San Salvador', 'municipality' => 'San Salvador'],
            'items' => $items,
        ];
    }

    public function test_photos_upload_resize_reorder_and_delete(): void
    {
        Storage::fake('public');
        $product = $this->product('FOTO-1', 'Producto con fotos');
        $this->actingAs($this->admin());

        $this->post(route('inventory.products.images.store', $product), [
            'photos' => [UploadedFile::fake()->image('a.jpg', 3000, 2000), UploadedFile::fake()->image('b.png', 400, 400)],
        ])->assertRedirect()->assertSessionHas('success');

        $images = $product->images()->get();
        $this->assertCount(2, $images);
        Storage::disk('public')->assertExists($images[0]->path);
        $this->assertStringEndsWith('.webp', $images[0]->path);
        [$width] = getimagesizefromstring(Storage::disk('public')->get($images[0]->path));
        $this->assertSame(1600, $width);

        $this->post(route('inventory.products.images.primary', [$product, $images[1]]))->assertRedirect();
        $this->assertSame($images[1]->id, $product->images()->first()->id);

        $this->get(route('inventory.products.show', $product))->assertOk()->assertSee('Fotos para la tienda')->assertSee('Hacer principal');

        $this->delete(route('inventory.products.images.destroy', [$product, $images[0]]))->assertRedirect();
        Storage::disk('public')->assertMissing($images[0]->path);
        $this->assertCount(1, $product->images()->get());

        $other = $this->product('FOTO-2', 'Otro');
        $this->delete(route('inventory.products.images.destroy', [$other, $images[1]]))->assertNotFound();
    }

    public function test_catalog_exposes_photos_family_variant_and_store_settings(): void
    {
        Storage::fake('public');
        $azul = $this->product('ACE-T-A', 'ACELERADOR AZUL', 3);
        $rojo = $this->product('ACE-T-R', 'ACELERADOR ROJO');
        app(ProductFamilyService::class)->create('ACELERADOR', [$azul->id, $rojo->id], [], [$azul->id => 'AZUL', $rojo->id => 'ROJO']);
        $azul->images()->create(['path' => 'products/1/x.webp', 'position' => 0]);

        $this->getJson('/api/ecommerce/v1/products')->assertUnauthorized();

        $row = collect($this->withHeaders($this->api())->getJson('/api/ecommerce/v1/products')->assertOk()->json('data'))->firstWhere('code', 'ACE-T-A');
        $this->assertSame('ACELERADOR', $row['family']['name']);
        $this->assertSame('AZUL', $row['variant']);
        $this->assertSame(3, $row['stock']);
        $this->assertSame(0, $row['sold']);
        $this->assertStringEndsWith('/storage/products/1/x.webp', $row['images'][0]);

        $this->withHeaders($this->api())->getJson('/api/ecommerce/v1/settings')
            ->assertOk()->assertJson(['shipping_amount' => 3, 'carrier_id' => $this->carrier->id]);
        $geo = $this->withHeaders($this->api())->getJson('/api/ecommerce/v1/geo')->assertOk()->json('data');
        $this->assertContains('San Salvador', array_column($geo, 'name'));
    }

    public function test_catalog_reports_units_sold_ignoring_voided_and_returned_sales(): void
    {
        $product = $this->product('KIT-T', 'KIT', 5);
        $customer = Customer::query()->create(['code' => 'C-T', 'name' => 'Cliente prueba']);
        foreach (['confirmed' => 2, 'delivered' => 3, 'voided' => 7, 'returned' => 4] as $status => $quantity) {
            $sale = Sale::query()->create(['number' => 'T-'.$status, 'customer_id' => $customer->id, 'sold_at' => now(), 'status' => $status]);
            $sale->items()->create(['product_id' => $product->id, 'quantity' => $quantity, 'unit_price_without_vat' => 10, 'line_subtotal' => 20, 'line_vat' => 2.6, 'line_total' => 22.6]);
        }

        $row = collect($this->withHeaders($this->api())->getJson('/api/ecommerce/v1/products')->assertOk()->json('data'))->firstWhere('code', 'KIT-T');
        $this->assertSame(5, $row['sold']);
    }

    public function test_online_store_contact_settings_are_editable_and_exposed(): void
    {
        $this->withHeaders($this->api())->getJson('/api/ecommerce/v1/settings')->assertJson(['sales_mode' => 'whatsapp', 'whatsapp' => null, 'transfer_instructions' => null]);

        $this->actingAs($this->admin());
        $this->get(route('settings.online-store.edit'))->assertOk()->assertSee('Tienda en línea')->assertSee('Comprar por WhatsApp');
        $this->put(route('settings.online-store.update'), ['pay_whatsapp' => '1', 'whatsapp' => '1234'])->assertSessionHasErrors('whatsapp');
        $this->put(route('settings.online-store.update'), ['pay_whatsapp' => '1', 'whatsapp' => ''])->assertSessionHasErrors('whatsapp');
        $this->put(route('settings.online-store.update'), [
            'pay_whatsapp' => '1',
            'whatsapp' => '+503 7336 1098',
            'transfer_instructions' => "Banco X\nCuenta 123",
            'instagram' => 'https://instagram.com/roloaccesorios',
            'address' => 'Av. Bernal, Local 57-B, Mejicanos',
            'waze_url' => 'https://waze.com/ul/hd9b',
        ])->assertSessionHas('success');

        $this->get(route('settings.online-store.edit'))->assertSee('7336-1098');
        $this->withHeaders($this->api())->getJson('/api/ecommerce/v1/settings')->assertJson([
            'whatsapp' => '50373361098',
            'transfer_instructions' => "Banco X\nCuenta 123",
            'instagram' => 'https://instagram.com/roloaccesorios',
            'facebook' => null,
            'address' => 'Av. Bernal, Local 57-B, Mejicanos',
            'hours' => null,
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query=Av.%20Bernal%2C%20Local%2057-B%2C%20Mejicanos',
            'waze_url' => 'https://waze.com/ul/hd9b',
        ]);
        $this->put(route('settings.online-store.update'), ['pay_whatsapp' => '1', 'whatsapp' => '73361098', 'maps_url' => 'no-es-url'])
            ->assertSessionHasErrors('maps_url');

        $this->put(route('settings.online-store.update'), ['pay_cash' => '1', 'pay_transfer' => '1', 'whatsapp' => ''])->assertSessionHas('success');
        $this->withHeaders($this->api())->getJson('/api/ecommerce/v1/settings')->assertJson([
            'sales_mode' => 'cart',
            'payment_methods' => ['cash', 'transfer'],
            'whatsapp' => null,
            'instagram' => null,
        ]);

        $this->put(route('settings.online-store.update'), ['whatsapp' => ''])->assertSessionHasErrors('pay_whatsapp');
    }

    public function test_orders_check_stock_and_crm_decides_shipping(): void
    {
        $this->enableCheckout(['cash', 'transfer']);
        $inStock = $this->product('STK-1', 'Con stock', 5);
        $this->product('STK-0', 'Agotado');
        $this->product('DEM-1', 'Bajo pedido', 0, ['on_demand' => true]);
        $free = $this->product('FREE-1', 'Envío gratis', 2, ['free_shipping' => true]);

        $this->withHeaders($this->api())->postJson('/api/ecommerce/v1/orders', $this->order([['product_code' => 'STK-0', 'quantity' => 1]], 'WEB-NO'))
            ->assertStatus(422)->assertJsonValidationErrors('items');

        $paid = $this->withHeaders($this->api())->postJson('/api/ecommerce/v1/orders', $this->order([
            ['product_code' => 'STK-1', 'quantity' => 2],
            ['product_code' => 'DEM-1', 'quantity' => 1],
        ]) + ['shipping_amount' => 0])->assertCreated()->json('data');
        $this->assertEquals(3.0, $paid['shipping_amount']);
        $this->assertSame(3, $inStock->fresh()->stockOnHand());

        $gratis = $this->withHeaders($this->api())->postJson('/api/ecommerce/v1/orders', $this->order([['product_code' => 'FREE-1', 'quantity' => 1]], 'WEB-2'))
            ->assertCreated()->json('data');
        $this->assertEquals(0.0, $gratis['shipping_amount']);
        $this->assertSame(1, $free->fresh()->stockOnHand());

        $this->withHeaders($this->api())->postJson('/api/ecommerce/v1/orders', $this->order([['product_code' => 'FREE-1', 'quantity' => 1]], 'WEB-2'))
            ->assertOk();
        $this->assertSame(1, $free->fresh()->stockOnHand());
    }

    public function test_card_orders_are_accepted_and_listed_in_settings(): void
    {
        $this->enableCheckout(['cash', 'transfer', 'card']);
        $product = $this->product('CARD-1', 'Pago con tarjeta', 2);

        $this->withHeaders($this->api())->getJson('/api/ecommerce/v1/settings')
            ->assertOk()
            ->assertJson(['payment_methods' => ['cash', 'transfer', 'card']]);

        $cardOrder = $this->order([['product_code' => 'CARD-1', 'quantity' => 1]], 'WEB-CARD');
        $cardOrder['payment_method'] = 'card';
        $this->withHeaders($this->api())->postJson('/api/ecommerce/v1/orders', $cardOrder)
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'card');

        $this->assertSame('card', Sale::query()->where('external_order_id', 'WEB-CARD')->value('payment_method'));
        $this->assertSame(1, $product->fresh()->stockOnHand());

        $this->enableCheckout(['cash']);
        $this->withHeaders($this->api())->postJson('/api/ecommerce/v1/orders', $cardOrder)
            ->assertStatus(422)
            ->assertJsonValidationErrors('payment_method');
    }

    /** @param  list<string>  $methods */
    private function enableCheckout(array $methods): void
    {
        AppSetting::put([
            'store.sales_mode' => 'cart',
            'store.pay_whatsapp' => '0',
            'store.pay_cash' => in_array('cash', $methods, true) ? '1' : '0',
            'store.pay_transfer' => in_array('transfer', $methods, true) ? '1' : '0',
            'store.pay_card' => in_array('card', $methods, true) ? '1' : '0',
        ]);
    }
}
