<?php

namespace App\Agent\Tools;

use App\Agent\Tool;
use App\Agent\ToolContext;
use App\Agent\ToolException;
use App\Agent\Tools\Concerns\ResolvesCatalog;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Services\ProductFamilyService;
use Illuminate\Support\Facades\DB;

class UpdateProductTool extends Tool
{
    use ResolvesCatalog;

    private const FIELDS = ['name', 'description', 'unit', 'min_stock', 'is_active', 'on_demand', 'free_shipping'];

    public function name(): string
    {
        return 'update_product';
    }

    public function description(): string
    {
        return 'Cambia datos de un producto existente: nombre, precio de venta con IVA, mayoreo, mínimo de stock, activo, bajo pedido, envío gratis, o el costo con un proveedor (si el proveedor no estaba ligado, lo agrega). Solo manda los campos que cambian.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'code' => ['type' => 'string'],
                'name' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'unit' => ['type' => 'string'],
                'sale_price_with_vat' => ['type' => 'number'],
                'wholesale_price_with_vat' => ['type' => 'number'],
                'min_stock' => ['type' => 'integer'],
                'is_active' => ['type' => 'boolean'],
                'on_demand' => ['type' => 'boolean'],
                'free_shipping' => ['type' => 'boolean'],
                'supplier' => ['type' => 'string', 'description' => 'Proveedor cuyo costo cambia.'],
                'purchase_price' => ['type' => 'number', 'description' => 'Nuevo costo en USD con ese proveedor.'],
                'make_preferred' => ['type' => 'boolean', 'description' => 'Marcar ese proveedor como el preferido.'],
            ],
            'required' => ['code'],
        ];
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'unit' => ['sometimes', 'string', 'max:30'],
            'sale_price_with_vat' => ['sometimes', 'numeric', 'min:0', 'max:100000'],
            'wholesale_price_with_vat' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100000'],
            'min_stock' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'on_demand' => ['sometimes', 'boolean'],
            'free_shipping' => ['sometimes', 'boolean'],
            'supplier' => ['sometimes', 'string', 'max:120', 'required_with:purchase_price,make_preferred'],
            'purchase_price' => ['sometimes', 'numeric', 'min:0', 'max:100000', 'required_with:supplier'],
            'make_preferred' => ['sometimes', 'boolean'],
        ];
    }

    public function permission(): string
    {
        return 'inventory.manage';
    }

    public function mutates(): bool
    {
        return true;
    }

    public function preview(array $args, ToolContext $ctx): array
    {
        $product = $this->productByCode($args['code']);
        $changes = $this->changes($product, $args);
        $supplierChange = $this->supplierChange($product, $args);

        if ($changes === [] && $supplierChange === null) {
            throw new ToolException("No hay nada que cambiar en {$product->code}.");
        }

        $lines = [];
        foreach ($changes as $field => [$from, $to]) {
            $label = [
                'name' => 'nombre', 'description' => 'descripción', 'unit' => 'unidad', 'min_stock' => 'stock mínimo',
                'is_active' => 'activo', 'on_demand' => 'on demand', 'free_shipping' => 'envío gratis',
            ][$field] ?? $field;
            $lines[] = $label.': '.$this->show($from).' → '.$this->show($to);
        }
        if ($supplierChange) {
            $lines[] = $supplierChange['label'];
        }
        $siblings = $this->familySiblings($product, $changes, $supplierChange);
        if ($siblings > 0) {
            $lines[] = "también se aplica a {$siblings} variante".($siblings === 1 ? '' : 's').' de la familia «'.$product->family?->name.'»';
        }

        return [
            'summary' => "Cambiar {$product->code} «{$product->name}»: ".implode('; ', $lines).'.',
            'details' => ['changes' => $lines],
        ];
    }

    public function run(array $args, ToolContext $ctx): array
    {
        $product = $this->productByCode($args['code']);
        $changes = $this->changes($product, $args);
        $supplierChange = $this->supplierChange($product, $args);
        if ($changes === [] && $supplierChange === null) {
            throw new ToolException("No hay nada que cambiar en {$product->code}.");
        }

        DB::transaction(function () use ($product, $args, $changes, $supplierChange) {
            $data = [];
            foreach (array_keys($changes) as $field) {
                $data[match ($field) {
                    'precio con IVA' => 'sale_price_without_vat',
                    'mayoreo con IVA' => 'wholesale_price_without_vat',
                    default => $field,
                }] = match ($field) {
                    'precio con IVA' => price_without_vat($args['sale_price_with_vat']),
                    'mayoreo con IVA' => $args['wholesale_price_with_vat'] === null ? null : price_without_vat($args['wholesale_price_with_vat']),
                    default => $args[$field],
                };
            }
            if ($data !== []) {
                $product->update($data);
            }

            if ($supplierChange) {
                $supplierId = $supplierChange['supplier_id'];
                if (! empty($args['make_preferred'])) {
                    $product->productSuppliers()->where('supplier_id', '!=', $supplierId)->update(['is_preferred' => false]);
                }
                $row = ProductSupplier::query()->firstOrNew(['product_id' => $product->id, 'supplier_id' => $supplierId]);
                if (array_key_exists('purchase_price', $args)) {
                    $row->purchase_price = round((float) $args['purchase_price'], 2);
                }
                if (! empty($args['make_preferred']) || ! $product->productSuppliers()->exists()) {
                    $row->is_preferred = true;
                }
                $row->is_preferred = (bool) $row->is_preferred;
                $row->save();
            }

            if ($this->familySiblings($product, $changes, $supplierChange) > 0) {
                app(ProductFamilyService::class)->propagate($product->refresh());
            }
        });

        $product->refresh();

        return [
            'updated' => true,
            'code' => $product->code,
            'name' => $product->name,
            'price_with_vat' => $product->salePriceWithVat(),
            'is_active' => (bool) $product->is_active,
            'url' => $this->productUrl($product),
        ];
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private function changes(Product $product, array $args): array
    {
        $changes = [];
        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $args)) {
                continue;
            }
            $current = $product->{$field};
            $new = $args[$field];
            if (in_array($field, ['is_active', 'on_demand', 'free_shipping'], true)) {
                $current = (bool) $current;
                $new = (bool) $new;
            }
            if ($field === 'min_stock') {
                $current = (int) $current;
                $new = (int) $new;
            }
            if ($current !== $new) {
                $changes[$field] = [$current, $new];
            }
        }

        if (array_key_exists('sale_price_with_vat', $args)) {
            $new = price_with_vat(price_without_vat($args['sale_price_with_vat']));
            if (abs($new - $product->salePriceWithVat()) >= 0.005) {
                $changes['precio con IVA'] = [$product->salePriceWithVat(), $new];
            }
        }
        if (array_key_exists('wholesale_price_with_vat', $args)) {
            $current = $product->wholesalePriceWithVat();
            $new = $args['wholesale_price_with_vat'] === null ? null : price_with_vat(price_without_vat($args['wholesale_price_with_vat']));
            if ($current !== $new) {
                $changes['mayoreo con IVA'] = [$current, $new];
            }
        }

        return $changes;
    }

    /**
     * @return array{supplier_id: int, label: string}|null
     */
    private function supplierChange(Product $product, array $args): ?array
    {
        if (empty($args['supplier'])) {
            return null;
        }

        $supplier = $this->supplierByReference($args['supplier']);
        $row = $product->productSuppliers()->where('supplier_id', $supplier->id)->first();
        $label = $row
            ? 'costo con '.$supplier->name.': '.$this->money((float) $row->purchase_price).' → '.$this->money((float) ($args['purchase_price'] ?? $row->purchase_price))
            : 'agregar proveedor '.$supplier->name.' a '.$this->money((float) ($args['purchase_price'] ?? 0));
        if (! empty($args['make_preferred'])) {
            $label .= ' (preferido)';
        }

        return ['supplier_id' => $supplier->id, 'label' => $label];
    }

    /**
     * Variantes de la familia que reciben el cambio (solo si toca datos compartidos).
     *
     * @param  array<string, mixed>  $changes
     */
    private function familySiblings(Product $product, array $changes, ?array $supplierChange): int
    {
        $family = $product->family;
        if ($family === null) {
            return 0;
        }
        $changed = array_map(fn (string $field) => match ($field) {
            'precio con IVA' => 'sale_price_without_vat',
            'mayoreo con IVA' => 'wholesale_price_without_vat',
            default => $field,
        }, array_keys($changes));
        $shared = array_intersect($changed, $family->sharedFields()) !== [] || ($supplierChange !== null && $family->shares('suppliers'));
        if (! $shared) {
            return 0;
        }

        return Product::query()->where('product_family_id', $family->id)->whereKeyNot($product->id)->count();
    }

    private function show(mixed $value): string
    {
        return match (true) {
            $value === null => '—',
            is_bool($value) => $value ? 'sí' : 'no',
            is_float($value) => $this->money($value),
            default => (string) $value,
        };
    }
}
