<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\ProductFamilyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $role = Role::query()->create(['name' => 'Admin'.uniqid(), 'is_admin' => true, 'permissions' => []]);

        return User::factory()->create(['username' => 'a'.uniqid(), 'role_id' => $role->id, 'is_active' => true, 'must_change_password' => false]);
    }

    private function product(string $code, string $name): Product
    {
        return Product::query()->create([
            'code' => $code, 'name' => $name, 'unit' => 'unidad', 'sale_price_without_vat' => 10, 'min_stock' => 1, 'is_active' => true,
        ]);
    }

    public function test_two_level_tree_with_unique_slugs(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('inventory.categories.store'), ['name' => 'Motos', 'sort_order' => 1])->assertRedirect();
        $motos = Category::query()->where('name', 'Motos')->firstOrFail();
        $this->assertSame('motos', $motos->slug);

        $this->post(route('inventory.categories.store'), ['name' => 'Espejos', 'parent_id' => $motos->id])->assertRedirect();
        $espejos = Category::query()->where('name', 'Espejos')->firstOrFail();
        $this->assertSame($motos->id, $espejos->parent_id);

        $this->post(route('inventory.categories.store'), ['name' => 'Retrovisores', 'parent_id' => $espejos->id])
            ->assertSessionHasErrors('parent_id');
        $this->put(route('inventory.categories.update', $motos), ['name' => 'Motos', 'parent_id' => $motos->id])
            ->assertSessionHasErrors('parent_id');

        $carro = Category::query()->create(['name' => 'Carro']);
        Category::query()->create(['name' => 'Espejos', 'parent_id' => $carro->id]);
        $this->assertSame('espejos-2', Category::query()->where('parent_id', $carro->id)->value('slug'));

        $this->delete(route('inventory.categories.destroy', $motos))->assertSessionHasErrors('category');
        $this->get(route('inventory.categories.index', ['category' => $espejos->id]))->assertOk()->assertSee('Motos › Espejos');
    }

    public function test_assigning_one_variant_moves_the_whole_family(): void
    {
        $this->actingAs($this->admin());
        $motos = Category::query()->create(['name' => 'Motos']);
        $espejos = Category::query()->create(['name' => 'Espejos', 'parent_id' => $motos->id]);

        $azul = $this->product('ESP-A', 'ESPEJO AZUL');
        $rojo = $this->product('ESP-R', 'ESPEJO ROJO');
        $solo = $this->product('SOLO-1', 'OTRO');
        app(ProductFamilyService::class)->create('ESPEJO', [$azul->id, $rojo->id]);

        $this->get(route('inventory.categories.index', ['category' => $espejos->id]))->assertOk()->assertSee('2 variantes');

        $this->post(route('inventory.categories.products.store', $espejos), ['product_ids' => [$azul->id]])->assertRedirect();
        $this->assertSame($espejos->id, $rojo->fresh()->category_id);
        $this->assertNull($solo->fresh()->category_id);

        $this->delete(route('inventory.categories.products.destroy', [$espejos, $rojo]))->assertRedirect();
        $this->assertNull($azul->fresh()->category_id);

        $this->put(route('inventory.products.update', $azul), [
            'code' => 'ESP-A', 'name' => 'ESPEJO AZUL', 'unit' => 'unidad', 'sale_price_with_vat' => 11.3, 'min_stock' => 1, 'category_id' => $motos->id,
        ])->assertRedirect();
        $this->assertSame($motos->id, $rojo->fresh()->category_id);

        $this->delete(route('inventory.categories.destroy', $espejos))->assertRedirect();
        $this->assertSame($motos->id, $rojo->fresh()->category_id);
    }

    public function test_store_api_exposes_category_and_parent(): void
    {
        config(['ecommerce.api_token' => 'test-store-token']);
        $motos = Category::query()->create(['name' => 'Motos', 'sort_order' => 1]);
        $espejos = Category::query()->create(['name' => 'Espejos', 'parent_id' => $motos->id, 'sort_order' => 3]);
        $product = $this->product('ESP-1', 'ESPEJO');
        $product->assignCategory($espejos->id);
        $this->product('SIN-1', 'SIN CATEGORIA');

        $rows = collect($this->withHeaders(['Authorization' => 'Bearer test-store-token', 'Accept' => 'application/json'])
            ->getJson('/api/ecommerce/v1/products')->assertOk()->json('data'))->keyBy('code');

        $this->assertSame(['id' => $espejos->id, 'name' => 'Espejos', 'slug' => 'espejos', 'sort_order' => 3,
            'parent' => ['id' => $motos->id, 'name' => 'Motos', 'slug' => 'motos', 'sort_order' => 1]], $rows['ESP-1']['category']);
        $this->assertNull($rows['SIN-1']['category']);
    }

    public function test_deactivated_category_hides_its_products_from_the_store(): void
    {
        config(['ecommerce.api_token' => 'test-store-token']);
        $this->actingAs($this->admin());
        $navidad = Category::query()->create(['name' => 'Navidad']);
        $luces = Category::query()->create(['name' => 'Luces', 'parent_id' => $navidad->id]);
        $motos = Category::query()->create(['name' => 'Motos']);
        $this->product('NAV-1', 'ARBOLITO')->assignCategory($navidad->id);
        $this->product('NAV-2', 'SERIE LED')->assignCategory($luces->id);
        $this->product('MOTO-1', 'ESPEJO')->assignCategory($motos->id);
        $this->product('SIN-1', 'SIN CATEGORIA');
        $api = fn () => collect($this->withHeaders(['Authorization' => 'Bearer test-store-token', 'Accept' => 'application/json'])
            ->getJson('/api/ecommerce/v1/products')->assertOk()->json('data'))->pluck('code')->sort()->values()->all();

        $this->get(route('settings.online-store.categories'))->assertOk()->assertSeeInOrder(['Motos', 'Navidad', 'Luces']);

        $this->patch(route('settings.online-store.categories.toggle', $navidad))->assertRedirect(route('settings.online-store.categories'));
        $this->assertFalse($navidad->fresh()->is_active);
        $this->assertSame(['MOTO-1', 'SIN-1'], $api());
        $this->withHeaders(['Authorization' => 'Bearer test-store-token'])->getJson('/api/ecommerce/v1/products/NAV-2')->assertNotFound();
        $this->get(route('settings.online-store.categories'))->assertSee('Oculta por Navidad');
        $this->get(route('inventory.categories.index', ['category' => $luces->id]))->assertOk()->assertSee('su principal «Navidad» está desactivada', false);

        $this->patch(route('settings.online-store.categories.toggle', $navidad))->assertRedirect();
        $this->patch(route('settings.online-store.categories.toggle', $luces))->assertRedirect();
        $this->assertSame(['MOTO-1', 'NAV-1', 'SIN-1'], $api());
        $this->assertSame(4, Product::query()->where('is_active', true)->count());
    }
}
