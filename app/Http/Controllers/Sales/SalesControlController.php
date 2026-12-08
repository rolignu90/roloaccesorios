<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Services\SaleOriginBucketService;
use App\Services\SalesControlService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesControlController extends Controller
{
    public function __construct(
        private SalesControlService $control,
        private SaleOriginBucketService $origins,
    ) {}

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $report = $this->control->report($request->user(), $filters);

        $perPage = 100;
        $page = max(1, (int) $request->input('page', 1));
        $sales = new LengthAwarePaginator(
            $report['sales']->forPage($page, $perPage)->values(),
            $report['sales']->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->except('page')],
        );

        return view('sales.control.index', [
            'report' => $report,
            'sales' => $sales,
            'filters' => $filters,
            'preset' => (string) $request->input('preset', $request->hasAny(['from', 'to']) ? '' : 'today'),
            'presets' => $this->control->presets(),
            'groups' => SalesControlService::GROUPS,
            'statuses' => SalesControlService::STATUS_FILTERS,
            'originLabels' => $this->origins->labels(),
            'sellers' => Seller::query()->orderBy('name')->get(['id', 'name']),
            'canSeeProfit' => (bool) $request->user()?->can('inventory.costs'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $report = $this->control->report($request->user(), $filters);
        $canSeeProfit = (bool) $request->user()?->can('inventory.costs');
        $payments = config('sales.payment_methods', []);

        $filename = 'control-ventas-'.$filters['from']->format('Ymd').'-'.$filters['to']->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($report, $canSeeProfit, $payments) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $header = ['Fecha', 'Hora', 'Venta', 'Cliente', 'Vendedor', 'Entrega', 'Pago', 'Estado', 'Envío cobrado', 'Total', 'Se queda mensajero', 'A liquidar'];
            if ($canSeeProfit) {
                $header[] = 'Ganancia';
            }
            fputcsv($out, $header);

            foreach ($report['sales'] as $sale) {
                $row = [
                    $sale->sold_at->format('d/m/Y'),
                    $sale->sold_at->format('H:i'),
                    $sale->number,
                    $sale->customer?->name,
                    $sale->seller?->name,
                    $sale->origin_label,
                    $payments[$sale->payment_method] ?? $sale->payment_method,
                    $sale->statusLabel(),
                    number_format((float) $sale->shipping_amount, 2, '.', ''),
                    number_format((float) $sale->total, 2, '.', ''),
                    $sale->settles ? number_format((float) $sale->messenger_fee, 2, '.', '') : '',
                    $sale->settles ? number_format((float) $sale->messenger_due, 2, '.', '') : '',
                ];
                if ($canSeeProfit) {
                    $row[] = number_format((float) $sale->profit, 2, '.', '');
                }
                fputcsv($out, $row);
            }

            $totals = $report['totals'];
            $footer = ['', '', 'TOTAL', $totals['count'].' ventas', '', '', '', '', number_format($totals['shipping'], 2, '.', ''), number_format($totals['total'], 2, '.', ''), number_format($totals['messenger_fee'], 2, '.', ''), number_format($totals['messenger_due'], 2, '.', '')];
            if ($canSeeProfit) {
                $footer[] = number_format($totals['profit'], 2, '.', '');
            }
            fputcsv($out, $footer);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{from: Carbon, to: Carbon, group: string, origin: ?string, seller_id: ?int, status: string}
     */
    private function filters(Request $request): array
    {
        $presets = $this->control->presets();
        $presetKey = (string) $request->input('preset', $request->hasAny(['from', 'to']) ? '' : 'today');
        $preset = $presets[$presetKey] ?? null;

        $from = $preset['from'] ?? ($request->filled('from') ? Carbon::parse((string) $request->input('from')) : now()->startOfMonth());
        $to = $preset['to'] ?? ($request->filled('to') ? Carbon::parse((string) $request->input('to')) : now());
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $group = (string) $request->input('group', $preset['group'] ?? 'day');
        if (! array_key_exists($group, SalesControlService::GROUPS)) {
            $group = 'day';
        }

        $origin = (string) $request->input('origin', '');
        if (! array_key_exists($origin, $this->origins->labels())) {
            $origin = null;
        }

        $status = (string) $request->input('status', 'active');
        if (! array_key_exists($status, SalesControlService::STATUS_FILTERS)) {
            $status = 'active';
        }

        return [
            'from' => $from->copy()->startOfDay(),
            'to' => $to->copy()->endOfDay(),
            'group' => $group,
            'origin' => $origin,
            'seller_id' => $request->filled('seller_id') ? (int) $request->input('seller_id') : null,
            'status' => $status,
        ];
    }
}
