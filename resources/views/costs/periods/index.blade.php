@extends('layouts.app')

@section('title', 'Ventas por período')

@section('content')
@php
    $groupLabels = [
        'day' => 'Día',
        'week' => 'Semana',
        'month' => 'Mes',
    ];
    $chartPayload = [
        'labels' => $rows->pluck('label')->values()->all(),
        'salesCount' => $rows->pluck('sales_count')->map(fn ($v) => (int) $v)->values()->all(),
        'salesWithVat' => $rows->pluck('sales_total_with_vat')->map(fn ($v) => (float) $v)->values()->all(),
        'realMargin' => $rows->pluck('real_margin_with_vat')->map(fn ($v) => (float) $v)->values()->all(),
        'netResult' => $rows->pluck('net_result_with_vat')->map(fn ($v) => (float) $v)->values()->all(),
        'netResultRealized' => $rows->pluck('net_result_realized_with_vat')->map(fn ($v) => (float) $v)->values()->all(),
        'returnsLoss' => $rows->pluck('returns_loss')->map(fn ($v) => (float) $v)->values()->all(),
        'expenses' => $rows->pluck('expenses_total')->map(fn ($v) => (float) $v)->values()->all(),
        'groupLabel' => $groupLabels[$groupBy] ?? 'Período',
    ];

    $bestKey = $bestMonth->key ?? null;
    $worstKey = $worstMonth->key ?? null;
    $monthlyChart = [
        'labels' => $monthlyRows->pluck('label')->values()->all(),
        'salesWithVat' => $monthlyRows->pluck('sales_total_with_vat')->map(fn ($v) => (float) $v)->values()->all(),
        'realMargin' => $monthlyRows->pluck('real_margin_with_vat')->map(fn ($v) => (float) $v)->values()->all(),
        'netResult' => $monthlyRows->pluck('net_result_with_vat')->map(fn ($v) => (float) $v)->values()->all(),
        'netResultRealized' => $monthlyRows->pluck('net_result_realized_with_vat')->map(fn ($v) => (float) $v)->values()->all(),
        'salesCount' => $monthlyRows->pluck('sales_count')->map(fn ($v) => (int) $v)->values()->all(),
        'keys' => $monthlyRows->pluck('key')->values()->all(),
        'bestKey' => $bestKey,
        'worstKey' => $worstKey,
    ];
@endphp
@php
    $tipReal = 'Margen real = total cobrado (productos c/IVA + envío cobrado) − COGS − costo del courier y comisión COD.';
    $tipCogs = 'Costo de lo vendido (FIFO).';
@endphp
<x-page-header title="Contabilidad · Por período">
    <p class="page-header-sub">Compara por {{ strtolower($groupLabels[$groupBy] ?? 'día') }}. <strong>Esperado</strong> = si todo se entrega · <strong>Real</strong> = solo entregadas − gastos − flete de devoluciones.</p>
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('accounting.dashboard') }}">Resumen</a>
        <a class="btn btn-secondary" href="{{ route('costs.dashboard') }}">Resultado</a>
        <a class="btn btn-secondary" href="{{ route('costs.sellers') }}">Por vendedor</a>
        <a class="btn btn-secondary" href="{{ route('costs.channels') }}">Por entrega</a>
    </x-slot:actions>
</x-page-header>

<section class="card filter-card" aria-label="Período">
    @include('accounting._periods')
    <form method="GET" action="{{ route('costs.periods') }}" role="search" aria-label="Filtrar por período">
        <div class="filters">
            <x-field label="Agrupar" for="f-group">
                <select id="f-group" name="group" data-no-search>
                    @foreach ($groupLabels as $value => $label)
                        <option value="{{ $value }}" @selected($groupBy === $value)>Por {{ strtolower($label) }}</option>
                    @endforeach
                </select>
            </x-field>
            <x-field label="Desde" for="from"><input id="from" type="date" name="from" value="{{ $from->toDateString() }}"></x-field>
            <x-field label="Hasta" for="to"><input id="to" type="date" name="to" value="{{ $to->toDateString() }}"></x-field>
            <div class="filters-actions"><button class="btn" type="submit">Filtrar</button></div>
        </div>
    </form>
</section>

@if ($monthlyRows->isNotEmpty())
    <section class="card mb-4">
        <div class="card-header">
            <div>
                <h2>Ventas y margen real por mes</h2>
                <span class="muted">
                    {{ $monthlyRows->first()?->label }} – {{ $monthlyRows->last()?->label }}.
                    Barras = ventas · líneas = margen real y resultado (después de gastos/devoluciones).
                </span>
            </div>
        </div>
        <div class="kpis">
            @if ($bestMonth)
                <x-kpi label="Mejor mes (ventas)" tone="ok" :value="$bestMonth->label" :hint="money($bestMonth->sales_total_with_vat).' · margen real '.money($bestMonth->real_margin_with_vat)" />
            @endif
            @if ($worstMonth)
                <x-kpi label="Mes más bajo (ventas)" tone="danger" :value="$worstMonth->label" :hint="money($worstMonth->sales_total_with_vat).' · margen real '.money($worstMonth->real_margin_with_vat)" />
            @endif
            <x-kpi label="Promedio ventas" :value="money($monthlyRows->avg('sales_total_with_vat'))" :hint="'Margen real prom. '.money($monthlyRows->avg('real_margin_with_vat'))" />
            <x-kpi label="Promedio resultado" :value="money($monthlyRows->avg('net_result_with_vat'))" hint="Tras gastos y devoluciones" />
        </div>
        {{-- Chart.js needs a sized, positioned box --}}
        <div style="position:relative;height:min(400px,60vh)">
            <canvas id="chart-monthly-sales" aria-label="Gráfico de ventas y margen real por mes"></canvas>
        </div>
    </section>
@endif

<div class="kpis">
    <x-kpi label="# Ventas (esperado)" :value="$totals->sales_count" hint="abiertas + entregadas" />
    <x-kpi label="Productos c/IVA" :value="money($totals->sales_total_with_vat)" />
    <x-kpi label="Margen real esperado" :value="money($totals->real_margin_with_vat)" hint="abiertas + entregadas" :title="$tipReal" />
    <x-kpi label="Resultado esperado" accent :value="money($totals->net_result_with_vat)" hint="si todo llega" />
    <x-kpi label="Margen real (entregadas)" :value="money($totals->realized_margin_with_vat ?? 0)" hint="solo entregadas" :title="$tipReal" />
    <x-kpi label="Resultado real" accent :tone="($totals->net_result_realized_with_vat ?? 0) < 0 ? 'danger' : null" :value="money($totals->net_result_realized_with_vat ?? 0)" hint="tiempo real" />
    <x-kpi label="Pendientes" tone="warn" :value="(int) ($totals->pending_sales_count ?? 0)" :hint="money($totals->pending_margin_with_vat ?? 0).' margen real'" />
    <x-kpi label="# Devoluciones" :value="$totals->returns_count" />
    <x-kpi label="Pérdida devoluciones" tone="danger" :value="money($totals->returns_loss)" />
    <x-kpi label="Gastos" :value="money($totals->expenses_total)" />
</div>

@if ($rows->isNotEmpty())
    <section class="card mb-4">
        <div class="card-header">
            <h2>Ventas vs margen vs resultado</h2>
            <span class="muted">Compara dinero por {{ strtolower($groupLabels[$groupBy] ?? 'período') }}.</span>
        </div>
        <div style="position:relative;height:min(360px,55vh)">
            <canvas id="chart-money" aria-label="Gráfico de ventas, margen y resultado"></canvas>
        </div>
    </section>

    <div class="grid-2 mb-4">
        <section class="card">
            <div class="card-header"><h2># Ventas</h2></div>
            <div style="position:relative;height:min(280px,45vh)">
                <canvas id="chart-count" aria-label="Gráfico de cantidad de ventas"></canvas>
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h2>Gastos y pérdida por devoluciones</h2></div>
            <div style="position:relative;height:min(280px,45vh)">
                <canvas id="chart-costs" aria-label="Gráfico de gastos y devoluciones"></canvas>
            </div>
        </section>
    </div>
@endif

<section class="card card-flush">
    <div class="card-header"><h2>Detalle por {{ strtolower($groupLabels[$groupBy] ?? 'período') }}</h2></div>
    <x-table class="table-compact">
        <thead>
            <tr>
                <th rowspan="2">Período</th>
                <th class="num" rowspan="2"># Ventas</th>
                <th class="group" colspan="2" title="Solo productos, sin envío cobrado.">Productos</th>
                <th class="num" rowspan="2" title="{{ $tipCogs }}">COGS</th>
                <th class="num" rowspan="2" title="{{ $tipReal }} Ventas abiertas + entregadas.">Margen real esp.</th>
                <th class="num" rowspan="2" title="Ventas confirmadas o en ruta.">Pend.</th>
                <th class="group" colspan="2">Devoluciones</th>
                <th class="num" rowspan="2">Gastos</th>
                <th class="group" colspan="2">Resultado</th>
            </tr>
            <tr>
                <th class="num">s/IVA</th>
                <th class="num">c/IVA</th>
                <th class="num">#</th>
                <th class="num" title="Flete perdido en devoluciones.">Pérdida</th>
                <th class="num" title="Si todo lo confirmado/en ruta se entrega.">Esperado</th>
                <th class="num" title="Solo entregadas − gastos − flete de devoluciones.">Real</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="nowrap">
                        <span class="cell-title">{{ $row->label }}</span>
                        @if ($groupBy !== 'day')
                            <span class="cell-sub">{{ \Illuminate\Support\Carbon::parse($row->period_start)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($row->period_end)->format('d/m/Y') }}</span>
                        @endif
                    </td>
                    <td class="num">{{ $row->sales_count }}</td>
                    <td class="num"><x-money :value="$row->sales_total" /></td>
                    <td class="num"><x-money :value="$row->sales_total_with_vat" /></td>
                    <td class="num"><x-money :value="$row->cogs_total" /></td>
                    <td class="num"><x-money :value="$row->real_margin_with_vat" /></td>
                    <td class="num">{{ (int) ($row->pending_sales_count ?? 0) }}</td>
                    <td class="num">{{ $row->returns_count }}</td>
                    <td class="num"><x-money :value="$row->returns_loss" /></td>
                    <td class="num"><x-money :value="$row->expenses_total" /></td>
                    <td class="num strong"><x-money :value="$row->net_result_with_vat" /></td>
                    <td class="num strong"><x-money :value="$row->net_result_realized_with_vat ?? 0" /></td>
                </tr>
            @empty
                <x-empty :colspan="12" title="Sin datos">No hay datos en el período.</x-empty>
            @endforelse
        </tbody>
        @if ($rows->isNotEmpty())
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td class="num">{{ $totals->sales_count }}</td>
                    <td class="num"><x-money :value="$totals->sales_total" /></td>
                    <td class="num"><x-money :value="$totals->sales_total_with_vat" /></td>
                    <td class="num"><x-money :value="$totals->cogs_total" /></td>
                    <td class="num"><x-money :value="$totals->real_margin_with_vat" /></td>
                    <td class="num">{{ (int) ($totals->pending_sales_count ?? 0) }}</td>
                    <td class="num">{{ $totals->returns_count }}</td>
                    <td class="num"><x-money :value="$totals->returns_loss" /></td>
                    <td class="num"><x-money :value="$totals->expenses_total" /></td>
                    <td class="num"><x-money :value="$totals->net_result_with_vat" /></td>
                    <td class="num"><x-money :value="$totals->net_result_realized_with_vat ?? 0" /></td>
                </tr>
            </tfoot>
        @endif
    </x-table>
</section>

@if ($rows->isNotEmpty() || $monthlyRows->isNotEmpty())
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
(() => {
    const data = @json($chartPayload);
    const monthly = @json($monthlyChart);
    // Axis ticks: shared formatter without cents ("$1,234"); tooltips: full "$1,234.50".
    const moneyTick = (value) => window.crmMoney(Math.round(Number(value))).replace(/\.00$/, '');
    const moneyTip = (value) => window.crmMoney(value);

    const commonOptions = {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { position: 'bottom' },
            tooltip: {
                callbacks: {
                    label: (ctx) => {
                        const label = ctx.dataset.label || '';
                        const raw = ctx.parsed.y ?? ctx.parsed;
                        if (ctx.dataset.yAxisID === 'yCount' || ctx.dataset.isCount) {
                            return `${label}: ${raw}`;
                        }
                        return `${label}: ${moneyTip(raw)}`;
                    },
                },
            },
        },
        scales: {
            x: {
                ticks: {
                    maxRotation: 45,
                    minRotation: 0,
                    autoSkip: true,
                    maxTicksLimit: 14,
                },
            },
        },
    };

    const monthlyEl = document.getElementById('chart-monthly-sales');
    if (monthlyEl && window.Chart && monthly.labels?.length) {
        const barColors = monthly.keys.map((key) => {
            if (key === monthly.bestKey && key === monthly.worstKey) return 'rgba(17, 17, 17, 0.8)';
            if (key === monthly.bestKey) return 'rgba(15, 118, 110, 0.9)';
            if (key === monthly.worstKey) return 'rgba(185, 28, 28, 0.85)';
            return 'rgba(30, 64, 175, 0.75)';
        });

        new Chart(monthlyEl, {
            type: 'bar',
            data: {
                labels: monthly.labels,
                datasets: [
                    {
                        type: 'bar',
                        label: 'Productos c/IVA',
                        data: monthly.salesWithVat,
                        backgroundColor: barColors,
                        borderRadius: 5,
                        order: 4,
                        yAxisID: 'y',
                    },
                    {
                        type: 'line',
                        label: 'Margen real',
                        data: monthly.realMargin,
                        borderColor: '#0f766e',
                        backgroundColor: 'rgba(15, 118, 110, 0.12)',
                        borderWidth: 2.5,
                        tension: 0.25,
                        pointRadius: 3,
                        pointBackgroundColor: '#0f766e',
                        order: 1,
                        yAxisID: 'y',
                    },
                    {
                        type: 'line',
                        label: 'Resultado esperado',
                        data: monthly.netResult,
                        borderColor: '#e85d04',
                        backgroundColor: 'rgba(232, 93, 4, 0.12)',
                        borderWidth: 2.5,
                        tension: 0.25,
                        pointRadius: 3,
                        pointBackgroundColor: '#e85d04',
                        order: 2,
                        yAxisID: 'y',
                    },
                    {
                        type: 'line',
                        label: 'Resultado real',
                        data: monthly.netResultRealized,
                        borderColor: '#15803d',
                        backgroundColor: 'rgba(21, 128, 61, 0.12)',
                        borderWidth: 2.5,
                        tension: 0.25,
                        pointRadius: 3,
                        pointBackgroundColor: '#15803d',
                        order: 2,
                        yAxisID: 'y',
                    },
                    {
                        type: 'line',
                        label: '# Ventas',
                        data: monthly.salesCount,
                        borderColor: '#64748b',
                        backgroundColor: 'rgba(100, 116, 139, 0.12)',
                        borderWidth: 2,
                        borderDash: [5, 4],
                        tension: 0.25,
                        pointRadius: 2,
                        pointBackgroundColor: '#64748b',
                        order: 3,
                        yAxisID: 'yCount',
                        isCount: true,
                    },
                ],
            },
            options: {
                ...commonOptions,
                plugins: {
                    ...commonOptions.plugins,
                    legend: {
                        position: 'bottom',
                        labels: {
                            generateLabels(chart) {
                                const items = Chart.defaults.plugins.legend.labels.generateLabels(chart);
                                items.push({
                                    text: 'Mejor mes (ventas)',
                                    fillStyle: 'rgba(15, 118, 110, 0.9)',
                                    strokeStyle: 'rgba(15, 118, 110, 0.9)',
                                    lineWidth: 0,
                                    hidden: false,
                                    datasetIndex: -1,
                                });
                                items.push({
                                    text: 'Mes más bajo (ventas)',
                                    fillStyle: 'rgba(185, 28, 28, 0.85)',
                                    strokeStyle: 'rgba(185, 28, 28, 0.85)',
                                    lineWidth: 0,
                                    hidden: false,
                                    datasetIndex: -1,
                                });
                                return items;
                            },
                        },
                    },
                },
                scales: {
                    ...commonOptions.scales,
                    y: {
                        beginAtZero: true,
                        position: 'left',
                        ticks: { callback: moneyTick },
                        title: { display: true, text: 'USD c/IVA' },
                    },
                    yCount: {
                        beginAtZero: true,
                        position: 'right',
                        grid: { drawOnChartArea: false },
                        ticks: { precision: 0 },
                        title: { display: true, text: '# ventas' },
                    },
                },
            },
        });
    }

    const moneyEl = document.getElementById('chart-money');
    if (moneyEl && window.Chart && data.labels?.length) {
        new Chart(moneyEl, {
            type: 'bar',
            data: {
                labels: data.labels,
                datasets: [
                    {
                        type: 'bar',
                        label: 'Productos c/IVA',
                        data: data.salesWithVat,
                        backgroundColor: 'rgba(17, 17, 17, 0.75)',
                        borderRadius: 4,
                        order: 3,
                    },
                    {
                        type: 'line',
                        label: 'Margen real esperado',
                        data: data.realMargin,
                        borderColor: '#0f766e',
                        backgroundColor: 'rgba(15, 118, 110, 0.15)',
                        borderWidth: 2.5,
                        tension: 0.25,
                        pointRadius: 3,
                        order: 1,
                    },
                    {
                        type: 'line',
                        label: 'Resultado esperado',
                        data: data.netResult,
                        borderColor: '#e85d04',
                        backgroundColor: 'rgba(232, 93, 4, 0.12)',
                        borderWidth: 2.5,
                        tension: 0.25,
                        pointRadius: 3,
                        order: 2,
                    },
                    {
                        type: 'line',
                        label: 'Resultado real',
                        data: data.netResultRealized,
                        borderColor: '#15803d',
                        backgroundColor: 'rgba(21, 128, 61, 0.12)',
                        borderWidth: 2.5,
                        tension: 0.25,
                        pointRadius: 3,
                        order: 2,
                    },
                ],
            },
            options: {
                ...commonOptions,
                scales: {
                    ...commonOptions.scales,
                    y: {
                        beginAtZero: true,
                        ticks: { callback: moneyTick },
                    },
                },
            },
        });
    }

    const countEl = document.getElementById('chart-count');
    if (countEl && window.Chart && data.labels?.length) {
        new Chart(countEl, {
            type: 'bar',
            data: {
                labels: data.labels,
                datasets: [{
                    label: '# Ventas',
                    data: data.salesCount,
                    backgroundColor: 'rgba(30, 64, 175, 0.8)',
                    borderRadius: 4,
                    isCount: true,
                }],
            },
            options: {
                ...commonOptions,
                scales: {
                    ...commonOptions.scales,
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 },
                    },
                },
            },
        });
    }

    const costsEl = document.getElementById('chart-costs');
    if (costsEl && window.Chart && data.labels?.length) {
        new Chart(costsEl, {
            type: 'bar',
            data: {
                labels: data.labels,
                datasets: [
                    {
                        label: 'Gastos',
                        data: data.expenses,
                        backgroundColor: 'rgba(100, 116, 139, 0.85)',
                        borderRadius: 4,
                    },
                    {
                        label: 'Pérdida devoluciones',
                        data: data.returnsLoss,
                        backgroundColor: 'rgba(185, 28, 28, 0.8)',
                        borderRadius: 4,
                    },
                ],
            },
            options: {
                ...commonOptions,
                scales: {
                    ...commonOptions.scales,
                    x: { ...commonOptions.scales.x, stacked: true },
                    y: {
                        stacked: true,
                        beginAtZero: true,
                        ticks: { callback: moneyTick },
                    },
                },
            },
        });
    }
})();
</script>
@endif
@endsection
