<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Control de ventas: totales y ganancia por período (día/semana/mes) y por método de entrega.
 */
class SalesControlService
{
    public const GROUPS = [
        'day' => 'Por día',
        'week' => 'Por semana',
        'month' => 'Por mes',
    ];

    public const STATUS_FILTERS = [
        'active' => 'Vigentes (confirmadas, en ruta y entregadas)',
        'delivered' => 'Solo entregadas',
        'open' => 'En proceso (confirmadas y en ruta)',
        'returned' => 'Devoluciones',
        'all' => 'Todas (sin anuladas)',
    ];

    private const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    private const DAYS = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];

    public function __construct(private SaleOriginBucketService $origins) {}

    /**
     * @return array<string, array{label: string, from: Carbon, to: Carbon, group: string}>
     */
    public function presets(): array
    {
        $today = now();

        return [
            'today' => ['label' => 'Hoy', 'from' => $today->copy()->startOfDay(), 'to' => $today->copy()->endOfDay(), 'group' => 'day'],
            'yesterday' => ['label' => 'Ayer', 'from' => $today->copy()->subDay()->startOfDay(), 'to' => $today->copy()->subDay()->endOfDay(), 'group' => 'day'],
            'this_week' => ['label' => 'Esta semana', 'from' => $today->copy()->startOfWeek(Carbon::MONDAY), 'to' => $today->copy()->endOfDay(), 'group' => 'day'],
            'last_week' => ['label' => 'Semana pasada', 'from' => $today->copy()->subWeek()->startOfWeek(Carbon::MONDAY), 'to' => $today->copy()->subWeek()->endOfWeek(Carbon::SUNDAY), 'group' => 'day'],
            'this_month' => ['label' => 'Este mes', 'from' => $today->copy()->startOfMonth(), 'to' => $today->copy()->endOfDay(), 'group' => 'day'],
            'last_month' => ['label' => 'Mes pasado', 'from' => $today->copy()->subMonthNoOverflow()->startOfMonth(), 'to' => $today->copy()->subMonthNoOverflow()->endOfMonth(), 'group' => 'week'],
            'this_year' => ['label' => 'Este año', 'from' => $today->copy()->startOfYear(), 'to' => $today->copy()->endOfDay(), 'group' => 'month'],
        ];
    }

    /**
     * @param  array{from: Carbon, to: Carbon, group: string, origin: ?string, seller_id: ?int, status: string}  $filters
     * @return array<string, mixed>
     */
    public function report(?User $user, array $filters): array
    {
        $from = $filters['from']->copy()->startOfDay();
        $to = $filters['to']->copy()->endOfDay();

        $sales = Sale::query()
            ->with(['customer:id,name,phone', 'seller:id,name', 'shippingCarrier:id,name,code', 'store:id,name'])
            ->visibleTo($user)
            ->whereBetween('sold_at', [$from, $to])
            ->where('status', '!=', Sale::STATUS_VOIDED)
            ->when($filters['seller_id'], fn ($q, $sellerId) => $q->where('seller_id', $sellerId))
            ->tap(fn ($q) => $this->applyStatus($q, $filters['status']))
            ->orderByDesc('sold_at')
            ->get();

        $sales->each(function (Sale $sale) {
            $key = $this->origins->assign($sale);
            $sale->setAttribute('origin_key', $key);
            $sale->setAttribute('origin_label', $this->origins->labelFor($key));
            $sale->setAttribute('profit', $sale->realMarginWithVat());
            $sale->setAttribute('settles', $this->origins->settles($key));
            $settlement = self::messengerSettlement(
                total: (float) $sale->total,
                carrierShippingCost: (float) $sale->carrier_shipping_cost,
                commission: (float) $sale->carrier_commission_amount,
                shippingCharged: (float) $sale->shipping_amount,
                hasShipping: (bool) $sale->has_shipping,
                collectable: $this->origins->settles($key) && ! $sale->isReturned() && ! $sale->isVoided(),
            );
            $sale->setAttribute('messenger_fee', $settlement['fee']);
            $sale->setAttribute('messenger_due', $settlement['due']);
        });

        $byOrigin = $this->summarizeByOrigin($sales);

        if ($filters['origin']) {
            $sales = $sales->where('origin_key', $filters['origin'])->values();
        }

        return [
            'from' => $from,
            'to' => $to,
            'totals' => $this->totals($sales),
            'by_origin' => $byOrigin,
            'by_period' => $this->summarizeByPeriod($sales, $filters['group'], $from, $to),
            'sales' => $sales,
        ];
    }

    private function applyStatus($query, string $status)
    {
        return match ($status) {
            'delivered' => $query->where('status', Sale::STATUS_DELIVERED),
            'open' => $query->whereIn('status', [Sale::STATUS_CONFIRMED, Sale::STATUS_IN_TRANSIT]),
            'returned' => $query->where('status', Sale::STATUS_RETURNED),
            'all' => $query,
            default => $query->whereIn('status', [Sale::STATUS_CONFIRMED, Sale::STATUS_IN_TRANSIT, Sale::STATUS_DELIVERED]),
        };
    }

    /**
     * Liquidación del mensajero: cobró el total (COD) y te entrega eso menos su flete y comisión.
     *
     * @return array{fee: float, due: float}
     */
    public static function messengerSettlement(
        float $total,
        float $carrierShippingCost,
        float $commission,
        float $shippingCharged,
        bool $hasShipping,
        bool $collectable = true,
    ): array {
        if (! $collectable) {
            return ['fee' => 0.0, 'due' => 0.0];
        }

        $fee = round(max(0, $carrierShippingCost) + max(0, $commission), 2);
        if ($fee <= 0 && $hasShipping) {
            $fee = round(max(0, $shippingCharged), 2);
        }

        return [
            'fee' => $fee,
            'due' => round(max(0, $total - $fee), 2),
        ];
    }

    /**
     * @param  Collection<int, Sale>  $sales
     * @return array{count: int, total: float, profit: float, shipping: float, average_ticket: float, margin_percent: float, messenger_fee: float, messenger_due: float}
     */
    private function totals(Collection $sales): array
    {
        $count = $sales->count();
        $total = round((float) $sales->sum('total'), 2);
        $profit = round((float) $sales->sum('profit'), 2);

        return [
            'count' => $count,
            'total' => $total,
            'profit' => $profit,
            'shipping' => round((float) $sales->sum('shipping_amount'), 2),
            'average_ticket' => round($total / max(1, $count), 2),
            'margin_percent' => $total > 0 ? round($profit / $total * 100, 1) : 0.0,
            'messenger_fee' => round((float) $sales->sum('messenger_fee'), 2),
            'messenger_due' => round((float) $sales->sum('messenger_due'), 2),
        ];
    }

    /**
     * @param  Collection<int, Sale>  $sales
     * @return Collection<int, object>
     */
    private function summarizeByOrigin(Collection $sales): Collection
    {
        $grand = max(0.01, (float) $sales->sum('total'));

        return collect($this->origins->definitions())
            ->map(function (array $bucket) use ($sales, $grand) {
                $rows = $sales->where('origin_key', $bucket['key']);

                return (object) ([
                    'key' => $bucket['key'],
                    'label' => $bucket['label'],
                    'settles' => (bool) ($bucket['settles'] ?? false),
                    'share' => round((float) $rows->sum('total') / $grand * 100, 1),
                ] + $this->totals($rows));
            })
            ->filter(fn (object $row) => $row->count > 0 || in_array($row->key, ['local', 'express', 'gordito', 'pedro'], true))
            ->values();
    }

    /**
     * @param  Collection<int, Sale>  $sales
     * @return Collection<int, object>
     */
    private function summarizeByPeriod(Collection $sales, string $group, Carbon $from, Carbon $to): Collection
    {
        $buckets = [];
        $cursor = $this->periodStart($from, $group);
        while ($cursor->lte($to)) {
            $key = $cursor->toDateString();
            $buckets[$key] = ['start' => $cursor->copy(), 'sales' => collect()];
            $cursor = match ($group) {
                'week' => $cursor->copy()->addWeek(),
                'month' => $cursor->copy()->addMonthNoOverflow(),
                default => $cursor->copy()->addDay(),
            };
        }

        foreach ($sales as $sale) {
            $key = $this->periodStart($sale->sold_at, $group)->toDateString();
            if (isset($buckets[$key])) {
                $buckets[$key]['sales']->push($sale);
            }
        }

        return collect($buckets)
            ->map(fn (array $bucket) => (object) ([
                'label' => $this->periodLabel($bucket['start'], $group),
                'from' => $bucket['start']->copy(),
                'to' => $this->periodEnd($bucket['start'], $group),
            ] + $this->totals($bucket['sales'])))
            ->sortByDesc(fn (object $row) => $row->from->timestamp)
            ->values();
    }

    private function periodStart(Carbon $date, string $group): Carbon
    {
        return match ($group) {
            'week' => $date->copy()->startOfWeek(Carbon::MONDAY)->startOfDay(),
            'month' => $date->copy()->startOfMonth(),
            default => $date->copy()->startOfDay(),
        };
    }

    private function periodEnd(Carbon $start, string $group): Carbon
    {
        return match ($group) {
            'week' => $start->copy()->endOfWeek(Carbon::SUNDAY),
            'month' => $start->copy()->endOfMonth(),
            default => $start->copy()->endOfDay(),
        };
    }

    private function periodLabel(Carbon $start, string $group): string
    {
        return match ($group) {
            'week' => 'Semana '.$start->format('d/m').' – '.$start->copy()->endOfWeek(Carbon::SUNDAY)->format('d/m'),
            'month' => ucfirst(self::MONTHS[$start->month - 1]).' '.$start->year,
            default => self::DAYS[$start->dayOfWeek].' '.$start->format('d/m/Y'),
        };
    }
}
