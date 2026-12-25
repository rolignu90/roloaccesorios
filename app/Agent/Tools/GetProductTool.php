<?php

namespace App\Agent\Tools;

use App\Agent\Tool;
use App\Agent\ToolContext;
use App\Agent\Tools\Concerns\ResolvesCatalog;
use App\Models\InventoryLot;
use App\Models\Product;
use App\Models\ProductFamily;
use App\Models\ProductSupplier;

class GetProductTool extends Tool
{
    use ResolvesCatalog;

    public function name(): string
    {
        return 'get_product';
    }

    public function description(): string
    {
        return 'Ficha de un producto por código: precios con IVA, stock, proveedores con su costo y las últimas entradas de stock.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['code' => ['type' => 'string', 'description' => 'Código exacto, por ejemplo PROY-CR-002.']],
            'required' => ['code'],
        ];
    }

    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:50']];
    }

    public function permission(): string
    {
        return 'inventory.view';
    }

    public function run(array $args, ToolContext $ctx): array
    {
        $product = $this->productByCode($args['code']);
        $product->load(['productSuppliers.supplier', 'family.products' => fn ($q) => $q->withSum('inventoryLots as stock_on_hand', 'quantity_remaining')]);
        $showCost = $ctx->can('inventory.costs');

        $lots = InventoryLot::query()
            ->with('supplier:id,name')
            ->where('product_id', $product->id)
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return [
            'code' => $product->code,
            'name' => $product->name,
            'description' => $product->description,
            'unit' => $product->unit,
            'price_with_vat' => $product->salePriceWithVat(),
            'price_without_vat' => round((float) $product->sale_price_without_vat, 2),
            'wholesale_price_with_vat' => $product->wholesalePriceWithVat(),
            'promo' => $product->hasActivePromo() ? $product->promoBadgeLabel() : null,
            'stock' => $product->stockOnHand(),
            'min_stock' => (int) $product->min_stock,
            'on_demand' => (bool) $product->on_demand,
            'free_shipping' => (bool) $product->free_shipping,
            'is_active' => (bool) $product->is_active,
            'url' => $this->productUrl($product),
            'family' => $product->family ? [
                'name' => $product->family->name,
                'variant' => $product->variant,
                'shared' => array_map(fn (string $g) => ProductFamily::GROUP_LABELS[$g], $product->family->sharedGroups()),
                'variants' => $product->family->products->map(fn (Product $v) => [
                    'code' => $v->code,
                    'variant' => $v->variant,
                    'price_with_vat' => $v->salePriceWithVat(),
                    'stock' => (int) ($v->stock_on_hand ?? 0),
                    'is_active' => (bool) $v->is_active,
                ])->values()->all(),
            ] : null,
            'suppliers' => $product->productSuppliers->map(fn (ProductSupplier $row) => array_filter([
                'supplier' => $row->supplier?->name,
                'supplier_id' => $row->supplier_id,
                'is_preferred' => (bool) $row->is_preferred,
                'purchase_price' => $showCost ? round((float) $row->purchase_price, 2) : null,
            ], fn ($v) => $v !== null))->values()->all(),
            'recent_lots' => $lots->map(fn (InventoryLot $lot) => array_filter([
                'lot' => $lot->lot_number,
                'received_at' => $lot->received_at?->format('Y-m-d'),
                'supplier' => $lot->supplier?->name,
                'received' => (int) $lot->quantity_received,
                'remaining' => (int) $lot->quantity_remaining,
                'purchase_price' => $showCost ? round((float) $lot->purchase_price, 2) : null,
            ], fn ($v) => $v !== null))->all(),
        ];
    }
}
