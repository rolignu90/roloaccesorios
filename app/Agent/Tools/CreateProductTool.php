<?php

namespace App\Agent\Tools;

use App\Agent\Tool;
use App\Agent\ToolContext;
use App\Agent\ToolException;
use App\Agent\Tools\Concerns\ResolvesCatalog;
use App\Models\Product;
use App\Services\FifoInventoryService;
use Illuminate\Support\Facades\DB;

class CreateProductTool extends Tool
{
    use ResolvesCatalog;

    public function __construct(private FifoInventoryService $fifo) {}

    public function name(): string
    {
        return 'create_product';
    }

    public function description(): string
    {
        return 'Crea un producto. El precio de venta va con IVA (el CRM guarda la base sin IVA). Opcional: proveedor con su costo de compra en USD y stock inicial que entra como lote FIFO.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'code' => ['type' => 'string', 'description' => 'Código único en mayúsculas, estilo PORT-P-001.'],
                'name' => ['type' => 'string', 'description' => 'Nombre como se ve en el catálogo, en mayúsculas.'],
                'sale_price_with_vat' => ['type' => 'number', 'description' => 'Precio de venta con IVA, por ejemplo 6.99.'],
                'unit' => ['type' => 'string', 'default' => 'unidad'],
                'min_stock' => ['type' => 'integer', 'default' => 0],
                'description' => ['type' => 'string'],
                'wholesale_price_with_vat' => ['type' => 'number'],
                'on_demand' => ['type' => 'boolean', 'description' => 'Se puede vender sin stock (bajo pedido).', 'default' => false],
                'free_shipping' => ['type' => 'boolean', 'default' => false],
                'supplier' => ['type' => 'string', 'description' => 'Nombre, código o id del proveedor.'],
                'purchase_price' => ['type' => 'number', 'description' => 'Costo de compra por unidad en USD con ese proveedor.'],
                'initial_stock' => ['type' => 'integer', 'description' => 'Unidades que ya hay. Requiere proveedor y costo.'],
            ],
            'required' => ['code', 'name', 'sale_price_with_vat'],
        ];
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-_.]*$/'],
            'name' => ['required', 'string', 'max:255'],
            'sale_price_with_vat' => ['required', 'numeric', 'min:0', 'max:100000'],
            'unit' => ['nullable', 'string', 'max:30'],
            'min_stock' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:2000'],
            'wholesale_price_with_vat' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'on_demand' => ['nullable', 'boolean'],
            'free_shipping' => ['nullable', 'boolean'],
            'supplier' => ['nullable', 'string', 'max:120', 'required_with:purchase_price,initial_stock'],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:100000', 'required_with:supplier'],
            'initial_stock' => ['nullable', 'integer', 'min:1', 'max:100000'],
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
        $code = strtoupper(trim($args['code']));
        if (Product::query()->where('code', $code)->exists()) {
            throw new ToolException("Ya existe un producto con el código {$code}.");
        }
        if (! empty($args['initial_stock']) && ! $ctx->can('stock.manage')) {
            throw new ToolException('No tienes permiso para registrar stock; crea el producto sin initial_stock.');
        }

        $supplier = ! empty($args['supplier']) ? $this->supplierByReference($args['supplier']) : null;
        $price = round((float) $args['sale_price_with_vat'], 2);
        $base = price_without_vat($price);

        $parts = ["Crear {$code} «".trim($args['name'])."» a ".$this->money(price_with_vat($base))." con IVA"];
        if ($supplier) {
            $parts[] = 'proveedor '.$supplier->name.' a '.$this->money((float) $args['purchase_price']);
        }
        if (! empty($args['initial_stock'])) {
            $parts[] = 'stock inicial '.(int) $args['initial_stock'];
        }
        if (! empty($args['on_demand'])) {
            $parts[] = 'bajo pedido';
        }

        return [
            'summary' => implode(', ', $parts).'.',
            'details' => [
                'code' => $code,
                'price_with_vat' => price_with_vat($base),
                'price_without_vat' => $base,
                'supplier' => $supplier?->name,
                'purchase_price' => isset($args['purchase_price']) ? round((float) $args['purchase_price'], 2) : null,
                'initial_stock' => $args['initial_stock'] ?? null,
            ],
        ];
    }

    public function run(array $args, ToolContext $ctx): array
    {
        $this->preview($args, $ctx);
        $code = strtoupper(trim($args['code']));
        $supplier = ! empty($args['supplier']) ? $this->supplierByReference($args['supplier']) : null;
        $wholesale = $args['wholesale_price_with_vat'] ?? null;

        $product = DB::transaction(function () use ($args, $code, $supplier, $wholesale) {
            $product = Product::query()->create(Product::legacyPromoFromChannels([
                'code' => $code,
                'name' => trim($args['name']),
                'description' => $args['description'] ?? null,
                'unit' => trim((string) ($args['unit'] ?? '')) ?: 'unidad',
                'sale_price_without_vat' => price_without_vat($args['sale_price_with_vat']),
                'wholesale_price_without_vat' => $wholesale === null ? null : price_without_vat($wholesale),
                'min_stock' => (int) ($args['min_stock'] ?? 0),
                'is_active' => true,
                'on_demand' => (bool) ($args['on_demand'] ?? false),
                'free_shipping' => (bool) ($args['free_shipping'] ?? false),
                'is_favorite' => false,
            ]));

            if ($supplier) {
                $product->syncSuppliers([[
                    'supplier_id' => $supplier->id,
                    'purchase_price' => round((float) $args['purchase_price'], 2),
                    'is_preferred' => true,
                ]]);
            }

            if ($supplier && ! empty($args['initial_stock'])) {
                $this->fifo->receiveStock([
                    'product_id' => $product->id,
                    'supplier_id' => $supplier->id,
                    'quantity' => (int) $args['initial_stock'],
                    'purchase_price' => round((float) $args['purchase_price'], 2),
                    'received_at' => now(),
                    'notes' => 'Stock inicial (asistente IA)',
                ]);
            }

            return $product->fresh();
        });

        return [
            'created' => true,
            'code' => $product->code,
            'name' => $product->name,
            'price_with_vat' => $product->salePriceWithVat(),
            'stock' => $product->stockOnHand(),
            'supplier' => $supplier?->name,
            'url' => $this->productUrl($product),
        ];
    }
}
