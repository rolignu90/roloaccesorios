<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductFamily;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Familias de variantes: los colores de un producto comparten precio, envío, proveedores, etc.
 * Cada variante sigue siendo un Product con su código, stock, código de barras y estado activo.
 */
class ProductFamilyService
{
    /** Campos que se copian a todas las variantes. */
    public const SHARED_FIELDS = [
        'sale_price_without_vat',
        'wholesale_price_without_vat',
        'free_shipping',
        'min_stock',
        'on_demand',
        'unit',
        'weight',
        'description',
    ];

    public const PRICE_FIELDS = ['sale_price_without_vat', 'wholesale_price_without_vat'];

    public const PROMO_FIELDS = [
        'promo_type', 'promo_value', 'promo_active',
        'promo_store', 'promo_store_type', 'promo_store_value',
        'promo_shipping', 'promo_shipping_type', 'promo_shipping_value',
        'promo_web', 'promo_web_type', 'promo_web_value',
    ];

    public const FIELD_LABELS = [
        'sale_price_without_vat' => 'Precio de venta',
        'wholesale_price_without_vat' => 'Precio de mayoreo',
        'free_shipping' => 'Envío gratis',
        'min_stock' => 'Stock mínimo',
        'on_demand' => 'On demand',
        'unit' => 'Unidad',
        'weight' => 'Peso',
        'description' => 'Descripción',
        'suppliers' => 'Proveedores y precio de compra',
    ];

    /**
     * Copia los datos compartidos de $source a las demás variantes de su familia.
     *
     * @param  list<string>  $fields
     * @return int Variantes actualizadas.
     */
    public function propagate(Product $source, array $fields = self::SHARED_FIELDS, bool $suppliers = true, bool $promos = false): int
    {
        $family = $source->product_family_id === null ? null : ProductFamily::query()->find($source->product_family_id);
        if (! $family) {
            return 0;
        }

        $fields = array_values(array_intersect($fields, $family->sharedFields()));
        if ($promos) {
            $fields = [...$fields, ...self::PROMO_FIELDS];
        }
        $suppliers = $suppliers && $family->shares('suppliers');
        if ($fields === [] && ! $suppliers) {
            return 0;
        }

        $values = array_intersect_key($source->getAttributes(), array_flip($fields));
        $supplierRows = $suppliers ? $this->supplierRows($source) : null;

        $siblings = Product::query()
            ->where('product_family_id', $family->id)
            ->whereKeyNot($source->id)
            ->lockForUpdate()
            ->get();

        foreach ($siblings as $sibling) {
            if ($values !== []) {
                $sibling->forceFill($values)->save();
            }
            if ($supplierRows !== null) {
                $sibling->syncSuppliers($supplierRows);
            }
        }

        return $siblings->count();
    }

    /**
     * Grupos de productos sin familia cuyo código solo cambia en el último tramo (ACELE-RA-ACERBIS-A, -N, -R…).
     *
     * @return Collection<int, array{key: string, name: string, products: Collection<int, Product>}>
     */
    public function suggestions(): Collection
    {
        return Product::query()
            ->whereNull('product_family_id')
            ->where('is_active', true)
            ->where('code', 'like', '%-%')
            ->withSum('inventoryLots as stock_on_hand', 'quantity_remaining')
            ->orderBy('code')
            ->get()
            ->groupBy(fn (Product $p) => $this->codeBase($p->code))
            ->filter(fn (Collection $group, string $key) => $group->count() >= 2 && strlen($key) >= 4 && str_contains($key, '-'))
            ->map(fn (Collection $group, string $key) => [
                'key' => $key,
                'name' => $this->commonName($group->pluck('name')),
                'products' => $group->values(),
            ])
            ->values();
    }

    /**
     * Campos compartidos que no coinciden entre los productos, con los valores de cada uno.
     *
     * @param  Collection<int, Product>  $products
     * @param  list<string>|null  $groups  Solo estos grupos de ProductFamily::GROUPS (null = todos).
     * @return array<string, list<array{product_ids: list<int>, label: string}>>
     */
    public function differences(Collection $products, ?array $groups = null): array
    {
        $products->loadMissing('productSuppliers.supplier');
        $groups ??= array_keys(ProductFamily::GROUPS);
        $fields = array_merge([], ...array_map(fn (string $g) => ProductFamily::GROUPS[$g] ?? [], $groups));
        if (in_array('suppliers', $groups, true)) {
            $fields[] = 'suppliers';
        }
        $diffs = [];

        foreach ($fields as $field) {
            $options = $products
                ->groupBy(fn (Product $p) => $field === 'suppliers' ? $this->supplierSignature($p) : json_encode($this->rawValue($p, $field)))
                ->map(fn (Collection $group) => [
                    'product_ids' => $group->pluck('id')->all(),
                    'label' => $this->display($group->first(), $field),
                ])
                ->values()
                ->all();

            if (count($options) > 1) {
                $diffs[$field] = $options;
            }
        }

        return $diffs;
    }

    /**
     * @param  list<int>  $productIds
     * @param  array<string, int>  $choices  campo => id del producto cuyo valor se queda
     * @param  array<int, string|null>  $variants  id del producto => nombre de la variante
     * @param  list<string>|null  $groups  Qué se comparte (null = todo).
     */
    public function create(string $name, array $productIds, array $choices = [], array $variants = [], ?array $groups = null): ProductFamily
    {
        return DB::transaction(function () use ($name, $productIds, $choices, $variants, $groups) {
            $products = Product::query()->whereKey($productIds)->lockForUpdate()->with('productSuppliers')->get();
            if ($products->count() < 2) {
                throw ValidationException::withMessages(['products' => 'Elige al menos dos productos.']);
            }
            $taken = $products->whereNotNull('product_family_id');
            if ($taken->isNotEmpty()) {
                throw ValidationException::withMessages(['products' => 'Ya están en otra familia: '.$taken->pluck('code')->implode(', ').'.']);
            }

            $pick = fn (string $field) => $products->firstWhere('id', (int) ($choices[$field] ?? 0)) ?? $products->first();

            $family = ProductFamily::query()->create([
                'name' => trim($name),
                'shared' => $groups === null ? null : array_values(array_intersect(array_keys(ProductFamily::GROUPS), $groups)),
            ]);

            $values = [];
            foreach ($family->sharedFields() as $field) {
                $values[$field] = $pick($field)->getAttributes()[$field] ?? null;
            }
            $supplierRows = $family->shares('suppliers') ? $this->supplierRows($pick('suppliers')) : null;
            $values['category_id'] = $products->pluck('category_id')->filter()->first();

            foreach ($products as $product) {
                $variant = trim((string) ($variants[$product->id] ?? '')) ?: $this->variantFromName($family->name, $product->name);
                $product->forceFill($values + ['product_family_id' => $family->id, 'variant' => $variant])->save();
                if ($supplierRows !== null) {
                    $product->syncSuppliers($supplierRows);
                }
            }

            return $family;
        });
    }

    /**
     * Nueva variante con los datos compartidos (y promos) de la familia. Sin stock ni códigos de barras.
     */
    public function addVariant(ProductFamily $family, string $code, string $variant, ?string $name = null): Product
    {
        return DB::transaction(function () use ($family, $code, $variant, $name) {
            $reference = $family->products()->with('productSuppliers')->first();
            if (! $reference) {
                throw ValidationException::withMessages(['code' => 'La familia no tiene productos.']);
            }

            $copy = array_intersect_key($reference->getAttributes(), array_flip([...self::SHARED_FIELDS, ...self::PROMO_FIELDS]));
            $product = new Product;
            $product->forceFill($copy + [
                'product_family_id' => $family->id,
                'category_id' => $reference->category_id,
                'code' => strtoupper(trim($code)),
                'name' => trim((string) $name) ?: trim($family->name.' '.$variant),
                'variant' => trim($variant),
                'is_active' => true,
                'is_favorite' => false,
            ])->save();
            $product->syncSuppliers($this->supplierRows($reference));

            return $product;
        });
    }

    public function detach(Product $product): void
    {
        $product->forceFill(['product_family_id' => null, 'variant' => null])->save();
    }

    public function dissolve(ProductFamily $family): void
    {
        DB::transaction(function () use ($family) {
            Product::query()->where('product_family_id', $family->id)->update(['product_family_id' => null, 'variant' => null]);
            $family->delete();
        });
    }

    public function codeBase(string $code): string
    {
        $code = strtoupper(trim($code));
        $cut = strrpos($code, '-');

        return $cut === false ? $code : substr($code, 0, $cut);
    }

    /**
     * @param  Collection<int, string>  $names
     */
    public function commonName(Collection $names): string
    {
        $split = $names->map(fn (string $n) => preg_split('/\s+/', trim($n)) ?: []);
        $common = [];
        foreach ($split->first() ?? [] as $i => $word) {
            if ($split->every(fn (array $words) => isset($words[$i]) && mb_strtolower($words[$i]) === mb_strtolower($word))) {
                $common[] = $word;
            } else {
                break;
            }
        }

        return $common === [] ? (string) $names->first() : implode(' ', $common);
    }

    public function variantFromName(string $familyName, string $productName): ?string
    {
        $family = trim($familyName);
        $name = trim($productName);
        if ($family !== '' && mb_stripos($name, $family) === 0) {
            $rest = trim(mb_substr($name, mb_strlen($family)), " -–·");

            return $rest !== '' ? mb_substr($rest, 0, 60) : null;
        }

        return null;
    }

    /**
     * @return list<array{supplier_id: int, purchase_price: mixed, is_preferred: bool}>
     */
    private function supplierRows(Product $product): array
    {
        return $product->productSuppliers()->orderByDesc('is_preferred')->orderBy('id')->get()
            ->map(fn ($row) => [
                'supplier_id' => $row->supplier_id,
                'purchase_price' => $row->purchase_price,
                'is_preferred' => (bool) $row->is_preferred,
            ])
            ->all();
    }

    private function supplierSignature(Product $product): string
    {
        return $product->productSuppliers
            ->sortBy('supplier_id')
            ->map(fn ($row) => $row->supplier_id.':'.number_format((float) $row->purchase_price, 2).($row->is_preferred ? '*' : ''))
            ->implode('|');
    }

    private function rawValue(Product $product, string $field): mixed
    {
        $value = $product->getAttributes()[$field] ?? null;

        return match ($field) {
            'sale_price_without_vat', 'wholesale_price_without_vat', 'weight' => $value === null ? null : round((float) $value, 3),
            'free_shipping', 'on_demand' => (bool) $value,
            'min_stock' => (int) $value,
            default => $value === null ? null : trim((string) $value),
        };
    }

    private function display(Product $product, string $field): string
    {
        return match ($field) {
            'sale_price_without_vat' => money($product->salePriceWithVat()).' c/IVA',
            'wholesale_price_without_vat' => $product->wholesale_price_without_vat === null ? 'Sin mayoreo' : money($product->wholesalePriceWithVat()).' c/IVA',
            'free_shipping', 'on_demand' => $product->{$field} ? 'Sí' : 'No',
            'weight' => $product->weight === null ? '—' : rtrim(rtrim((string) $product->weight, '0'), '.').' kg',
            'suppliers' => $product->productSuppliers->isEmpty() ? 'Sin proveedores' : $product->productSuppliers
                ->sortByDesc('is_preferred')
                ->map(fn ($row) => ($row->supplier?->name ?? 'Proveedor').' '.money((float) $row->purchase_price).($row->is_preferred ? ' (preferido)' : ''))
                ->implode(' · '),
            'description' => filled($product->description) ? \Illuminate\Support\Str::limit((string) $product->description, 80) : 'Sin descripción',
            default => filled($product->{$field}) ? (string) $product->{$field} : '—',
        };
    }
}
