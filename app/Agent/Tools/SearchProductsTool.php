<?php

namespace App\Agent\Tools;

use App\Agent\Tool;
use App\Agent\ToolContext;
use App\Models\Product;
use App\Support\WhatsAppProductCatalog;

class SearchProductsTool extends Tool
{
    public function name(): string
    {
        return 'search_products';
    }

    public function description(): string
    {
        return 'Busca productos por código, nombre o como lo escriben en WhatsApp ("enchufe", "slider rojo"). Devuelve precio de venta con IVA, stock y si se vende bajo pedido. Los productos con la misma "family" son variantes (colores) del mismo artículo: si el usuario no dijo cuál, pregúntale la variante mostrando las opciones con su stock en vez de elegir tú.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string', 'description' => 'Código, parte del nombre o texto del chat.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 15],
                'include_inactive' => ['type' => 'boolean', 'default' => false],
            ],
        ];
    }

    public function rules(): array
    {
        return [
            'query' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            'include_inactive' => ['nullable', 'boolean'],
        ];
    }

    public function permission(): string
    {
        return 'inventory.view';
    }

    public function run(array $args, ToolContext $ctx): array
    {
        $term = trim((string) ($args['query'] ?? ''));
        $limit = (int) ($args['limit'] ?? 15);
        $alias = $term !== '' ? WhatsAppProductCatalog::resolve($term) : null;

        $products = Product::query()
            ->with(['productSuppliers.supplier', 'family'])
            ->withSum('inventoryLots as stock_on_hand', 'quantity_remaining')
            ->when(empty($args['include_inactive']), fn ($q) => $q->where('is_active', true))
            ->when($term !== '', function ($q) use ($term, $alias) {
                $q->where(function ($inner) use ($term, $alias) {
                    $inner->where('code', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%');
                    foreach (preg_split('/\s+/', $term) ?: [] as $word) {
                        if (mb_strlen($word) >= 3) {
                            $inner->orWhere('name', 'like', '%'.$word.'%');
                        }
                    }
                    if ($alias && $alias['type'] === 'product') {
                        $inner->orWhere('code', $alias['code']);
                    }
                });
            })
            ->orderBy('name')
            ->limit(200)
            ->get();

        $exactCode = strtoupper($term);
        $products = $products->sortBy(fn (Product $p) => match (true) {
            $p->code === $exactCode => 0,
            $alias && $p->code === $alias['code'] => 1,
            stripos($p->name, $term) !== false || stripos($p->code, $term) !== false => 2,
            default => 3,
        })->take($limit)->values();

        $showCost = $ctx->can('inventory.costs');

        return [
            'alias_match' => $alias,
            'count' => $products->count(),
            'products' => $products->map(function (Product $p) use ($showCost) {
                $row = [
                    'code' => $p->code,
                    'name' => $p->name,
                    'price_with_vat' => $p->salePriceWithVat(),
                    'promo_price_with_vat' => $p->hasActivePromo() ? $p->effectiveSalePriceWithVat(Product::PROMO_CHANNEL_SHIPPING) : null,
                    'stock' => (int) ($p->stock_on_hand ?? 0),
                    'min_stock' => (int) $p->min_stock,
                    'on_demand' => (bool) $p->on_demand,
                    'free_shipping' => (bool) $p->free_shipping,
                    'is_active' => (bool) $p->is_active,
                ];
                if ($p->family) {
                    $row['family'] = $p->family->name;
                    $row['variant'] = $p->variant;
                }
                if ($showCost) {
                    $preferred = $p->productSuppliers->sortByDesc('is_preferred')->first();
                    $row['supplier'] = $preferred?->supplier?->name;
                    $row['purchase_price'] = $preferred ? round((float) $preferred->purchase_price, 2) : null;
                }

                return $row;
            })->all(),
        ];
    }
}
