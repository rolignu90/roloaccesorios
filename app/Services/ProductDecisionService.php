<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tablero de decisión: KPIs del período + señales de estancamiento y liquidación.
 */
class ProductDecisionService
{
    public const SECTIONS = [
        'overview' => 'Tablero',
        'top' => 'Más vendidos',
        'trend' => 'Tendencia',
        'in_transit' => 'En ruta',
        'undelivered' => 'Sin entregar',
        'returns' => 'Devoluciones',
        'stalled' => 'Estancados',
        'liquidate' => 'Liquidar',
    ];

    public const UNDELIVERED_DAY_OPTIONS = [3, 7, 14, 21, 30];

    public function __construct(private ProductSalesReportService $salesReport) {}

    /**
     * @param  array{period: string, from: ?CarbonImmutable, to: ?CarbonImmutable, channel: ?string, store_id: ?int, q: ?string}  $filters
     * @return array<string, mixed>
     */
    public function analyze(array $filters): array
    {
        [$from, $to] = $this->salesReport->range(
            $filters['period'],
            $filters['from']?->toDateString(),
            $filters['to']?->toDateString(),
        );

        if ($from === null || $to === null) {
            $to = CarbonImmutable::now()->endOfDay();
            $from = $to->subDays(29)->startOfDay();
        }

        $days = max(1, $from->diffInDays($to) + 1);
        $priorTo = $from->subSecond();
        $priorFrom = $priorTo->subDays($days - 1)->startOfDay();

        $current = $this->periodTotals([
            'from' => $from,
            'to' => $to,
            'channel' => $filters['channel'] ?? null,
            'store_id' => $filters['store_id'] ?? null,
            'q' => $filters['q'] ?? null,
        ]);
        $previous = $this->periodTotals([
            'from' => $priorFrom,
            'to' => $priorTo,
            'channel' => $filters['channel'] ?? null,
            'store_id' => $filters['store_id'] ?? null,
            'q' => $filters['q'] ?? null,
        ]);

        $salesFilters = [
            'from' => $from,
            'to' => $to,
            'channel' => $filters['channel'] ?? null,
            'store_id' => $filters['store_id'] ?? null,
            'q' => $filters['q'] ?? null,
            'include_unsold' => false,
            'sort' => 'units',
        ];

        $minDays = max(1, (int) ($filters['min_days'] ?? 7));

        $top = $this->salesReport->query($salesFilters)->limit(25)->get();
        $stalled = $this->stalledProducts($filters, $to);
        $liquidate = $this->liquidationCandidates($filters, $to);
        $trend = $this->trend($filters, $to);
        $inTransit = $this->openPipelineProducts($filters, [Sale::STATUS_IN_TRANSIT]);
        $inTransitOrders = $this->inTransitOrders($filters);
        $warehouse = $this->openPipelineProducts($filters, [Sale::STATUS_CONFIRMED]);
        $undelivered = $this->agedUndeliveredProducts($filters, $minDays);
        $returns = $this->topReturnedProducts($filters, $from, $to);

        $inTransitUnits = (int) $inTransit->sum('units');
        $warehouseUnits = (int) $warehouse->sum('units');
        $undeliveredUnits = (int) $undelivered->sum('units');
        $returnUnits = (int) $returns->sum('units_returned');
        $ordersDelayed = $inTransitOrders->where('delay_bucket', 'delayed');
        $ordersStuck = $inTransitOrders->where('delay_bucket', 'stuck');

        $kpis = [
            'units' => [
                'label' => 'Unidades vendidas',
                'value' => $current['units'],
                'format' => 'int',
                'delta' => $this->deltaPct($current['units'], $previous['units']),
                'hint' => 'vs período anterior igual de largo',
                'section' => 'top',
            ],
            'in_transit' => [
                'label' => 'En ruta ahora',
                'value' => $inTransitUnits,
                'format' => 'int',
                'delta' => null,
                'hint' => number_format($inTransitOrders->count()).' órdenes · '
                    .number_format($ordersStuck->count()).' atascadas ≥7d',
                'section' => 'in_transit',
                'tone' => $ordersStuck->isNotEmpty() ? 'danger' : ($inTransitUnits > 0 ? 'warn' : 'ok'),
            ],
            'warehouse' => [
                'label' => 'En bodega',
                'value' => $warehouseUnits,
                'format' => 'int',
                'delta' => null,
                'hint' => number_format($warehouse->count()).' productos confirmados · aún no salen',
                'section' => 'undelivered',
                'tone' => $warehouseUnits > 0 ? 'warn' : 'ok',
            ],
            'undelivered' => [
                'label' => "Sin entregar ≥{$minDays}d",
                'value' => $undeliveredUnits,
                'format' => 'int',
                'delta' => null,
                'hint' => number_format($undelivered->count()).' productos · bodega o en ruta',
                'section' => 'undelivered',
                'tone' => $undeliveredUnits > 0 ? 'danger' : 'ok',
            ],
            'returns' => [
                'label' => 'Devoluciones',
                'value' => $returnUnits,
                'format' => 'int',
                'delta' => null,
                'hint' => number_format($returns->count()).' productos en el período',
                'section' => 'returns',
                'tone' => $returnUnits > 0 ? 'warn' : 'ok',
            ],
            'liquidate_value' => [
                'label' => 'Valor a liquidar',
                'value' => round((float) $liquidate->sum('stock_value'), 2),
                'format' => 'money',
                'delta' => null,
                'hint' => number_format($liquidate->count()).' productos · stock idle',
                'section' => 'liquidate',
                'tone' => $liquidate->isNotEmpty() ? 'danger' : 'ok',
            ],
        ];

        return [
            'top' => $top,
            'stalled' => $stalled,
            'liquidate' => $liquidate,
            'trend' => $trend,
            'in_transit' => $inTransit,
            'in_transit_orders' => $inTransitOrders,
            'warehouse' => $warehouse,
            'undelivered' => $undelivered,
            'returns' => $returns,
            'kpis' => $kpis,
            'summary' => [
                'top_units' => $current['units'],
                'top_revenue' => $current['revenue'],
                'stalled' => $stalled->count(),
                'liquidate' => $liquidate->count(),
                'liquidate_stock' => (int) $liquidate->sum('stock_on_hand'),
                'liquidate_value' => round((float) $liquidate->sum('stock_value'), 2),
                'prior_units' => $previous['units'],
                'prior_revenue' => $previous['revenue'],
                'in_transit_units' => $inTransitUnits,
                'in_transit_skus' => $inTransit->count(),
                'in_transit_orders' => $inTransitOrders->count(),
                'in_transit_delayed_orders' => $ordersDelayed->count(),
                'in_transit_stuck_orders' => $ordersStuck->count(),
                'in_transit_delayed_units' => (int) $ordersDelayed->sum('units'),
                'in_transit_stuck_units' => (int) $ordersStuck->sum('units'),
                'warehouse_units' => $warehouseUnits,
                'warehouse_skus' => $warehouse->count(),
                'undelivered_units' => $undeliveredUnits,
                'undelivered_skus' => $undelivered->count(),
                'return_units' => $returnUnits,
                'return_skus' => $returns->count(),
                'min_days' => $minDays,
            ],
            'range' => [
                'from' => $from,
                'to' => $to,
                'prior_from' => $priorFrom,
                'prior_to' => $priorTo,
                'days' => $days,
            ],
        ];
    }

    /**
     * Órdenes en ruta, con días en tránsito y bucket de atraso.
     * on_time <3d · delayed 3–6d · stuck ≥7d (misma lógica que ventas atascadas).
     *
     * @param  array{channel: ?string, store_id: ?int, q: ?string}  $filters
     * @return Collection<int, object>
     */
    public function inTransitOrders(array $filters): Collection
    {
        $sinceExpr = 'COALESCE(sales.status_changed_at, sales.sistrack_status_synced_at, sales.sold_at)';

        $rows = DB::table('sales')
            ->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')
            ->leftJoin('sellers', 'sellers.id', '=', 'sales.seller_id')
            ->where('sales.status', Sale::STATUS_IN_TRANSIT)
            ->when($filters['channel'] ?? null, fn ($q, $channel) => $q->where('sales.channel', $channel))
            ->when($filters['store_id'] ?? null, fn ($q, $storeId) => $q->where('sales.store_id', $storeId))
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->whereExists(function ($exists) use ($term) {
                    $exists->selectRaw('1')
                        ->from('sale_items')
                        ->join('products', 'products.id', '=', 'sale_items.product_id')
                        ->whereColumn('sale_items.sale_id', 'sales.id')
                        ->where(function ($w) use ($term) {
                            $w->where('products.code', 'like', "%{$term}%")
                                ->orWhere('products.name', 'like', "%{$term}%");
                        });
                });
            })
            ->selectRaw("
                sales.id,
                sales.number,
                sales.total,
                sales.sold_at,
                sales.channel,
                sales.courier_tracking_code,
                sales.sistrack_shipping_status,
                sales.courier_provider,
                customers.name AS customer_name,
                customers.phone AS customer_phone,
                customers.municipality AS customer_municipality,
                customers.department AS customer_department,
                sellers.name AS seller_name,
                {$sinceExpr} AS in_transit_since,
                (SELECT COALESCE(SUM(si.quantity), 0) FROM sale_items si WHERE si.sale_id = sales.id) AS units,
                (SELECT COUNT(*) FROM sale_items si2 WHERE si2.sale_id = sales.id) AS item_count,
                (SELECT GROUP_CONCAT(CONCAT(p.code, '×', si3.quantity) ORDER BY si3.id SEPARATOR ' · ')
                    FROM sale_items si3
                    JOIN products p ON p.id = si3.product_id
                    WHERE si3.sale_id = sales.id) AS products_summary
            ")
            ->orderByRaw("{$sinceExpr} ASC")
            ->get();

        $saleIds = $rows->pluck('id')->all();
        $itemsBySale = $saleIds === []
            ? collect()
            : DB::table('sale_items')
                ->join('products', 'products.id', '=', 'sale_items.product_id')
                ->whereIn('sale_items.sale_id', $saleIds)
                ->orderBy('sale_items.id')
                ->get([
                    'sale_items.sale_id',
                    'products.name as product_name',
                    'products.code as product_code',
                    'sale_items.quantity',
                ])
                ->groupBy('sale_id');

        $now = CarbonImmutable::now();

        return $rows->map(function ($row) use ($now, $itemsBySale) {
            $since = $row->in_transit_since ? CarbonImmutable::parse($row->in_transit_since) : null;
            $days = $since ? $since->diffInDays($now) : 0;
            $bucket = $days >= 7 ? 'stuck' : ($days >= 3 ? 'delayed' : 'on_time');

            $products = ($itemsBySale->get($row->id) ?? collect())->map(fn ($item) => [
                'name' => (string) $item->product_name,
                'code' => (string) $item->product_code,
                'quantity' => (int) $item->quantity,
            ])->values()->all();

            $row->days_in_transit = $days;
            $row->delay_bucket = $bucket;
            $row->delay_label = match ($bucket) {
                'stuck' => 'Atascada ≥7d',
                'delayed' => 'Atraso ≥3d',
                default => 'A tiempo',
            };
            $row->units = (int) $row->units;
            $row->item_count = (int) $row->item_count;
            $row->total = round((float) $row->total, 2);
            $row->products = $products;

            return $row;
        })->values();
    }

    /**
     * Productos en ventas abiertas (confirmada = bodega, en ruta = courier).
     *
     * @param  array{channel: ?string, store_id: ?int, q: ?string}  $filters
     * @param  list<string>  $statuses
     * @return Collection<int, object>
     */
    public function openPipelineProducts(array $filters, array $statuses): Collection
    {
        $confirmed = DB::getPdo()->quote(Sale::STATUS_CONFIRMED);
        $inTransit = DB::getPdo()->quote(Sale::STATUS_IN_TRANSIT);

        $rows = $this->openPipelineQuery($filters, $statuses)
            ->selectRaw("
                sale_items.product_id,
                products.code,
                products.name,
                SUM(sale_items.quantity) AS units,
                COUNT(DISTINCT sales.id) AS sales_count,
                MIN(COALESCE(sales.status_changed_at, sales.sold_at)) AS oldest_at,
                MAX(COALESCE(sales.status_changed_at, sales.sold_at)) AS newest_at,
                SUM(CASE WHEN sales.status = {$confirmed} THEN sale_items.quantity ELSE 0 END) AS units_confirmed,
                SUM(CASE WHEN sales.status = {$inTransit} THEN sale_items.quantity ELSE 0 END) AS units_in_transit
            ")
            ->groupBy('sale_items.product_id', 'products.code', 'products.name')
            ->orderByDesc('units')
            ->get();

        $now = CarbonImmutable::now();

        return $rows->map(function ($row) use ($now) {
            $oldest = $row->oldest_at ? CarbonImmutable::parse($row->oldest_at) : null;
            $row->days_open = $oldest ? $oldest->diffInDays($now) : 0;
            $row->units = (int) $row->units;
            $row->sales_count = (int) $row->sales_count;
            $row->units_confirmed = (int) $row->units_confirmed;
            $row->units_in_transit = (int) $row->units_in_transit;

            return $row;
        })->values();
    }

    /**
     * Productos en bodega o en ruta hace ≥ N días sin entregar.
     *
     * @param  array{channel: ?string, store_id: ?int, q: ?string}  $filters
     * @return Collection<int, object>
     */
    public function agedUndeliveredProducts(array $filters, int $minDays = 7): Collection
    {
        $cutoff = CarbonImmutable::now()->subDays($minDays)->endOfDay();

        $confirmed = DB::getPdo()->quote(Sale::STATUS_CONFIRMED);
        $inTransit = DB::getPdo()->quote(Sale::STATUS_IN_TRANSIT);

        $rows = $this->openPipelineQuery($filters, [Sale::STATUS_CONFIRMED, Sale::STATUS_IN_TRANSIT])
            ->whereRaw('COALESCE(sales.status_changed_at, sales.sold_at) <= ?', [$cutoff])
            ->selectRaw("
                sale_items.product_id,
                products.code,
                products.name,
                SUM(sale_items.quantity) AS units,
                COUNT(DISTINCT sales.id) AS sales_count,
                MIN(COALESCE(sales.status_changed_at, sales.sold_at)) AS oldest_at,
                SUM(CASE WHEN sales.status = {$confirmed} THEN sale_items.quantity ELSE 0 END) AS units_confirmed,
                SUM(CASE WHEN sales.status = {$inTransit} THEN sale_items.quantity ELSE 0 END) AS units_in_transit
            ")
            ->groupBy('sale_items.product_id', 'products.code', 'products.name')
            ->orderByDesc('units')
            ->get();

        $now = CarbonImmutable::now();

        return $rows->map(function ($row) use ($now, $minDays) {
            $oldest = $row->oldest_at ? CarbonImmutable::parse($row->oldest_at) : null;
            $days = $oldest ? $oldest->diffInDays($now) : $minDays;
            $row->days_open = $days;
            $row->units = (int) $row->units;
            $row->sales_count = (int) $row->sales_count;
            $row->units_confirmed = (int) $row->units_confirmed;
            $row->units_in_transit = (int) $row->units_in_transit;
            $row->signal = $row->units_in_transit > 0 && $row->units_confirmed > 0
                ? 'Mezcla bodega + ruta'
                : ($row->units_in_transit > 0 ? 'En ruta' : 'En bodega');

            return $row;
        })->sortByDesc('days_open')->values();
    }

    /**
     * Productos con más unidades devueltas en el período.
     *
     * @param  array{channel: ?string, store_id: ?int, q: ?string}  $filters
     * @return Collection<int, object>
     */
    public function topReturnedProducts(array $filters, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $rows = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.status', Sale::STATUS_RETURNED)
            ->whereBetween('sales.sold_at', [$from, $to])
            ->when($filters['channel'] ?? null, fn ($q, $channel) => $q->where('sales.channel', $channel))
            ->when($filters['store_id'] ?? null, fn ($q, $storeId) => $q->where('sales.store_id', $storeId))
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->where(fn ($w) => $w->where('products.code', 'like', "%{$term}%")->orWhere('products.name', 'like', "%{$term}%"));
            })
            ->groupBy('sale_items.product_id', 'products.code', 'products.name')
            ->selectRaw('
                sale_items.product_id,
                products.code,
                products.name,
                SUM(sale_items.quantity) AS units_returned,
                COUNT(DISTINCT sales.id) AS returns_count,
                MAX(sales.sold_at) AS last_returned_at
            ')
            ->orderByDesc('units_returned')
            ->limit(50)
            ->get();

        $ids = $rows->pluck('product_id')->all();
        $sold = $ids === [] ? collect() : $this->unitsByProduct([
            'from' => $from,
            'to' => $to,
            'channel' => $filters['channel'] ?? null,
            'store_id' => $filters['store_id'] ?? null,
        ]);

        return $rows->map(function ($row) use ($sold) {
            $returned = (int) $row->units_returned;
            $soldUnits = (int) ($sold[$row->product_id] ?? 0);
            $row->units_returned = $returned;
            $row->returns_count = (int) $row->returns_count;
            $row->units_sold = $soldUnits;
            $base = $soldUnits + $returned;
            $row->return_rate = $base > 0 ? round(($returned / $base) * 100, 1) : 100.0;

            return $row;
        })->values();
    }

    /**
     * @param  array{channel: ?string, store_id: ?int, q: ?string}  $filters
     * @param  list<string>  $statuses
     */
    private function openPipelineQuery(array $filters, array $statuses)
    {
        return DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->whereIn('sales.status', $statuses)
            ->when($filters['channel'] ?? null, fn ($q, $channel) => $q->where('sales.channel', $channel))
            ->when($filters['store_id'] ?? null, fn ($q, $storeId) => $q->where('sales.store_id', $storeId))
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->where(fn ($w) => $w->where('products.code', 'like', "%{$term}%")->orWhere('products.name', 'like', "%{$term}%"));
            });
    }

    /**
     * @param  array{channel: ?string, store_id: ?int, q: ?string}  $filters
     * @return Collection<int, object>
     */
    public function stalledProducts(array $filters, CarbonImmutable $anchor, int $recentDays = 21, int $priorDays = 60, int $minPriorUnits = 3): Collection
    {
        $recentTo = $anchor->endOfDay();
        $recentFrom = $anchor->subDays($recentDays - 1)->startOfDay();
        $priorTo = $recentFrom->subSecond();
        $priorFrom = $priorTo->subDays($priorDays - 1)->startOfDay();

        $prior = $this->unitsByProduct([
            'from' => $priorFrom,
            'to' => $priorTo,
            'channel' => $filters['channel'] ?? null,
            'store_id' => $filters['store_id'] ?? null,
        ]);
        $recent = $this->unitsByProduct([
            'from' => $recentFrom,
            'to' => $recentTo,
            'channel' => $filters['channel'] ?? null,
            'store_id' => $filters['store_id'] ?? null,
        ]);

        $stock = $this->stockByProduct();
        $ids = $prior->filter(fn ($units) => $units >= $minPriorUnits)->keys()
            ->filter(fn ($id) => (int) ($recent[$id] ?? 0) === 0)
            ->filter(fn ($id) => (int) ($stock[$id] ?? 0) > 0)
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        $lastSold = $this->lastSoldAtByProduct($ids->all(), $filters);

        return Product::query()
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->where(fn ($w) => $w->where('code', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%"));
            })
            ->orderBy('name')
            ->get()
            ->map(function (Product $product) use ($prior, $recent, $stock, $lastSold, $recentDays, $priorDays) {
                $product->setAttribute('units_prior', (int) ($prior[$product->id] ?? 0));
                $product->setAttribute('units_recent', (int) ($recent[$product->id] ?? 0));
                $product->setAttribute('stock_on_hand', (int) ($stock[$product->id] ?? 0));
                $product->setAttribute('last_sold_at', $lastSold[$product->id] ?? null);
                $product->setAttribute('stock_value', round($product->stock_on_hand * (float) $product->salePriceWithVat(), 2));
                $product->setAttribute('signal', "Vendió {$product->units_prior} u. en {$priorDays}d · 0 en {$recentDays}d");

                return $product;
            })
            ->sortByDesc('units_prior')
            ->values();
    }

    /**
     * @param  array{channel: ?string, store_id: ?int, q: ?string}  $filters
     * @return Collection<int, object>
     */
    public function liquidationCandidates(array $filters, CarbonImmutable $anchor, int $idleDays = 45): Collection
    {
        $cutoff = $anchor->subDays($idleDays)->endOfDay();
        $stock = $this->stockByProduct()->filter(fn ($qty) => $qty > 0);
        if ($stock->isEmpty()) {
            return collect();
        }

        $lastSold = $this->lastSoldAtByProduct($stock->keys()->all(), $filters);

        $products = Product::query()
            ->whereIn('id', $stock->keys())
            ->where('is_active', true)
            ->where('on_demand', false)
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->where(fn ($w) => $w->where('code', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%"));
            })
            ->get(['id', 'code', 'name', 'unit', 'sale_price_without_vat', 'is_active', 'on_demand']);

        return $products
            ->map(function (Product $product) use ($stock, $lastSold, $cutoff, $anchor, $idleDays) {
                $last = $lastSold[$product->id] ?? null;
                $lastAt = $last ? CarbonImmutable::parse($last) : null;
                if (! ($lastAt === null || $lastAt->lte($cutoff))) {
                    return null;
                }

                $days = $lastAt ? $lastAt->diffInDays($anchor) : null;
                $product->setAttribute('stock_on_hand', (int) ($stock[$product->id] ?? 0));
                $product->setAttribute('last_sold_at', $last);
                $product->setAttribute('days_idle', $days);
                $product->setAttribute('stock_value', round($product->stock_on_hand * (float) $product->salePriceWithVat(), 2));
                $product->setAttribute(
                    'signal',
                    $lastAt === null
                        ? 'Nunca vendido · con stock'
                        : "Sin venta hace {$days} días"
                );

                return $product;
            })
            ->filter()
            ->sortByDesc('stock_value')
            ->values();
    }

    /**
     * Tendencia semanal del negocio + productos que suben/bajan.
     *
     * @param  array{channel: ?string, store_id: ?int, q: ?string}  $filters
     * @return array<string, mixed>
     */
    public function trend(array $filters, CarbonImmutable $anchor, int $weeks = 12, int $limit = 12): array
    {
        $end = $anchor->endOfWeek(CarbonImmutable::SUNDAY);
        $start = $end->subWeeks($weeks - 1)->startOfWeek(CarbonImmutable::MONDAY);

        $weekKeys = [];
        for ($cursor = $start; $cursor->lte($end); $cursor = $cursor->addWeek()) {
            $weekKeys[] = [
                'key' => $cursor->format('o-\WW'),
                'label' => $cursor->format('d/m'),
            ];
        }

        $weeklyRaw = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', '!=', Sale::STATUS_VOIDED)
            ->where('sales.status', '!=', Sale::STATUS_RETURNED)
            ->whereBetween('sales.sold_at', [$start, $end])
            ->when($filters['channel'] ?? null, fn ($q, $channel) => $q->where('sales.channel', $channel))
            ->when($filters['store_id'] ?? null, fn ($q, $storeId) => $q->where('sales.store_id', $storeId))
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->whereExists(function ($exists) use ($term) {
                    $exists->selectRaw('1')
                        ->from('products')
                        ->whereColumn('products.id', 'sale_items.product_id')
                        ->where(function ($w) use ($term) {
                            $w->where('products.code', 'like', "%{$term}%")
                                ->orWhere('products.name', 'like', "%{$term}%");
                        });
                });
            })
            ->groupByRaw('YEARWEEK(sales.sold_at, 3)')
            ->selectRaw("
                YEARWEEK(sales.sold_at, 3) AS yw,
                DATE_FORMAT(MIN(sales.sold_at), '%x-W%v') AS week_key,
                SUM(sale_items.quantity) AS units,
                SUM(sale_items.line_total) AS revenue
            ")
            ->get()
            ->keyBy(fn ($row) => $this->normalizeWeekKey((string) $row->week_key, (int) $row->yw));

        $weekly = [];
        $maxUnits = 1;
        foreach ($weekKeys as $week) {
            $point = $weeklyRaw->get($week['key']);
            $units = (int) ($point->units ?? 0);
            $maxUnits = max($maxUnits, $units);
            $weekly[] = [
                'key' => $week['key'],
                'label' => $week['label'],
                'units' => $units,
                'revenue' => round((float) ($point->revenue ?? 0), 2),
            ];
        }

        $half = (int) floor(count($weekKeys) / 2);
        $firstKeys = array_column(array_slice($weekKeys, 0, $half), 'key');
        $secondKeys = array_column(array_slice($weekKeys, $half), 'key');

        $productRows = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.status', '!=', Sale::STATUS_VOIDED)
            ->where('sales.status', '!=', Sale::STATUS_RETURNED)
            ->whereBetween('sales.sold_at', [$start, $end])
            ->when($filters['channel'] ?? null, fn ($q, $channel) => $q->where('sales.channel', $channel))
            ->when($filters['store_id'] ?? null, fn ($q, $storeId) => $q->where('sales.store_id', $storeId))
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->where(fn ($w) => $w->where('products.code', 'like', "%{$term}%")->orWhere('products.name', 'like', "%{$term}%"));
            })
            ->groupBy('sale_items.product_id', 'products.code', 'products.name')
            ->selectRaw('sale_items.product_id, products.code, products.name, SUM(sale_items.quantity) AS total_units')
            ->orderByDesc('total_units')
            ->limit($limit)
            ->get();

        $movers = [];
        if ($productRows->isNotEmpty()) {
            $ids = $productRows->pluck('product_id')->all();
            $byProductWeek = DB::table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->whereIn('sale_items.product_id', $ids)
                ->where('sales.status', '!=', Sale::STATUS_VOIDED)
                ->where('sales.status', '!=', Sale::STATUS_RETURNED)
                ->whereBetween('sales.sold_at', [$start, $end])
                ->when($filters['channel'] ?? null, fn ($q, $channel) => $q->where('sales.channel', $channel))
                ->when($filters['store_id'] ?? null, fn ($q, $storeId) => $q->where('sales.store_id', $storeId))
                ->groupBy('sale_items.product_id')
                ->groupByRaw('YEARWEEK(sales.sold_at, 3)')
                ->selectRaw("
                    sale_items.product_id,
                    YEARWEEK(sales.sold_at, 3) AS yw,
                    DATE_FORMAT(MIN(sales.sold_at), '%x-W%v') AS week_key,
                    SUM(sale_items.quantity) AS units
                ")
                ->get()
                ->groupBy('product_id');

            foreach ($productRows as $row) {
                $map = [];
                foreach ($byProductWeek->get($row->product_id, collect()) as $point) {
                    $map[$this->normalizeWeekKey((string) $point->week_key, (int) $point->yw)] = (int) $point->units;
                }
                $first = 0;
                foreach ($firstKeys as $key) {
                    $first += $map[$key] ?? 0;
                }
                $second = 0;
                foreach ($secondKeys as $key) {
                    $second += $map[$key] ?? 0;
                }
                $delta = $this->deltaPct($second, $first);
                $direction = $delta === null ? 'flat' : ($delta >= 15 ? 'up' : ($delta <= -15 ? 'down' : 'flat'));

                $movers[] = [
                    'id' => (int) $row->product_id,
                    'code' => $row->code,
                    'name' => $row->name,
                    'total' => (int) $row->total_units,
                    'first_half' => $first,
                    'second_half' => $second,
                    'delta' => $delta,
                    'direction' => $direction,
                ];
            }
        }

        $peak = collect($weekly)->sortByDesc('units')->first();
        $last4 = array_slice($weekly, -4);
        $prev4 = array_slice($weekly, -8, 4);
        $last4Units = array_sum(array_column($last4, 'units'));
        $prev4Units = array_sum(array_column($prev4, 'units'));

        return [
            'weeks' => $weekly,
            'max_units' => $maxUnits,
            'movers' => $movers,
            'peak' => $peak,
            'recent_delta' => $this->deltaPct($last4Units, $prev4Units),
            'recent_units' => $last4Units,
            'prior_units' => $prev4Units,
        ];
    }

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable, channel: ?string, store_id: ?int, q: ?string}  $filters
     * @return array{units: int, revenue: float, skus: int}
     */
    private function periodTotals(array $filters): array
    {
        $row = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->join('products', 'products.id', '=', 'sale_items.product_id')
                    ->where(fn ($w) => $w->where('products.code', 'like', "%{$term}%")->orWhere('products.name', 'like', "%{$term}%"));
            })
            ->where('sales.status', '!=', Sale::STATUS_VOIDED)
            ->where('sales.status', '!=', Sale::STATUS_RETURNED)
            ->whereBetween('sales.sold_at', [$filters['from'], $filters['to']])
            ->when($filters['channel'] ?? null, fn ($q, $channel) => $q->where('sales.channel', $channel))
            ->when($filters['store_id'] ?? null, fn ($q, $storeId) => $q->where('sales.store_id', $storeId))
            ->selectRaw('COALESCE(SUM(sale_items.quantity), 0) AS units')
            ->selectRaw('COALESCE(SUM(sale_items.line_total), 0) AS revenue')
            ->selectRaw('COUNT(DISTINCT sale_items.product_id) AS skus')
            ->first();

        return [
            'units' => (int) ($row->units ?? 0),
            'revenue' => round((float) ($row->revenue ?? 0), 2),
            'skus' => (int) ($row->skus ?? 0),
        ];
    }

    private function deltaPct(float|int $current, float|int $previous): ?float
    {
        if ((float) $previous == 0.0) {
            return (float) $current > 0 ? 100.0 : null;
        }

        return round((((float) $current - (float) $previous) / (float) $previous) * 100, 1);
    }

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable, channel: ?string, store_id: ?int}  $filters
     * @return Collection<int, int>
     */
    private function unitsByProduct(array $filters): Collection
    {
        return DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', '!=', Sale::STATUS_VOIDED)
            ->where('sales.status', '!=', Sale::STATUS_RETURNED)
            ->whereBetween('sales.sold_at', [$filters['from'], $filters['to']])
            ->when($filters['channel'], fn ($q, $channel) => $q->where('sales.channel', $channel))
            ->when($filters['store_id'], fn ($q, $storeId) => $q->where('sales.store_id', $storeId))
            ->groupBy('sale_items.product_id')
            ->selectRaw('sale_items.product_id, SUM(sale_items.quantity) AS units')
            ->pluck('units', 'product_id')
            ->map(fn ($units) => (int) $units);
    }

    /**
     * @return Collection<int, int>
     */
    private function stockByProduct(): Collection
    {
        return DB::table('inventory_lots')
            ->selectRaw('product_id, SUM(quantity_remaining) AS stock_on_hand')
            ->groupBy('product_id')
            ->pluck('stock_on_hand', 'product_id')
            ->map(fn ($qty) => (int) $qty);
    }

    /**
     * @param  list<int>  $productIds
     * @param  array{channel: ?string, store_id: ?int}  $filters
     * @return array<int, string|null>
     */
    private function lastSoldAtByProduct(array $productIds, array $filters): array
    {
        if ($productIds === []) {
            return [];
        }

        return DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereIn('sale_items.product_id', $productIds)
            ->where('sales.status', '!=', Sale::STATUS_VOIDED)
            ->where('sales.status', '!=', Sale::STATUS_RETURNED)
            ->when($filters['channel'] ?? null, fn ($q, $channel) => $q->where('sales.channel', $channel))
            ->when($filters['store_id'] ?? null, fn ($q, $storeId) => $q->where('sales.store_id', $storeId))
            ->groupBy('sale_items.product_id')
            ->selectRaw('sale_items.product_id, MAX(sales.sold_at) AS last_sold_at')
            ->pluck('last_sold_at', 'product_id')
            ->all();
    }

    private function normalizeWeekKey(string $dateFormatKey, int $yearWeek): string
    {
        if (preg_match('/^\d{4}-W\d{2}$/', $dateFormatKey)) {
            return $dateFormatKey;
        }

        $year = intdiv($yearWeek, 100);
        $week = $yearWeek % 100;

        return sprintf('%d-W%02d', $year, $week);
    }
}
