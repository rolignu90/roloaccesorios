<?php

namespace App\Agent\Tools;

use App\Agent\Tool;
use App\Agent\ToolContext;
use App\Agent\Tools\Concerns\ScopesSales;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SalesSummaryTool extends Tool
{
    use ScopesSales;

    public function name(): string
    {
        return 'sales_summary';
    }

    public function description(): string
    {
        return 'Resumen de ventas de un periodo (por defecto el mes en curso): cantidad, total cobrado, envíos, productos, costo (COGS), margen real con IVA y devoluciones. '
            .'Cuenta ventas confirmadas, en tránsito y entregadas; las devoluciones y anuladas se reportan aparte. Se puede agrupar por vendedor, día o producto.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'from' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                'seller' => ['type' => 'string'],
                'group_by' => ['type' => 'string', 'enum' => ['none', 'seller', 'day', 'product'], 'default' => 'none'],
            ],
        ];
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'seller' => ['nullable', 'string', 'max:50'],
            'group_by' => ['nullable', 'in:none,seller,day,product'],
        ];
    }

    public function permission(): string
    {
        return 'accounting.view';
    }

    public function run(array $args, ToolContext $ctx): array
    {
        $from = Carbon::parse($args['from'] ?? now()->startOfMonth()->toDateString())->startOfDay();
        $to = Carbon::parse($args['to'] ?? now()->toDateString())->endOfDay();
        $sellerId = ! empty($args['seller']) ? $this->sellerByReference($args['seller'])->id : null;
        $groupBy = $args['group_by'] ?? 'none';

        $base = Sale::query()
            ->whereBetween('sold_at', [$from, $to])
            ->when($sellerId, fn ($q) => $q->where('seller_id', $sellerId));

        $sales = (clone $base)->revenue()->with('seller:id,name')->get();
        $returned = (clone $base)->where('status', Sale::STATUS_RETURNED)->get(['id', 'total']);

        $result = [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'totals' => $this->totals($sales),
            'returns' => ['count' => $returned->count(), 'total' => round((float) $returned->sum('total'), 2)],
            'by_status' => $sales->countBy('status')->mapWithKeys(fn ($n, $s) => [Sale::STATUS_LABELS[$s] ?? $s => $n])->all(),
        ];

        if ($groupBy === 'seller') {
            $result['groups'] = $sales->groupBy(fn (Sale $s) => $s->seller?->name ?? 'Sin vendedor')
                ->map(fn ($group, $name) => ['seller' => $name] + $this->totals($group))
                ->sortByDesc('total')->values()->all();
        } elseif ($groupBy === 'day') {
            $result['groups'] = $sales->groupBy(fn (Sale $s) => $s->sold_at?->toDateString())
                ->map(fn ($group, $day) => ['day' => $day] + $this->totals($group))
                ->sortKeys()->values()->all();
        } elseif ($groupBy === 'product') {
            $result['groups'] = SaleItem::query()
                ->whereIn('sale_id', $sales->pluck('id'))
                ->whereNotNull('product_id')
                ->with('product:id,code,name')
                ->selectRaw('product_id, SUM(quantity) as qty, SUM(line_total) as amount')
                ->groupBy('product_id')
                ->orderByDesc('amount')
                ->limit(40)
                ->get()
                ->map(fn ($row) => [
                    'code' => $row->product?->code,
                    'name' => $row->product?->name,
                    'quantity' => (int) $row->qty,
                    'amount_with_vat' => round((float) $row->amount, 2),
                ])->all();
        }

        return $result;
    }

    /**
     * @param  Collection<int, Sale>  $sales
     * @return array<string, float|int>
     */
    private function totals(Collection $sales): array
    {
        return [
            'count' => $sales->count(),
            'total' => round((float) $sales->sum('total'), 2),
            'shipping' => round((float) $sales->sum('shipping_amount'), 2),
            'products_with_vat' => round($sales->sum(fn (Sale $s) => $s->productsTotalWithVat()), 2),
            'cogs' => round((float) $sales->sum('cogs_total'), 2),
            'carrier_cost' => round($sales->sum(fn (Sale $s) => $s->carrierCostTotal()), 2),
            'real_margin_with_vat' => round($sales->sum(fn (Sale $s) => $s->realMarginWithVat()), 2),
        ];
    }
}
