<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\Store;
use App\Services\ProductDecisionService;
use App\Services\ProductSalesReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductDecisionController extends Controller
{
    public function __construct(
        private ProductDecisionService $decisions,
        private ProductSalesReportService $salesReport,
    ) {}

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $section = $filters['section'];
        $analysis = $this->decisions->analyze($filters);

        return view('inventory.decisions.index', [
            'section' => $section,
            'sections' => ProductDecisionService::SECTIONS,
            'filters' => $filters,
            'periods' => array_filter(
                ProductSalesReportService::PERIODS,
                fn ($key) => $key !== 'all',
                ARRAY_FILTER_USE_KEY,
            ),
            'channels' => Sale::CHANNEL_LABELS,
            'stores' => Store::query()->orderBy('name')->get(['id', 'name']),
            'analysis' => $analysis,
            'canSeeCosts' => $request->user()->can('inventory.costs'),
        ]);
    }

    /**
     * @return array{
     *     section: string,
     *     period: string,
     *     from: ?CarbonImmutable,
     *     to: ?CarbonImmutable,
     *     from_input: ?string,
     *     to_input: ?string,
     *     channel: ?string,
     *     store_id: ?int,
     *     q: ?string,
     *     min_days: int
     * }
     */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'section' => ['nullable', Rule::in(array_keys(ProductDecisionService::SECTIONS))],
            'period' => ['nullable', Rule::in(array_keys(ProductSalesReportService::PERIODS))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'channel' => ['nullable', Rule::in(array_keys(Sale::CHANNEL_LABELS))],
            'store_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'min_days' => ['nullable', 'integer', Rule::in(ProductDecisionService::UNDELIVERED_DAY_OPTIONS)],
        ]);

        $period = $data['period'] ?? '30d';
        if ($period === 'all') {
            $period = '30d';
        }
        [$from, $to] = $this->salesReport->range($period, $data['from'] ?? null, $data['to'] ?? null);

        return [
            'section' => $data['section'] ?? 'overview',
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'from_input' => $data['from'] ?? null,
            'to_input' => $data['to'] ?? null,
            'channel' => $data['channel'] ?? null,
            'store_id' => isset($data['store_id']) ? (int) $data['store_id'] : null,
            'q' => $data['q'] ?? null,
            'min_days' => (int) ($data['min_days'] ?? 7),
        ];
    }
}
