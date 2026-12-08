@extends('layouts.app')

@section('title', 'Decisiones de producto')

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
@endphp

<style>
    .kpi-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: .85rem;
        margin-bottom: 1rem;
    }
    .kpi-card {
        border: 1px solid var(--line);
        border-radius: .75rem;
        background: #fff;
        padding: 1rem 1.05rem;
        box-shadow: var(--shadow);
        text-decoration: none;
        color: inherit;
        display: block;
        transition: border-color .15s ease, transform .15s ease;
    }
    a.kpi-card:hover {
        border-color: #111;
        transform: translateY(-1px);
        text-decoration: none;
    }
    .kpi-card.is-active { border-color: var(--signal, #e85d04); box-shadow: 0 0 0 2px rgba(232, 93, 4, .12); }
    .kpi-card .kpi-label {
        font-size: .72rem;
        letter-spacing: .08em;
        text-transform: uppercase;
        color: var(--muted);
        font-weight: 600;
    }
    .kpi-card .kpi-value {
        font-family: var(--font-display);
        font-size: 1.7rem;
        letter-spacing: .02em;
        margin: .35rem 0 .2rem;
        line-height: 1.1;
    }
    .kpi-card.tone-warn .kpi-value { color: var(--warn, #b45309); }
    .kpi-card.tone-danger .kpi-value { color: var(--danger, #991b1b); }
    .kpi-card.tone-ok .kpi-value { color: var(--ok, #2f9e44); }
    .kpi-delta {
        display: inline-flex;
        align-items: center;
        gap: .25rem;
        font-size: .82rem;
        font-weight: 600;
        border-radius: .35rem;
        padding: .1rem .4rem;
    }
    .kpi-delta.up { background: #d8f3dc; color: var(--ok, #2f9e44); }
    .kpi-delta.down { background: #fde2e4; color: var(--danger, #991b1b); }
    .kpi-delta.flat { background: #e8e7e4; color: var(--muted); }
    .kpi-hint { display: block; margin-top: .35rem; font-size: .8rem; color: var(--muted); }
    .trend-bars {
        display: grid;
        grid-template-columns: repeat(12, minmax(0, 1fr));
        gap: .45rem;
        align-items: end;
        min-height: 140px;
        padding: .5rem 0 .25rem;
    }
    .trend-bar {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: .35rem;
        height: 100%;
        justify-content: flex-end;
    }
    .trend-bar-fill {
        width: 100%;
        max-width: 2.2rem;
        border-radius: .35rem .35rem .2rem .2rem;
        background: linear-gradient(180deg, #111 0%, var(--signal, #e85d04) 100%);
        min-height: 4px;
    }
    .trend-bar-label { font-size: .68rem; color: var(--muted); }
    .trend-bar-units { font-size: .72rem; font-weight: 600; }
    .decision-section-nav {
        display: flex;
        flex-wrap: wrap;
        gap: .4rem;
        margin-bottom: .85rem;
    }
</style>

<div class="topbar">
    <div>
        <h1>Decisiones de producto</h1>
        <p class="muted">KPIs del período · qué empuja, qué se frenó y qué liquidar · {{ $periodLabel }}</p>
    </div>
</div>

<div class="card" style="margin-bottom:1rem">
    <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;margin-bottom:.75rem">
        <strong style="font-size:.9rem;margin-right:.25rem">Período:</strong>
        @foreach ($periods as $key => $label)
            @continue($key === 'custom')
            <a class="btn {{ $filters['period'] === $key ? '' : 'btn-secondary' }}" style="padding:.35rem .75rem;font-size:.88rem"
               href="{{ route('inventory.decisions.index', array_merge(request()->except(['period', 'from', 'to', 'page']), ['period' => $key])) }}">{{ $label }}</a>
        @endforeach
        <button type="button" id="decision-range-toggle" class="btn {{ $filters['period'] === 'custom' ? '' : 'btn-secondary' }}" style="padding:.35rem .75rem;font-size:.88rem">Rango…</button>
    </div>

    <form class="search" method="GET" action="{{ route('inventory.decisions.index') }}" style="align-items:center;flex-wrap:wrap">
        <input type="hidden" name="section" value="{{ $section }}">
        <input type="hidden" name="period" id="decision-period" value="{{ $filters['period'] }}">
        <span id="decision-range" style="display:{{ $filters['period'] === 'custom' ? 'inline-flex' : 'none' }};gap:.4rem;align-items:center">
            <label class="muted" style="font-size:.85rem">Desde <input type="date" name="from" value="{{ $filters['from_input'] }}" style="width:auto;min-width:0"></label>
            <label class="muted" style="font-size:.85rem">Hasta <input type="date" name="to" value="{{ $filters['to_input'] }}" style="width:auto;min-width:0"></label>
        </span>
        <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Código o nombre" style="flex:1;min-width:12rem">
        <select name="channel" data-no-search style="width:auto;min-width:9rem;flex:0 0 auto">
            <option value="">Todos los canales</option>
            @foreach ($channels as $key => $label)
                <option value="{{ $key }}" @selected($filters['channel'] === $key)>{{ $label }}</option>
            @endforeach
        </select>
        @if ($stores->count() > 1)
            <select name="store_id" data-no-search style="width:auto;min-width:9rem;flex:0 0 auto">
                <option value="">Todas las tiendas</option>
                @foreach ($stores as $store)
                    <option value="{{ $store->id }}" @selected($filters['store_id'] === $store->id)>{{ $store->name }}</option>
                @endforeach
            </select>
        @endif
        <select name="min_days" data-no-search style="width:auto;min-width:9rem;flex:0 0 auto" title="Antigüedad mínima sin entregar">
            @foreach (\App\Services\ProductDecisionService::UNDELIVERED_DAY_OPTIONS as $days)
                <option value="{{ $days }}" @selected((int) $filters['min_days'] === $days)>Sin entregar ≥{{ $days }}d</option>
            @endforeach
        </select>
        <button class="btn" type="submit">Filtrar</button>
    </form>
</div>

<div class="kpi-grid">
    @foreach ($kpis as $kpi)
        @php
            $delta = $fmtDelta($kpi['delta'] ?? null);
            $deltaClass = ($kpi['delta'] ?? null) === null ? 'flat' : (($kpi['delta'] > 0) ? 'up' : (($kpi['delta'] < 0) ? 'down' : 'flat'));
            $tone = $kpi['tone'] ?? '';
            $active = $section === ($kpi['section'] ?? '') || ($section === 'overview' && ($kpi['section'] ?? '') === 'top' && $loop->first);
        @endphp
        <a
            class="kpi-card {{ $tone ? 'tone-'.$tone : '' }} {{ $section === ($kpi['section'] ?? '') ? 'is-active' : '' }}"
            href="{{ route('inventory.decisions.index', array_merge($queryBase, ['section' => $kpi['section']])) }}"
        >
            <div class="kpi-label">{{ $kpi['label'] }}</div>
            <div class="kpi-value">{{ $fmtKpi($kpi) }}</div>
            @if ($delta !== null)
                <span class="kpi-delta {{ $deltaClass }}">{{ $delta }} vs anterior</span>
            @endif
            <span class="kpi-hint">{{ $kpi['hint'] }}</span>
        </a>
    @endforeach
</div>

<p class="muted" style="margin:-.35rem 0 1rem;font-size:.82rem">
    Ventas: {{ $range['from']->format('d/m') }}–{{ $range['to']->format('d/m') }}
    (vs {{ $range['prior_from']->format('d/m') }}–{{ $range['prior_to']->format('d/m') }}).
    En ruta / bodega / sin entregar son <strong>ahora</strong> (pipeline vivo). Toca un KPI para el detalle.
</p>

<div class="decision-section-nav">
    @foreach ($sections as $key => $label)
        <a class="btn {{ $section === $key ? '' : 'btn-secondary' }}" style="padding:.35rem .75rem;font-size:.88rem"
           href="{{ route('inventory.decisions.index', array_merge($queryBase, ['section' => $key])) }}">{{ $label }}</a>
    @endforeach
</div>

@if ($section === 'overview')
    <div class="grid-2" style="gap:1rem;align-items:start">
        <div class="card">
            <div class="topbar" style="margin-bottom:.75rem">
                <div>
                    <strong>Pulso de las últimas 12 semanas</strong>
                    <p class="muted" style="margin:.25rem 0 0">
                        @if ($trend['recent_delta'] !== null)
                            Últimas 4 sem. {{ $fmtDelta($trend['recent_delta']) }} vs las 4 anteriores
                        @else
                            Unidades por semana
                        @endif
                    </p>
                </div>
                <a class="btn btn-secondary" href="{{ route('inventory.decisions.index', array_merge($queryBase, ['section' => 'trend'])) }}">Ver tendencia</a>
            </div>
            @if (empty($trend['weeks']) || collect($trend['weeks'])->sum('units') === 0)
                <p class="muted" style="margin:0">Sin ventas en las últimas 12 semanas.</p>
            @else
                <div class="trend-bars">
                    @foreach ($trend['weeks'] as $week)
                        @php $h = max(4, (int) round(($week['units'] / max(1, $trend['max_units'])) * 110)); @endphp
                        <div class="trend-bar" title="{{ $week['label'] }}: {{ number_format($week['units']) }} u.">
                            <div class="trend-bar-units">{{ $week['units'] > 0 ? $week['units'] : '' }}</div>
                            <div class="trend-bar-fill" style="height:{{ $h }}px;opacity:{{ $week['units'] > 0 ? 1 : .2 }}"></div>
                            <div class="trend-bar-label">{{ $week['label'] }}</div>
                        </div>
                    @endforeach
                </div>
                @if ($trend['peak'])
                    <p class="muted" style="margin:.75rem 0 0;font-size:.85rem">
                        Pico: <strong>{{ $trend['peak']['label'] }}</strong> con {{ number_format($trend['peak']['units']) }} u.
                    </p>
                @endif
            @endif
        </div>

        <div class="card">
            <div class="topbar" style="margin-bottom:.75rem">
                <div>
                    <strong>Prioridades ahora</strong>
                    <p class="muted" style="margin:.25rem 0 0">Qué mirar primero</p>
                </div>
            </div>
            <div style="display:grid;gap:.75rem">
                <a href="{{ route('inventory.decisions.index', array_merge($queryBase, ['section' => 'in_transit'])) }}" style="display:block;padding:.75rem;border:1px solid var(--line);border-radius:.55rem;text-decoration:none;color:inherit">
                    <strong>Seguir paquetes en ruta</strong>
                    <div class="muted" style="font-size:.88rem;margin-top:.2rem">
                        {{ number_format($analysis['summary']['in_transit_orders']) }} órdenes ·
                        {{ number_format($analysis['summary']['in_transit_units']) }} u.
                        @if ($analysis['summary']['in_transit_stuck_orders'] > 0)
                            · {{ number_format($analysis['summary']['in_transit_stuck_orders']) }} atascadas ≥7d
                        @endif
                    </div>
                </a>
                <a href="{{ route('inventory.decisions.index', array_merge($queryBase, ['section' => 'undelivered'])) }}" style="display:block;padding:.75rem;border:1px solid var(--line);border-radius:.55rem;text-decoration:none;color:inherit">
                    <strong>Destrabar sin entregar</strong>
                    <div class="muted" style="font-size:.88rem;margin-top:.2rem">
                        {{ number_format($analysis['summary']['undelivered_units']) }} u. ≥{{ $analysis['summary']['min_days'] }}d
                        · bodega {{ number_format($analysis['summary']['warehouse_units']) }} u.
                    </div>
                </a>
                <a href="{{ route('inventory.decisions.index', array_merge($queryBase, ['section' => 'returns'])) }}" style="display:block;padding:.75rem;border:1px solid var(--line);border-radius:.55rem;text-decoration:none;color:inherit">
                    <strong>Revisar devoluciones</strong>
                    <div class="muted" style="font-size:.88rem;margin-top:.2rem">{{ number_format($analysis['summary']['return_units']) }} u. · {{ number_format($analysis['summary']['return_skus']) }} productos en el período</div>
                </a>
                <a href="{{ route('inventory.decisions.index', array_merge($queryBase, ['section' => 'liquidate'])) }}" style="display:block;padding:.75rem;border:1px solid var(--line);border-radius:.55rem;text-decoration:none;color:inherit">
                    <strong>Liberar capital</strong>
                    <div class="muted" style="font-size:.88rem;margin-top:.2rem">{{ money($analysis['summary']['liquidate_value']) }} en stock idle · {{ number_format($analysis['summary']['liquidate']) }} SKUs</div>
                </a>
            </div>
        </div>
    </div>

    <div class="card" style="margin-top:1rem">
        <div class="topbar" style="margin-bottom:.75rem">
            <div>
                <strong>Top 8 del período</strong>
                <p class="muted" style="margin:.25rem 0 0">Acceso rápido · detalle completo en Más vendidos</p>
            </div>
        </div>
        <div style="overflow:auto">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Producto</th>
                        <th style="text-align:right">Vendidas</th>
                        <th style="text-align:right">Ingreso</th>
                        <th style="text-align:right">Stock</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($analysis['top']->take(8) as $i => $row)
                        <tr>
                            <td class="muted">{{ $i + 1 }}</td>
                            <td>
                                <strong>{{ $row->code }}</strong>
                                <div><a href="{{ route('inventory.products.show', $row) }}">{{ $row->name }}</a></div>
                            </td>
                            <td style="text-align:right">{{ number_format((int) $row->units_sold) }}</td>
                            <td style="text-align:right">{{ money($row->revenue) }}</td>
                            <td style="text-align:right">{{ number_format((int) $row->stock_on_hand) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted">Sin ventas en este período.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

@elseif ($section === 'top')
    <div class="card">
        <div class="topbar" style="margin-bottom:.75rem">
            <div>
                <strong>Más vendidos</strong>
                <p class="muted" style="margin:.25rem 0 0">Del período · sin anuladas ni devoluciones</p>
            </div>
            <a class="btn btn-secondary" href="{{ route('inventory.sold.index', request()->only(['period', 'from', 'to', 'channel', 'store_id', 'q'])) }}">Reporte completo</a>
        </div>
        <div style="overflow:auto">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Producto</th>
                        <th style="text-align:right">Vendidas</th>
                        <th style="text-align:right">Ingreso</th>
                        @if ($canSeeCosts)
                            <th style="text-align:right">Margen</th>
                        @endif
                        <th style="text-align:right">Stock</th>
                        <th>Última venta</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($analysis['top'] as $i => $row)
                        <tr>
                            <td class="muted">{{ $i + 1 }}</td>
                            <td>
                                <strong>{{ $row->code }}</strong>
                                <div><a href="{{ route('inventory.products.show', $row) }}">{{ $row->name }}</a></div>
                            </td>
                            <td style="text-align:right">{{ number_format((int) $row->units_sold) }}</td>
                            <td style="text-align:right">{{ money($row->revenue) }}</td>
                            @if ($canSeeCosts)
                                <td style="text-align:right">{{ money((float) $row->revenue - (float) $row->cogs) }}</td>
                            @endif
                            <td style="text-align:right">{{ number_format((int) $row->stock_on_hand) }}</td>
                            <td>{{ $row->last_sold_at ? \Illuminate\Support\Carbon::parse($row->last_sold_at)->format('d/m/Y') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canSeeCosts ? 7 : 6 }}" class="muted">Sin ventas en este período.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

@elseif ($section === 'trend')
    <div class="card" style="margin-bottom:1rem">
        <div class="topbar" style="margin-bottom:.75rem">
            <div>
                <strong>Tendencia semanal</strong>
                <p class="muted" style="margin:.25rem 0 0">
                    Unidades totales por semana ·
                    @if ($trend['recent_delta'] !== null)
                        últimas 4 sem. <strong>{{ $fmtDelta($trend['recent_delta']) }}</strong> vs 4 anteriores
                    @else
                        sin base de comparación
                    @endif
                </p>
            </div>
        </div>
        @if (collect($trend['weeks'])->sum('units') === 0)
            <p class="muted" style="margin:0">Sin movimiento en las últimas 12 semanas.</p>
        @else
            <div class="trend-bars">
                @foreach ($trend['weeks'] as $week)
                    @php $h = max(4, (int) round(($week['units'] / max(1, $trend['max_units'])) * 120)); @endphp
                    <div class="trend-bar" title="{{ money($week['revenue']) }}">
                        <div class="trend-bar-units">{{ $week['units'] ?: '' }}</div>
                        <div class="trend-bar-fill" style="height:{{ $h }}px;opacity:{{ $week['units'] > 0 ? 1 : .18 }}"></div>
                        <div class="trend-bar-label">{{ $week['label'] }}</div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="card">
        <div class="topbar" style="margin-bottom:.75rem">
            <div>
                <strong>Productos que suben o bajan</strong>
                <p class="muted" style="margin:.25rem 0 0">Comparando la 2ª mitad de las 12 semanas vs la 1ª · ±15% = cambio claro</p>
            </div>
        </div>
        <div style="overflow:auto">
            <table>
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th style="text-align:right">Total 12 sem.</th>
                        <th style="text-align:right">1ª mitad</th>
                        <th style="text-align:right">2ª mitad</th>
                        <th>Tendencia</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($trend['movers'] as $row)
                        @php
                            $delta = $fmtDelta($row['delta']);
                            $badge = match ($row['direction']) {
                                'up' => ['badge-ok', 'Subiendo'],
                                'down' => ['badge-off', 'Bajando'],
                                default => ['', 'Estable'],
                            };
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $row['code'] }}</strong>
                                <div><a href="{{ route('inventory.products.show', $row['id']) }}">{{ $row['name'] }}</a></div>
                            </td>
                            <td style="text-align:right">{{ number_format($row['total']) }}</td>
                            <td style="text-align:right">{{ number_format($row['first_half']) }}</td>
                            <td style="text-align:right">{{ number_format($row['second_half']) }}</td>
                            <td>
                                <span class="badge {{ $badge[0] }}">{{ $badge[1] }}</span>
                                @if ($delta !== null)
                                    <span class="muted" style="margin-left:.35rem;font-size:.85rem">{{ $delta }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted">Sin datos de tendencia.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

@elseif ($section === 'in_transit')
    @php
        $orders = $analysis['in_transit_orders'];
        $sum = $analysis['summary'];
        $followMinDays = max(0, (int) request('transit_days', 0));
    @endphp
    <div class="meta" style="margin-bottom:1rem;grid-template-columns:repeat(auto-fit,minmax(140px,1fr))">
        <div class="card">Órdenes en ruta<strong>{{ number_format($sum['in_transit_orders']) }}</strong>
            <span class="muted" style="font-size:.82rem">{{ number_format($sum['in_transit_units']) }} u. · {{ number_format($sum['in_transit_skus']) }} productos</span>
        </div>
        <div class="card">Atraso ≥3d<strong>{{ number_format($sum['in_transit_delayed_orders']) }}</strong>
            <span class="muted" style="font-size:.82rem">{{ number_format($sum['in_transit_delayed_units']) }} u.</span>
        </div>
        <div class="card">Atascadas ≥7d<strong>{{ number_format($sum['in_transit_stuck_orders']) }}</strong>
            <span class="muted" style="font-size:.82rem">{{ number_format($sum['in_transit_stuck_units']) }} u.</span>
        </div>
    </div>

    <div class="card" style="margin-bottom:1rem" id="in-transit-followup">
        <div class="topbar" style="margin-bottom:.75rem">
            <div>
                <strong>Órdenes en ruta</strong>
                <p class="muted" style="margin:.25rem 0 0">Selecciona las que llevan X días y genera el texto de seguimiento</p>
            </div>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <a class="btn btn-secondary" href="{{ route('sales.sales.index', ['status' => 'in_transit']) }}">Todas en ruta</a>
                <a class="btn btn-secondary" href="{{ route('sales.sales.index', ['stuck_in_transit' => 1]) }}">Solo atascadas</a>
            </div>
        </div>

        <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-bottom:.85rem">
            <span class="muted" style="font-size:.85rem">Mostrar ≥</span>
            @foreach ([0, 1, 2, 3, 5, 7, 10, 14] as $daysOpt)
                <button
                    type="button"
                    class="btn {{ $followMinDays === $daysOpt ? '' : 'btn-secondary' }} js-transit-days-filter"
                    style="padding:.3rem .65rem;font-size:.85rem"
                    data-min-days="{{ $daysOpt }}"
                >{{ $daysOpt === 0 ? 'Todas' : $daysOpt.'d' }}</button>
            @endforeach
            <span class="muted" style="font-size:.85rem;margin-left:.25rem" id="in-transit-visible-count"></span>
        </div>

        <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-bottom:.75rem">
            <label style="display:inline-flex;align-items:center;gap:.4rem;font-size:.9rem">
                <input type="checkbox" id="in-transit-select-all" style="width:auto;min-width:0">
                Seleccionar visibles
            </label>
            <button type="button" class="btn" id="in-transit-generate">Generar texto</button>
            <button type="button" class="btn btn-secondary" id="in-transit-copy" disabled>Copiar</button>
            <span class="muted" style="font-size:.85rem" id="in-transit-selected-count">0 seleccionadas</span>
        </div>

        <div style="overflow:auto">
            <table>
                <thead>
                    <tr>
                        <th style="width:2rem"></th>
                        <th>Orden</th>
                        <th>Cliente</th>
                        <th>Productos</th>
                        <th style="text-align:right">U.</th>
                        <th style="text-align:right">Días</th>
                        <th>Estado</th>
                        <th>Courier</th>
                        <th>En ruta desde</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        @php
                            $badge = match ($order->delay_bucket) {
                                'stuck' => 'badge-off',
                                'delayed' => 'badge-warn',
                                default => 'badge-ok',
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
                                    style="width:auto;min-width:0"
                                    value="{{ $order->id }}"
                                    aria-label="Seleccionar {{ $order->number }}"
                                >
                            </td>
                            <td>
                                <a href="{{ route('sales.sales.show', $order->id) }}"><strong>{{ $order->number }}</strong></a>
                                @if ($order->seller_name)
                                    <div class="muted" style="font-size:.78rem">{{ $order->seller_name }}</div>
                                @endif
                            </td>
                            <td>
                                {{ $order->customer_name ?: '—' }}
                                @if ($order->customer_phone)
                                    <div class="muted" style="font-size:.78rem">{{ $order->customer_phone }}</div>
                                @endif
                                @if ($order->customer_municipality || $order->customer_department)
                                    <div class="muted" style="font-size:.78rem">
                                        {{ collect([$order->customer_municipality, $order->customer_department])->filter()->implode(', ') }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div style="max-width:18rem;font-size:.85rem" title="{{ collect($order->products ?? [])->map(fn ($p) => ($p['name'] ?? '').' ×'.($p['quantity'] ?? 0))->implode(' · ') }}">
                                    {{ \Illuminate\Support\Str::limit(collect($order->products ?? [])->map(fn ($p) => ($p['name'] ?? '—').' ×'.($p['quantity'] ?? 0))->implode(' · ') ?: '—', 60) }}
                                </div>
                            </td>
                            <td style="text-align:right">{{ number_format((int) $order->units) }}</td>
                            <td style="text-align:right"><span class="badge {{ $badge }}">{{ number_format((int) $order->days_in_transit) }}d</span></td>
                            <td><span class="badge {{ $badge }}">{{ $order->delay_label }}</span></td>
                            <td>
                                @if ($order->sistrack_shipping_status)
                                    <div style="font-size:.85rem">{{ $order->sistrack_shipping_status }}</div>
                                @else
                                    <span class="muted">—</span>
                                @endif
                                @if ($order->courier_tracking_code)
                                    <div class="muted" style="font-size:.75rem">{{ $order->courier_tracking_code }}</div>
                                @endif
                            </td>
                            <td>
                                {{ $order->in_transit_since ? \Illuminate\Support\Carbon::parse($order->in_transit_since)->format('d/m/Y H:i') : '—' }}
                                <div class="muted" style="font-size:.75rem">Venta {{ $order->sold_at ? \Illuminate\Support\Carbon::parse($order->sold_at)->format('d/m/Y') : '—' }}</div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="muted">No hay órdenes en ruta ahora.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div style="margin-top:1rem">
            <label for="in-transit-text" class="muted" style="font-size:.85rem;display:block;margin-bottom:.35rem">Texto de seguimiento</label>
            <textarea
                id="in-transit-text"
                rows="10"
                readonly
                placeholder="Selecciona órdenes y pulsa Generar texto…"
                style="width:100%;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:.85rem;line-height:1.45"
            ></textarea>
            <p class="muted" style="font-size:.82rem;margin:.35rem 0 0" id="in-transit-generate-status"></p>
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
    </div>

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

    <div class="card">
        <div class="topbar" style="margin-bottom:.75rem">
            <div>
                <strong>Resumen por producto</strong>
                <p class="muted" style="margin:.25rem 0 0">Unidades agregadas de las mismas órdenes</p>
            </div>
        </div>
        <div style="overflow:auto">
            <table>
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th style="text-align:right">Unidades</th>
                        <th style="text-align:right">Órdenes</th>
                        <th style="text-align:right">Días (más vieja)</th>
                        <th>Desde</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($analysis['in_transit'] as $row)
                        <tr>
                            <td>
                                <strong>{{ $row->code }}</strong>
                                <div><a href="{{ route('inventory.products.show', $row->product_id) }}">{{ $row->name }}</a></div>
                            </td>
                            <td style="text-align:right">{{ number_format((int) $row->units) }}</td>
                            <td style="text-align:right">{{ number_format((int) $row->sales_count) }}</td>
                            <td style="text-align:right">
                                <span class="badge {{ $row->days_open >= 7 ? 'badge-off' : 'badge-warn' }}">{{ number_format((int) $row->days_open) }}d</span>
                            </td>
                            <td>{{ $row->oldest_at ? \Illuminate\Support\Carbon::parse($row->oldest_at)->format('d/m/Y') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted">No hay productos en ruta ahora.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

@elseif ($section === 'undelivered')
    <div class="meta" style="margin-bottom:1rem;grid-template-columns:repeat(auto-fit,minmax(150px,1fr))">
        <div class="card">Bodega (confirmadas)<strong>{{ number_format($analysis['summary']['warehouse_units']) }}</strong>
            <span class="muted" style="font-size:.82rem">{{ number_format($analysis['summary']['warehouse_skus']) }} productos</span>
        </div>
        <div class="card">En ruta<strong>{{ number_format($analysis['summary']['in_transit_units']) }}</strong>
            <span class="muted" style="font-size:.82rem">{{ number_format($analysis['summary']['in_transit_skus']) }} productos</span>
        </div>
        <div class="card">Atascadas ≥{{ $analysis['summary']['min_days'] }}d<strong>{{ number_format($analysis['summary']['undelivered_units']) }}</strong>
            <span class="muted" style="font-size:.82rem">{{ number_format($analysis['summary']['undelivered_skus']) }} productos</span>
        </div>
    </div>

    <div class="card" style="margin-bottom:1rem">
        <div class="topbar" style="margin-bottom:.75rem">
            <div>
                <strong>En bodega (confirmadas, aún no salen)</strong>
                <p class="muted" style="margin:.25rem 0 0">Estado Confirmada · esperando despacho</p>
            </div>
        </div>
        <div style="overflow:auto">
            <table>
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th style="text-align:right">Unidades</th>
                        <th style="text-align:right">Ventas</th>
                        <th style="text-align:right">Días</th>
                        <th>Desde</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($analysis['warehouse'] as $row)
                        <tr>
                            <td>
                                <strong>{{ $row->code }}</strong>
                                <div><a href="{{ route('inventory.products.show', $row->product_id) }}">{{ $row->name }}</a></div>
                            </td>
                            <td style="text-align:right">{{ number_format((int) $row->units) }}</td>
                            <td style="text-align:right">{{ number_format((int) $row->sales_count) }}</td>
                            <td style="text-align:right">{{ number_format((int) $row->days_open) }}d</td>
                            <td>{{ $row->oldest_at ? \Illuminate\Support\Carbon::parse($row->oldest_at)->format('d/m/Y') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted">No hay productos confirmados pendientes de salida.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="topbar" style="margin-bottom:.75rem">
            <div>
                <strong>Sin entregar ≥{{ $analysis['summary']['min_days'] }} días</strong>
                <p class="muted" style="margin:.25rem 0 0">Bodega o en ruta · cambia el filtro “Sin entregar ≥Xd” arriba</p>
            </div>
            <a class="btn btn-secondary" href="{{ route('sales.sales.index', ['stuck_in_transit' => 1]) }}">Ventas atascadas</a>
        </div>
        <div style="overflow:auto">
            <table>
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th style="text-align:right">Unidades</th>
                        <th style="text-align:right">Bodega</th>
                        <th style="text-align:right">En ruta</th>
                        <th style="text-align:right">Días</th>
                        <th>Dónde</th>
                        <th>Desde</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($analysis['undelivered'] as $row)
                        <tr>
                            <td>
                                <strong>{{ $row->code }}</strong>
                                <div><a href="{{ route('inventory.products.show', $row->product_id) }}">{{ $row->name }}</a></div>
                            </td>
                            <td style="text-align:right">{{ number_format((int) $row->units) }}</td>
                            <td style="text-align:right">{{ number_format((int) $row->units_confirmed) }}</td>
                            <td style="text-align:right">{{ number_format((int) $row->units_in_transit) }}</td>
                            <td style="text-align:right"><span class="badge badge-off">{{ number_format((int) $row->days_open) }}d</span></td>
                            <td><span class="badge badge-warn">{{ $row->signal }}</span></td>
                            <td>{{ $row->oldest_at ? \Illuminate\Support\Carbon::parse($row->oldest_at)->format('d/m/Y') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="muted">Nada lleva ≥{{ $analysis['summary']['min_days'] }} días sin entregar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

@elseif ($section === 'returns')
    <div class="card">
        <div class="topbar" style="margin-bottom:.75rem">
            <div>
                <strong>Más devoluciones</strong>
                <p class="muted" style="margin:.25rem 0 0">
                    {{ number_format($analysis['summary']['return_units']) }} u. ·
                    {{ number_format($analysis['summary']['return_skus']) }} productos en el período
                </p>
            </div>
            <a class="btn btn-secondary" href="{{ route('sales.sales.index', ['status' => 'returned']) }}">Ver devoluciones</a>
        </div>
        <div style="overflow:auto">
            <table>
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th style="text-align:right">Devueltas</th>
                        <th style="text-align:right">Vendidas*</th>
                        <th style="text-align:right">Tasa</th>
                        <th style="text-align:right"># devol.</th>
                        <th>Última devolución</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($analysis['returns'] as $row)
                        <tr>
                            <td>
                                <strong>{{ $row->code }}</strong>
                                <div><a href="{{ route('inventory.products.show', $row->product_id) }}">{{ $row->name }}</a></div>
                            </td>
                            <td style="text-align:right"><span class="badge badge-off">{{ number_format((int) $row->units_returned) }}</span></td>
                            <td style="text-align:right">{{ number_format((int) $row->units_sold) }}</td>
                            <td style="text-align:right">{{ number_format((float) $row->return_rate, 1) }}%</td>
                            <td style="text-align:right">{{ number_format((int) $row->returns_count) }}</td>
                            <td>{{ $row->last_returned_at ? \Illuminate\Support\Carbon::parse($row->last_returned_at)->format('d/m/Y') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted">Sin devoluciones en este período.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="muted" style="margin:.75rem 0 0;font-size:.82rem">* Vendidas = unidades no anuladas/no devolución del mismo período. Tasa = devueltas ÷ (vendidas + devueltas).</p>
    </div>

@elseif ($section === 'stalled')
    <div class="card">
        <div class="topbar" style="margin-bottom:.75rem">
            <div>
                <strong>Estancados</strong>
                <p class="muted" style="margin:.25rem 0 0">Vendían en 60 días previos y llevan 21 días en cero · aún con stock</p>
            </div>
        </div>
        <div style="overflow:auto">
            <table>
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th style="text-align:right">Antes</th>
                        <th style="text-align:right">Reciente</th>
                        <th style="text-align:right">Stock</th>
                        <th style="text-align:right">Valor</th>
                        <th>Señal</th>
                        <th>Última venta</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($analysis['stalled'] as $row)
                        <tr>
                            <td>
                                <strong>{{ $row->code }}</strong>
                                <div><a href="{{ route('inventory.products.show', $row) }}">{{ $row->name }}</a></div>
                            </td>
                            <td style="text-align:right">{{ number_format((int) $row->units_prior) }}</td>
                            <td style="text-align:right"><span class="badge badge-off">{{ (int) $row->units_recent }}</span></td>
                            <td style="text-align:right">{{ number_format((int) $row->stock_on_hand) }}</td>
                            <td style="text-align:right">{{ money($row->stock_value) }}</td>
                            <td class="muted" style="font-size:.88rem">{{ $row->signal }}</td>
                            <td>{{ $row->last_sold_at ? \Illuminate\Support\Carbon::parse($row->last_sold_at)->format('d/m/Y') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="muted">No hay productos estancados con estos filtros.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

@else
    <div class="card">
        <div class="topbar" style="margin-bottom:.75rem">
            <div>
                <strong>Para liquidar</strong>
                <p class="muted" style="margin:.25rem 0 0">Stock sin venta ≥ 45 días (o nunca) · ordenado por valor a precio de venta</p>
            </div>
            <a class="btn btn-secondary" href="{{ route('inventory.products.bulk-promos', ['channel' => 'all']) }}">Ir a promociones</a>
        </div>
        <div style="overflow:auto">
            <table>
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th style="text-align:right">Stock</th>
                        <th style="text-align:right">Valor</th>
                        <th style="text-align:right">Días idle</th>
                        <th>Señal</th>
                        <th>Última venta</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($analysis['liquidate'] as $row)
                        <tr>
                            <td>
                                <strong>{{ $row->code }}</strong>
                                <div><a href="{{ route('inventory.products.show', $row) }}">{{ $row->name }}</a></div>
                            </td>
                            <td style="text-align:right">{{ number_format((int) $row->stock_on_hand) }}</td>
                            <td style="text-align:right">{{ money($row->stock_value) }}</td>
                            <td style="text-align:right">{{ $row->days_idle !== null ? number_format((int) $row->days_idle) : '∞' }}</td>
                            <td><span class="badge badge-warn">{{ $row->signal }}</span></td>
                            <td>{{ $row->last_sold_at ? \Illuminate\Support\Carbon::parse($row->last_sold_at)->format('d/m/Y') : 'Nunca' }}</td>
                            <td><a class="btn btn-secondary" style="padding:.3rem .65rem;font-size:.82rem" href="{{ route('inventory.products.edit', $row) }}">Editar</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="muted">No hay candidatos claros de liquidación.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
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
