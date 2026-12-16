@extends('layouts.app')

@section('title', 'Decisiones de producto')

@push('head')
<style>
    /* Page-scoped: weekly units column chart. */
    .trend-bars { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: .45rem; align-items: end; min-height: 140px; padding: var(--s-2) 0 var(--s-1); }
    .trend-bar { display: flex; flex-direction: column; align-items: center; justify-content: flex-end; gap: .35rem; height: 100%; }
    .trend-bar-fill { width: 100%; max-width: 2.2rem; min-height: 4px; border-radius: var(--radius-sm) var(--radius-sm) 2px 2px; background: linear-gradient(180deg, var(--brand) 0%, var(--signal) 100%); }
    .trend-bar-fill.is-empty { opacity: .2; }
    .trend-bar-label { font-size: .68rem; color: var(--muted); white-space: nowrap; }
    .trend-bar-units { font-size: var(--text-xs); font-weight: 600; font-variant-numeric: tabular-nums; min-height: 1em; }
    .priority-link { display: block; transition: border-color var(--duration-fast) var(--ease); }
    .priority-link:hover { border-color: var(--ink); color: inherit; }
</style>
@endpush

@section('content')
@php
    $periodLabel = $filters['period'] === 'custom'
        ? trim(($filters['from']?->format('d/m/Y') ?? '…').' – '.($filters['to']?->format('d/m/Y') ?? 'hoy'))
        : ($periods[$filters['period']] ?? $filters['period']);
    $kpis = $analysis['kpis'];
    $trend = $analysis['trend'];
    $range = $analysis['range'];
    $queryBase = request()->except(['section', 'page']);

    $fmtKpi = function (array $kpi) {
        return match ($kpi['format']) {
            'money' => money($kpi['value']),
            'decimal' => number_format((float) $kpi['value'], 1),
            default => number_format((int) $kpi['value']),
        };
    };
    $fmtDelta = function (?float $delta) {
        if ($delta === null) {
            return null;
        }
        $sign = $delta > 0 ? '+' : '';

        return $sign.number_format($delta, 1).'%';
    };
    $fmtDate = fn ($value, string $fallback = '—') => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y') : $fallback;
@endphp

<x-page-header title="Decisiones de producto" :subtitle="'KPIs del período · qué empuja, qué se frenó y qué liquidar · '.$periodLabel" />

<nav class="pill-tabs" aria-label="Período">
    @foreach ($periods as $key => $label)
        @continue($key === 'custom')
        <a class="{{ $filters['period'] === $key ? 'active' : '' }}" @if ($filters['period'] === $key) aria-current="page" @endif
           href="{{ route('inventory.decisions.index', array_merge(request()->except(['period', 'from', 'to', 'page']), ['period' => $key])) }}">{{ $label }}</a>
    @endforeach
    <button type="button" id="decision-range-toggle" class="{{ $filters['period'] === 'custom' ? 'active' : '' }}">Rango…</button>
</nav>

<form class="card filter-card" method="GET" action="{{ route('inventory.decisions.index') }}" role="search" aria-label="Filtrar decisiones">
    <input type="hidden" name="section" value="{{ $section }}">
    <input type="hidden" name="period" id="decision-period" value="{{ $filters['period'] }}">
    <div class="filters">
        <span id="decision-range" class="cluster filter-wide" @if ($filters['period'] !== 'custom') style="display:none" @endif>
            <x-field label="Desde" for="decision-from"><input id="decision-from" type="date" name="from" value="{{ $filters['from_input'] }}"></x-field>
            <x-field label="Hasta" for="decision-to"><input id="decision-to" type="date" name="to" value="{{ $filters['to_input'] }}"></x-field>
        </span>
        <x-field label="Buscar" for="decision-q" class="filter-wide">
            <input id="decision-q" type="text" name="q" value="{{ $filters['q'] }}" placeholder="Código o nombre">
        </x-field>
        <x-field label="Canal" for="decision-channel">
            <select id="decision-channel" name="channel" data-no-search>
                <option value="">Todos los canales</option>
                @foreach ($channels as $key => $label)
                    <option value="{{ $key }}" @selected($filters['channel'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        @if ($stores->count() > 1)
            <x-field label="Tienda" for="decision-store">
                <select id="decision-store" name="store_id" data-no-search>
                    <option value="">Todas las tiendas</option>
                    @foreach ($stores as $store)
                        <option value="{{ $store->id }}" @selected($filters['store_id'] === $store->id)>{{ $store->name }}</option>
                    @endforeach
                </select>
            </x-field>
        @endif
        <x-field label="Sin entregar" for="decision-min-days">
            <select id="decision-min-days" name="min_days" data-no-search title="Antigüedad mínima sin entregar">
                @foreach (\App\Services\ProductDecisionService::UNDELIVERED_DAY_OPTIONS as $days)
                    <option value="{{ $days }}" @selected((int) $filters['min_days'] === $days)>Sin entregar ≥{{ $days }}d</option>
                @endforeach
            </select>
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Filtrar</button>
        </div>
    </div>
</form>

<div class="kpis mb-2">
    @foreach ($kpis as $kpi)
        @php
            $delta = $fmtDelta($kpi['delta'] ?? null);
            $deltaClass = ($kpi['delta'] ?? null) === null ? 'flat' : (($kpi['delta'] > 0) ? 'up' : (($kpi['delta'] < 0) ? 'down' : 'flat'));
            $deltaTone = ['up' => 'ok', 'down' => 'danger', 'flat' => 'neutral'][$deltaClass];
            $tone = $kpi['tone'] ?? '';
            $active = $section === ($kpi['section'] ?? '') || ($section === 'overview' && ($kpi['section'] ?? '') === 'top' && $loop->first);
        @endphp
        <x-kpi
            :label="$kpi['label']"
            :value="$fmtKpi($kpi)"
            :tone="in_array($tone, ['ok', 'warn', 'danger'], true) ? $tone : null"
            :accent="$section === ($kpi['section'] ?? '')"
            :href="route('inventory.decisions.index', array_merge($queryBase, ['section' => $kpi['section']]))"
        >
            <x-slot:sub>
                @if ($delta !== null)
                    <x-badge :tone="$deltaTone" plain>{{ $delta }} vs anterior</x-badge>
                @endif
                <span class="cell-sub">{{ $kpi['hint'] }}</span>
            </x-slot:sub>
        </x-kpi>
    @endforeach
</div>

<p class="small muted mb-4">
    Ventas: {{ $range['from']->format('d/m/Y') }} – {{ $range['to']->format('d/m/Y') }}
    (vs {{ $range['prior_from']->format('d/m/Y') }} – {{ $range['prior_to']->format('d/m/Y') }}).
    En ruta / bodega / sin entregar son <strong>ahora</strong> (pipeline vivo). Toca un KPI para el detalle.
</p>

<nav class="pill-tabs" aria-label="Sección">
    @foreach ($sections as $key => $label)
        <a class="{{ $section === $key ? 'active' : '' }}" @if ($section === $key) aria-current="page" @endif
           href="{{ route('inventory.decisions.index', array_merge($queryBase, ['section' => $key])) }}">{{ $label }}</a>
    @endforeach
</nav>

@if ($section === 'overview')
    <div class="grid-2 mb-4">
        <section class="card" aria-labelledby="pulse-title">
            <div class="card-header">
                <div>
                    <h2 id="pulse-title">Pulso de las últimas 12 semanas</h2>
                    <span class="muted">
                        @if ($trend['recent_delta'] !== null)
                            Últimas 4 sem. {{ $fmtDelta($trend['recent_delta']) }} vs las 4 anteriores
                        @else
                            Unidades por semana
                        @endif
                    </span>
                </div>
                <a class="btn btn-sm btn-secondary" href="{{ route('inventory.decisions.index', array_merge($queryBase, ['section' => 'trend'])) }}">Ver tendencia</a>
            </div>
            @if (empty($trend['weeks']) || collect($trend['weeks'])->sum('units') === 0)
                <x-empty title="Sin ventas">No hubo ventas en las últimas 12 semanas.</x-empty>
            @else
                <div class="trend-bars">
                    @foreach ($trend['weeks'] as $week)
                        @php $h = max(4, (int) round(($week['units'] / max(1, $trend['max_units'])) * 110)); @endphp
                        <div class="trend-bar" title="{{ $week['label'] }}: {{ number_format($week['units']) }} u.">
                            <div class="trend-bar-units">{{ $week['units'] > 0 ? $week['units'] : '' }}</div>
                            <div class="trend-bar-fill {{ $week['units'] > 0 ? '' : 'is-empty' }}" style="height:{{ $h }}px"></div>
                            <div class="trend-bar-label">{{ $week['label'] }}</div>
                        </div>
                    @endforeach
                </div>
                @if ($trend['peak'])
                    <p class="small muted mt-3 mb-0">
                        Pico: <strong>{{ $trend['peak']['label'] }}</strong> con {{ number_format($trend['peak']['units']) }} u.
                    </p>
                @endif
            @endif
        </section>

        <section class="card" aria-labelledby="priorities-title">
            <div class="card-header">
                <div>
                    <h2 id="priorities-title">Prioridades ahora</h2>
                    <span class="muted">Qué mirar primero</span>
                </div>
            </div>
            <div class="stack-sm">
                <a class="detail-box priority-link" href="{{ route('inventory.decisions.index', array_merge($queryBase, ['section' => 'in_transit'])) }}">
                    <span class="cell-title">Seguir paquetes en ruta</span>
                    <span class="cell-sub">
                        {{ number_format($analysis['summary']['in_transit_orders']) }} órdenes ·
                        {{ number_format($analysis['summary']['in_transit_units']) }} u.
                        @if ($analysis['summary']['in_transit_stuck_orders'] > 0)
                            · <span class="text-danger">{{ number_format($analysis['summary']['in_transit_stuck_orders']) }} atascadas ≥7d</span>
                        @endif
                    </span>
                </a>
                <a class="detail-box priority-link" href="{{ route('inventory.decisions.index', array_merge($queryBase, ['section' => 'undelivered'])) }}">
                    <span class="cell-title">Destrabar sin entregar</span>
                    <span class="cell-sub">
                        {{ number_format($analysis['summary']['undelivered_units']) }} u. ≥{{ $analysis['summary']['min_days'] }}d
                        · bodega {{ number_format($analysis['summary']['warehouse_units']) }} u.
                    </span>
                </a>
                <a class="detail-box priority-link" href="{{ route('inventory.decisions.index', array_merge($queryBase, ['section' => 'returns'])) }}">
                    <span class="cell-title">Revisar devoluciones</span>
                    <span class="cell-sub">{{ number_format($analysis['summary']['return_units']) }} u. · {{ number_format($analysis['summary']['return_skus']) }} productos en el período</span>
                </a>
                <a class="detail-box priority-link" href="{{ route('inventory.decisions.index', array_merge($queryBase, ['section' => 'liquidate'])) }}">
                    <span class="cell-title">Liberar capital</span>
                    <span class="cell-sub" title="Stock × precio de venta c/IVA">{{ money($analysis['summary']['liquidate_value']) }} en stock idle (a precio c/IVA) · {{ number_format($analysis['summary']['liquidate']) }} SKUs</span>
                </a>
            </div>
        </section>
    </div>

    <section class="card card-flush" aria-labelledby="top8-title">
        <div class="card-header">
            <div>
                <h2 id="top8-title">Top 8 del período</h2>
                <span class="muted">Acceso rápido · detalle completo en Más vendidos</span>
            </div>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th class="num">#</th>
                    <th>Producto</th>
                    <th class="num">Vendidas</th>
                    <th class="num" title="Ventas del producto con IVA, sin envío">Ingreso c/IVA</th>
                    <th class="num">Stock</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($analysis['top']->take(8) as $i => $row)
                    <tr>
                        <td class="num muted">{{ $i + 1 }}</td>
                        <td>
                            <a class="cell-title" href="{{ route('inventory.products.show', $row) }}">{{ $row->code }}</a>
                            <span class="cell-sub">{{ $row->name }}</span>
                        </td>
                        <td class="num strong">{{ number_format((int) $row->units_sold) }}</td>
                        <td class="num"><x-money :value="$row->revenue" /></td>
                        <td class="num">{{ number_format((int) $row->stock_on_hand) }}</td>
                    </tr>
                @empty
                    <x-empty :colspan="5" title="Sin ventas">No hubo ventas en este período.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>

@elseif ($section === 'top')
    <section class="card card-flush" aria-labelledby="top-title">
        <div class="card-header">
            <div>
                <h2 id="top-title">Más vendidos</h2>
                <span class="muted">Del período · sin anuladas ni devoluciones</span>
            </div>
            <a class="btn btn-sm btn-secondary" href="{{ route('inventory.sold.index', request()->only(['period', 'from', 'to', 'channel', 'store_id', 'q'])) }}">Reporte completo</a>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th class="num">#</th>
                    <th>Producto</th>
                    <th class="num">Vendidas</th>
                    <th class="num" title="Ventas del producto con IVA, sin envío">Ingreso c/IVA</th>
                    @if ($canSeeCosts)
                        <th class="num" title="Ingreso c/IVA − costo de productos (COGS)">Margen bruto c/IVA</th>
                    @endif
                    <th class="num">Stock</th>
                    <th>Última venta</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($analysis['top'] as $i => $row)
                    <tr>
                        <td class="num muted">{{ $i + 1 }}</td>
                        <td>
                            <a class="cell-title" href="{{ route('inventory.products.show', $row) }}">{{ $row->code }}</a>
                            <span class="cell-sub">{{ $row->name }}</span>
                        </td>
                        <td class="num strong">{{ number_format((int) $row->units_sold) }}</td>
                        <td class="num"><x-money :value="$row->revenue" /></td>
                        @if ($canSeeCosts)
                            <td class="num"><x-money :value="(float) $row->revenue - (float) $row->cogs" /></td>
                        @endif
                        <td class="num">{{ number_format((int) $row->stock_on_hand) }}</td>
                        <td class="nowrap">{{ $fmtDate($row->last_sold_at) }}</td>
                    </tr>
                @empty
                    <x-empty :colspan="$canSeeCosts ? 7 : 6" title="Sin ventas">No hubo ventas en este período.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>

@elseif ($section === 'trend')
    <section class="card mb-4" aria-labelledby="trend-title">
        <div class="card-header">
            <div>
                <h2 id="trend-title">Tendencia semanal</h2>
                <span class="muted">
                    Unidades totales por semana ·
                    @if ($trend['recent_delta'] !== null)
                        últimas 4 sem. <strong>{{ $fmtDelta($trend['recent_delta']) }}</strong> vs 4 anteriores
                    @else
                        sin base de comparación
                    @endif
                </span>
            </div>
        </div>
        @if (collect($trend['weeks'])->sum('units') === 0)
            <x-empty title="Sin movimiento">No hubo ventas en las últimas 12 semanas.</x-empty>
        @else
            <div class="trend-bars">
                @foreach ($trend['weeks'] as $week)
                    @php $h = max(4, (int) round(($week['units'] / max(1, $trend['max_units'])) * 120)); @endphp
                    <div class="trend-bar" title="{{ money($week['revenue']) }}">
                        <div class="trend-bar-units">{{ $week['units'] ?: '' }}</div>
                        <div class="trend-bar-fill {{ $week['units'] > 0 ? '' : 'is-empty' }}" style="height:{{ $h }}px"></div>
                        <div class="trend-bar-label">{{ $week['label'] }}</div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <section class="card card-flush" aria-labelledby="movers-title">
        <div class="card-header">
            <div>
                <h2 id="movers-title">Productos que suben o bajan</h2>
                <span class="muted">Comparando la 2ª mitad de las 12 semanas vs la 1ª · ±15% = cambio claro</span>
            </div>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Producto</th>
                    <th class="num" title="Unidades vendidas en las 12 semanas">Total 12 sem.</th>
                    <th class="num">1ª mitad</th>
                    <th class="num">2ª mitad</th>
                    <th>Tendencia</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($trend['movers'] as $row)
                    @php
                        $delta = $fmtDelta($row['delta']);
                        $badge = match ($row['direction']) {
                            'up' => ['ok', 'Subiendo'],
                            'down' => ['danger', 'Bajando'],
                            default => ['neutral', 'Estable'],
                        };
                    @endphp
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('inventory.products.show', $row['id']) }}">{{ $row['code'] }}</a>
                            <span class="cell-sub">{{ $row['name'] }}</span>
                        </td>
                        <td class="num strong">{{ number_format($row['total']) }}</td>
                        <td class="num">{{ number_format($row['first_half']) }}</td>
                        <td class="num">{{ number_format($row['second_half']) }}</td>
                        <td class="nowrap">
                            <x-badge :tone="$badge[0]">{{ $badge[1] }}</x-badge>
                            @if ($delta !== null)
                                <span class="small muted tabular">{{ $delta }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty :colspan="5" title="Sin datos">No hay datos de tendencia.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>

@elseif ($section === 'in_transit')
    @php
        $orders = $analysis['in_transit_orders'];
        $sum = $analysis['summary'];
        $followMinDays = max(0, (int) request('transit_days', 0));
    @endphp
    <div class="kpis">
        <x-kpi label="Órdenes en ruta" :value="number_format($sum['in_transit_orders'])" :hint="number_format($sum['in_transit_units']).' u. · '.number_format($sum['in_transit_skus']).' productos'" />
        <x-kpi label="Atraso ≥3d" :value="number_format($sum['in_transit_delayed_orders'])" :hint="number_format($sum['in_transit_delayed_units']).' u.'" :tone="$sum['in_transit_delayed_orders'] > 0 ? 'warn' : null" />
        <x-kpi label="Atascadas ≥7d" :value="number_format($sum['in_transit_stuck_orders'])" :hint="number_format($sum['in_transit_stuck_units']).' u.'" :tone="$sum['in_transit_stuck_orders'] > 0 ? 'danger' : null" />
    </div>

    <section class="card card-flush mb-4" id="in-transit-followup" aria-labelledby="in-transit-title">
        <div class="card-header">
            <div>
                <h2 id="in-transit-title">Órdenes en ruta</h2>
                <span class="muted">Selecciona las que llevan X días y genera el texto de seguimiento</span>
            </div>
            <div class="actions">
                <a class="btn btn-sm btn-secondary" href="{{ route('sales.sales.index', ['status' => 'in_transit']) }}">Todas en ruta</a>
                <a class="btn btn-sm btn-secondary" href="{{ route('sales.sales.index', ['stuck_in_transit' => 1]) }}">Solo atascadas</a>
            </div>
        </div>

        <div class="card-body stack-sm">
            <div class="cluster" role="group" aria-label="Días mínimos en ruta">
                <span class="small muted">Mostrar ≥</span>
                @foreach ([0, 1, 2, 3, 5, 7, 10, 14] as $daysOpt)
                    <button
                        type="button"
                        class="btn btn-sm {{ $followMinDays === $daysOpt ? '' : 'btn-secondary' }} js-transit-days-filter"
                        data-min-days="{{ $daysOpt }}"
                    >{{ $daysOpt === 0 ? 'Todas' : $daysOpt.'d' }}</button>
                @endforeach
                <span class="small muted" id="in-transit-visible-count"></span>
            </div>

            <div class="cluster">
                <label class="check">
                    <input type="checkbox" id="in-transit-select-all">
                    Seleccionar visibles
                </label>
                <button type="button" class="btn btn-sm" id="in-transit-generate">Generar texto</button>
                <button type="button" class="btn btn-sm btn-secondary" id="in-transit-copy" disabled>Copiar</button>
                <span class="small muted" id="in-transit-selected-count" aria-live="polite">0 seleccionadas</span>
            </div>
        </div>

        <x-table>
            <thead>
                <tr>
                    <th><span class="sr-only">Seleccionar</span></th>
                    <th>Orden</th>
                    <th>Cliente</th>
                    <th>Productos</th>
                    <th class="num" title="Unidades">U.</th>
                    <th class="num" title="Días en ruta">Días</th>
                    <th>Estado</th>
                    <th>Courier</th>
                    <th>En ruta desde</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    @php
                        $badge = match ($order->delay_bucket) {
                            'stuck' => 'danger',
                            'delayed' => 'warn',
                            default => 'ok',
                        };
                    @endphp
                    <tr
                        class="js-in-transit-row"
                        data-days="{{ (int) $order->days_in_transit }}"
                        data-order-id="{{ $order->id }}"
                        @if ($followMinDays > 0 && (int) $order->days_in_transit < $followMinDays) hidden @endif
                    >
                        <td>
                            <input
                                type="checkbox"
                                class="js-in-transit-check"
                                value="{{ $order->id }}"
                                aria-label="Seleccionar {{ $order->number }}"
                            >
                        </td>
                        <td>
                            <a class="cell-title nowrap" href="{{ route('sales.sales.show', $order->id) }}">{{ $order->number }}</a>
                            @if ($order->seller_name)
                                <span class="cell-sub">{{ $order->seller_name }}</span>
                            @endif
                        </td>
                        <td>
                            <span class="cell-title">{{ $order->customer_name ?: '—' }}</span>
                            @if ($order->customer_phone)
                                <span class="cell-sub tabular">{{ $order->customer_phone }}</span>
                            @endif
                            @if ($order->customer_municipality || $order->customer_department)
                                <span class="cell-sub">
                                    {{ collect([$order->customer_municipality, $order->customer_department])->filter()->implode(', ') }}
                                </span>
                            @endif
                        </td>
                        <td>
                            <span class="small" title="{{ collect($order->products ?? [])->map(fn ($p) => ($p['name'] ?? '').' ×'.($p['quantity'] ?? 0))->implode(' · ') }}">
                                {{ \Illuminate\Support\Str::limit(collect($order->products ?? [])->map(fn ($p) => ($p['name'] ?? '—').' ×'.($p['quantity'] ?? 0))->implode(' · ') ?: '—', 60) }}
                            </span>
                        </td>
                        <td class="num">{{ number_format((int) $order->units) }}</td>
                        <td class="num"><x-badge :tone="$badge" plain>{{ number_format((int) $order->days_in_transit) }}d</x-badge></td>
                        <td><x-badge :tone="$badge">{{ $order->delay_label }}</x-badge></td>
                        <td>
                            @if ($order->courier_tracking_code)
                                <span class="cell-title tabular" title="Guía para el cliente">{{ $order->courier_tracking_code }}</span>
                            @endif
                            @if ($order->sistrack_shipping_status)
                                <span class="cell-sub">{{ $order->sistrack_shipping_status }}</span>
                            @elseif (! $order->courier_tracking_code)
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td class="nowrap">
                            @if ($order->in_transit_since)
                                {{ \Illuminate\Support\Carbon::parse($order->in_transit_since)->format('d/m/Y') }}
                                <span class="cell-sub">{{ \Illuminate\Support\Carbon::parse($order->in_transit_since)->format('H:i') }} · Venta {{ $fmtDate($order->sold_at) }}</span>
                            @else
                                —
                                <span class="cell-sub">Venta {{ $fmtDate($order->sold_at) }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty :colspan="9" title="Nada en ruta">No hay órdenes en ruta ahora.</x-empty>
                @endforelse
            </tbody>
        </x-table>

        <div class="card-body">
            <x-field label="Texto de seguimiento" for="in-transit-text" class="mb-0">
                <textarea
                    id="in-transit-text"
                    class="mono"
                    rows="10"
                    readonly
                    placeholder="Selecciona órdenes y pulsa Generar texto…"
                ></textarea>
            </x-field>
            <p class="small muted mt-2 mb-0" id="in-transit-generate-status" aria-live="polite"></p>
        </div>

        <script type="application/json" id="in-transit-orders-json">{!! json_encode(
            $orders->mapWithKeys(fn ($order) => [
                (string) $order->id => [
                    'name' => (string) ($order->customer_name ?: ''),
                    'phone' => (string) ($order->customer_phone ?: ''),
                    'department' => (string) ($order->customer_department ?: ''),
                    'municipality' => (string) ($order->customer_municipality ?: ''),
                    'products' => collect($order->products ?? [])->map(fn ($p) => [
                        'name' => (string) ($p['name'] ?? ''),
                        'quantity' => (int) ($p['quantity'] ?? 0),
                    ])->values()->all(),
                    'days' => (int) $order->days_in_transit,
                    'number' => (string) $order->number,
                ],
            ])->all(),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
        ) !!}</script>
    </section>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var root = document.getElementById('in-transit-followup');
        if (!root) return;

        var dataNode = document.getElementById('in-transit-orders-json');
        var ordersById = {};
        try {
            ordersById = JSON.parse((dataNode && dataNode.textContent) || '{}') || {};
        } catch (err) {
            console.error('in-transit orders json', err);
            ordersById = {};
        }

        var selectAll = document.getElementById('in-transit-select-all');
        var generateBtn = document.getElementById('in-transit-generate');
        var copyBtn = document.getElementById('in-transit-copy');
        var textarea = document.getElementById('in-transit-text');
        var selectedCount = document.getElementById('in-transit-selected-count');
        var visibleCount = document.getElementById('in-transit-visible-count');
        var statusEl = document.getElementById('in-transit-generate-status');
        var minDays = {{ (int) $followMinDays }};

        function rows() {
            return Array.prototype.slice.call(root.querySelectorAll('.js-in-transit-row'));
        }
        function checks() {
            return Array.prototype.slice.call(root.querySelectorAll('.js-in-transit-check'));
        }
        function visibleRows() {
            return rows().filter(function (row) { return !row.hidden; });
        }
        function selectedChecks() {
            return checks().filter(function (c) {
                return c.checked && c.closest('tr') && !c.closest('tr').hidden;
            });
        }

        function updateCounts() {
            var visible = visibleRows();
            var selected = selectedChecks().length;
            if (visibleCount) visibleCount.textContent = visible.length + ' visibles';
            if (selectedCount) selectedCount.textContent = selected + ' seleccionada' + (selected === 1 ? '' : 's');
            if (selectAll) {
                selectAll.checked = visible.length > 0 && visible.every(function (row) {
                    var check = row.querySelector('.js-in-transit-check');
                    return check && check.checked;
                });
                selectAll.indeterminate = selected > 0 && !selectAll.checked;
            }
            if (copyBtn) copyBtn.disabled = !((textarea && textarea.value) || '').trim();
        }

        function applyFilter(days) {
            minDays = days;
            rows().forEach(function (row) {
                var rowDays = Number(row.getAttribute('data-days') || 0);
                var show = rowDays >= minDays;
                row.hidden = !show;
                if (!show) {
                    var check = row.querySelector('.js-in-transit-check');
                    if (check) check.checked = false;
                }
            });
            Array.prototype.forEach.call(root.querySelectorAll('.js-transit-days-filter'), function (btn) {
                var active = Number(btn.getAttribute('data-min-days')) === minDays;
                btn.classList.toggle('btn-secondary', !active);
            });
            try {
                var url = new URL(window.location.href);
                if (minDays > 0) url.searchParams.set('transit_days', String(minDays));
                else url.searchParams.delete('transit_days');
                history.replaceState({}, '', url);
            } catch (e) {}
            updateCounts();
        }

        function buildText(payload) {
            var lines = [
                'Nombre: ' + (payload.name || '—'),
                'Teléfono: ' + (payload.phone || '—'),
                'Departamento: ' + (payload.department || '—'),
                'Municipio: ' + (payload.municipality || '—')
            ];
            var products = Array.isArray(payload.products) ? payload.products : [];
            if (products.length === 0) {
                lines.push('Producto: —');
                lines.push('Cantidad: —');
            } else {
                products.forEach(function (p) {
                    lines.push('Producto: ' + (p.name || '—'));
                    lines.push('Cantidad: ' + (p.quantity != null ? p.quantity : '—'));
                });
            }
            return lines.join('\n');
        }

        Array.prototype.forEach.call(root.querySelectorAll('.js-transit-days-filter'), function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                applyFilter(Number(btn.getAttribute('data-min-days') || 0));
            });
        });

        if (selectAll) {
            selectAll.addEventListener('change', function () {
                visibleRows().forEach(function (row) {
                    var check = row.querySelector('.js-in-transit-check');
                    if (check) check.checked = selectAll.checked;
                });
                updateCounts();
            });
        }

        root.addEventListener('change', function (e) {
            if (e.target && e.target.classList && e.target.classList.contains('js-in-transit-check')) {
                updateCounts();
            }
        });

        if (generateBtn) {
            generateBtn.addEventListener('click', function (e) {
                e.preventDefault();
                var selected = selectedChecks();
                var blocks = [];
                selected.forEach(function (check) {
                    var id = String(check.value || '');
                    var payload = ordersById[id];
                    if (payload) blocks.push(buildText(payload));
                });

                textarea.value = blocks.join('\n\n');
                if (copyBtn) copyBtn.disabled = blocks.length === 0;
                if (statusEl) {
                    statusEl.textContent = blocks.length
                        ? ('Listo: ' + blocks.length + ' orden' + (blocks.length === 1 ? '' : 'es') + '. Usa Copiar.')
                        : 'No hay órdenes seleccionadas.';
                }
                updateCounts();
                textarea.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        }

        if (copyBtn) {
            copyBtn.addEventListener('click', function (e) {
                e.preventDefault();
                var text = (textarea.value || '').trim();
                if (!text) return;
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(function () {
                        copyBtn.textContent = 'Copiado';
                        setTimeout(function () { copyBtn.textContent = 'Copiar'; }, 1500);
                    }).catch(function () {
                        textarea.focus();
                        textarea.select();
                    });
                } else {
                    textarea.focus();
                    textarea.select();
                }
            });
        }

        applyFilter(minDays);
    });
    </script>

    <section class="card card-flush" aria-labelledby="transit-products-title">
        <div class="card-header">
            <div>
                <h2 id="transit-products-title">Resumen por producto</h2>
                <span class="muted">Unidades agregadas de las mismas órdenes</span>
            </div>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Producto</th>
                    <th class="num">Unidades</th>
                    <th class="num">Órdenes</th>
                    <th class="num" title="Días en ruta de la orden más vieja">Días (más vieja)</th>
                    <th>Desde</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($analysis['in_transit'] as $row)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('inventory.products.show', $row->product_id) }}">{{ $row->code }}</a>
                            <span class="cell-sub">{{ $row->name }}</span>
                        </td>
                        <td class="num strong">{{ number_format((int) $row->units) }}</td>
                        <td class="num">{{ number_format((int) $row->sales_count) }}</td>
                        <td class="num">
                            <x-badge :tone="$row->days_open >= 7 ? 'danger' : 'warn'" plain>{{ number_format((int) $row->days_open) }}d</x-badge>
                        </td>
                        <td class="nowrap">{{ $fmtDate($row->oldest_at) }}</td>
                    </tr>
                @empty
                    <x-empty :colspan="5" title="Nada en ruta">No hay productos en ruta ahora.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>

@elseif ($section === 'undelivered')
    <div class="kpis">
        <x-kpi label="Bodega (confirmadas)" :value="number_format($analysis['summary']['warehouse_units'])" :hint="number_format($analysis['summary']['warehouse_skus']).' productos'" />
        <x-kpi label="En ruta" :value="number_format($analysis['summary']['in_transit_units'])" :hint="number_format($analysis['summary']['in_transit_skus']).' productos'" />
        <x-kpi :label="'Atascadas ≥'.$analysis['summary']['min_days'].'d'" :value="number_format($analysis['summary']['undelivered_units'])" :hint="number_format($analysis['summary']['undelivered_skus']).' productos'" :tone="$analysis['summary']['undelivered_units'] > 0 ? 'danger' : null" />
    </div>

    <section class="card card-flush mb-4" aria-labelledby="warehouse-title">
        <div class="card-header">
            <div>
                <h2 id="warehouse-title">En bodega (confirmadas, aún no salen)</h2>
                <span class="muted">Estado Confirmada · esperando despacho</span>
            </div>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Producto</th>
                    <th class="num">Unidades</th>
                    <th class="num">Ventas</th>
                    <th class="num" title="Días desde la venta confirmada más vieja">Días</th>
                    <th>Desde</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($analysis['warehouse'] as $row)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('inventory.products.show', $row->product_id) }}">{{ $row->code }}</a>
                            <span class="cell-sub">{{ $row->name }}</span>
                        </td>
                        <td class="num strong">{{ number_format((int) $row->units) }}</td>
                        <td class="num">{{ number_format((int) $row->sales_count) }}</td>
                        <td class="num">{{ number_format((int) $row->days_open) }}d</td>
                        <td class="nowrap">{{ $fmtDate($row->oldest_at) }}</td>
                    </tr>
                @empty
                    <x-empty :colspan="5" title="Bodega al día">No hay productos confirmados pendientes de salida.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>

    <section class="card card-flush" aria-labelledby="undelivered-title">
        <div class="card-header">
            <div>
                <h2 id="undelivered-title">Sin entregar ≥{{ $analysis['summary']['min_days'] }} días</h2>
                <span class="muted">Bodega o en ruta · cambia el filtro “Sin entregar ≥Xd” arriba</span>
            </div>
            <a class="btn btn-sm btn-secondary" href="{{ route('sales.sales.index', ['stuck_in_transit' => 1]) }}">Ventas atascadas</a>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Producto</th>
                    <th class="num">Unidades</th>
                    <th class="num">Bodega</th>
                    <th class="num">En ruta</th>
                    <th class="num">Días</th>
                    <th>Dónde</th>
                    <th>Desde</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($analysis['undelivered'] as $row)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('inventory.products.show', $row->product_id) }}">{{ $row->code }}</a>
                            <span class="cell-sub">{{ $row->name }}</span>
                        </td>
                        <td class="num strong">{{ number_format((int) $row->units) }}</td>
                        <td class="num">{{ number_format((int) $row->units_confirmed) }}</td>
                        <td class="num">{{ number_format((int) $row->units_in_transit) }}</td>
                        <td class="num"><x-badge tone="danger" plain>{{ number_format((int) $row->days_open) }}d</x-badge></td>
                        <td><x-badge tone="warn">{{ $row->signal }}</x-badge></td>
                        <td class="nowrap">{{ $fmtDate($row->oldest_at) }}</td>
                    </tr>
                @empty
                    <x-empty :colspan="7" title="Todo al día">Nada lleva ≥{{ $analysis['summary']['min_days'] }} días sin entregar.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>

@elseif ($section === 'returns')
    <section class="card card-flush" aria-labelledby="returns-title">
        <div class="card-header">
            <div>
                <h2 id="returns-title">Más devoluciones</h2>
                <span class="muted">
                    {{ number_format($analysis['summary']['return_units']) }} u. ·
                    {{ number_format($analysis['summary']['return_skus']) }} productos en el período
                </span>
            </div>
            <a class="btn btn-sm btn-secondary" href="{{ route('sales.sales.index', ['status' => 'returned']) }}">Ver devoluciones</a>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Producto</th>
                    <th class="num">Devueltas</th>
                    <th class="num" title="Unidades no anuladas/no devolución del mismo período">Vendidas*</th>
                    <th class="num" title="Devueltas ÷ (vendidas + devueltas)">Tasa</th>
                    <th class="num" title="Número de devoluciones">N.º devol.</th>
                    <th>Última devolución</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($analysis['returns'] as $row)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('inventory.products.show', $row->product_id) }}">{{ $row->code }}</a>
                            <span class="cell-sub">{{ $row->name }}</span>
                        </td>
                        <td class="num"><x-badge tone="danger" plain>{{ number_format((int) $row->units_returned) }}</x-badge></td>
                        <td class="num">{{ number_format((int) $row->units_sold) }}</td>
                        <td class="num strong">{{ number_format((float) $row->return_rate, 1) }}%</td>
                        <td class="num">{{ number_format((int) $row->returns_count) }}</td>
                        <td class="nowrap">{{ $fmtDate($row->last_returned_at) }}</td>
                    </tr>
                @empty
                    <x-empty :colspan="6" title="Sin devoluciones">No hubo devoluciones en este período.</x-empty>
                @endforelse
            </tbody>
        </x-table>
        <div class="card-footer small muted">* Vendidas = unidades no anuladas/no devolución del mismo período. Tasa = devueltas ÷ (vendidas + devueltas).</div>
    </section>

@elseif ($section === 'stalled')
    <section class="card card-flush" aria-labelledby="stalled-title">
        <div class="card-header">
            <div>
                <h2 id="stalled-title">Estancados</h2>
                <span class="muted">Vendían en 60 días previos y llevan 21 días en cero · aún con stock</span>
            </div>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Producto</th>
                    <th class="num" title="Unidades vendidas en los 60 días previos">Antes</th>
                    <th class="num" title="Unidades vendidas en los últimos 21 días">Reciente</th>
                    <th class="num">Stock</th>
                    <th class="num" title="Stock × precio de venta c/IVA">Valor venta c/IVA</th>
                    <th>Señal</th>
                    <th>Última venta</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($analysis['stalled'] as $row)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('inventory.products.show', $row) }}">{{ $row->code }}</a>
                            <span class="cell-sub">{{ $row->name }}</span>
                        </td>
                        <td class="num">{{ number_format((int) $row->units_prior) }}</td>
                        <td class="num"><x-badge tone="danger" plain>{{ (int) $row->units_recent }}</x-badge></td>
                        <td class="num">{{ number_format((int) $row->stock_on_hand) }}</td>
                        <td class="num"><x-money :value="$row->stock_value" /></td>
                        <td class="small muted">{{ $row->signal }}</td>
                        <td class="nowrap">{{ $fmtDate($row->last_sold_at) }}</td>
                    </tr>
                @empty
                    <x-empty :colspan="7" title="Sin estancados">No hay productos estancados con estos filtros.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>

@else
    <section class="card card-flush" aria-labelledby="liquidate-title">
        <div class="card-header">
            <div>
                <h2 id="liquidate-title">Para liquidar</h2>
                <span class="muted">Stock sin venta ≥ 45 días (o nunca) · ordenado por valor a precio de venta</span>
            </div>
            <a class="btn btn-sm btn-secondary" href="{{ route('inventory.products.bulk-promos', ['channel' => 'all']) }}">Ir a promociones</a>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Producto</th>
                    <th class="num">Stock</th>
                    <th class="num" title="Stock × precio de venta c/IVA">Valor venta c/IVA</th>
                    <th class="num" title="Días sin venta (∞ = nunca vendido)">Días idle</th>
                    <th>Señal</th>
                    <th>Última venta</th>
                    <th><span class="sr-only">Acción</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($analysis['liquidate'] as $row)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('inventory.products.show', $row) }}">{{ $row->code }}</a>
                            <span class="cell-sub">{{ $row->name }}</span>
                        </td>
                        <td class="num">{{ number_format((int) $row->stock_on_hand) }}</td>
                        <td class="num strong"><x-money :value="$row->stock_value" /></td>
                        <td class="num">{{ $row->days_idle !== null ? number_format((int) $row->days_idle) : '∞' }}</td>
                        <td><x-badge tone="warn">{{ $row->signal }}</x-badge></td>
                        <td class="nowrap">{{ $fmtDate($row->last_sold_at, 'Nunca') }}</td>
                        <td class="actions-cell"><a class="btn btn-sm btn-secondary" href="{{ route('inventory.products.edit', $row) }}">Editar</a></td>
                    </tr>
                @empty
                    <x-empty :colspan="7" title="Nada que liquidar">No hay candidatos claros de liquidación.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>
@endif

<script>
(() => {
    const toggle = document.getElementById('decision-range-toggle');
    const range = document.getElementById('decision-range');
    const period = document.getElementById('decision-period');
    toggle?.addEventListener('click', () => {
        const open = range.style.display === 'none';
        range.style.display = open ? 'inline-flex' : 'none';
        if (open && period) period.value = 'custom';
    });
})();
</script>
@endsection
