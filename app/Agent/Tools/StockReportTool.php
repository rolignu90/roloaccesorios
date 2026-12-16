<?php

namespace App\Agent\Tools;

use App\Agent\Tool;
use App\Agent\ToolContext;
use App\Models\Product;

class StockReportTool extends Tool
{
    public function name(): string
    {
        return 'stock_report';
    }

    public function description(): string
    {
        return 'Stock de productos activos. mode=low: en o bajo el mínimo; out: en cero sin ser bajo pedido; all: todos.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'mode' => ['type' => 'string', 'enum' => ['low', 'out', 'all'], 'default' => 'low'],
                'query' => ['type' => 'string', 'description' => 'Filtrar por código o nombre.'],
            ],
        ];
    }

    public function rules(): array
    {
        return [
            'mode' => ['nullable', 'in:low,out,all'],
            'query' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function permission(): string
    {
        return 'inventory.view';
    }

    public function run(array $args, ToolContext $ctx): array
    {
        $mode = $args['mode'] ?? 'low';
        $term = trim((string) ($args['query'] ?? ''));

        $rows = Product::query()
            ->where('is_active', true)
            ->withSum('inventoryLots as stock_on_hand', 'quantity_remaining')
            ->when($term !== '', fn ($q) => $q->where(fn ($inner) => $inner->where('code', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%')))
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => [
                'code' => $p->code,
                'name' => $p->name,
                'stock' => (int) ($p->stock_on_hand ?? 0),
                'min_stock' => (int) $p->min_stock,
                'on_demand' => (bool) $p->on_demand,
            ])
            ->filter(fn (array $r) => match ($mode) {
                'out' => $r['stock'] <= 0 && ! $r['on_demand'],
                'all' => true,
                default => $r['stock'] <= $r['min_stock'] && ! $r['on_demand'],
            })
            ->sortBy('stock')
            ->take(150)
            ->values();

        return ['mode' => $mode, 'count' => $rows->count(), 'products' => $rows->all()];
    }
}
