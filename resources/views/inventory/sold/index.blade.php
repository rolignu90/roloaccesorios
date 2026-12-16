@extends('layouts.app')

@section('title', 'Vendidos por producto')

@section('content')
@php
    $maxUnits = max(1, (int) $rows->getCollection()->max('units_sold'));
    $periodLabel = $filters['period'] === 'custom'
        ? trim(($filters['from']?->format('d/m/Y') ?? '…').' – '.($filters['to']?->format('d/m/Y') ?? 'hoy'))
        : $periods[$filters['period']];
    $grossMargin = $totals['revenue'] - $totals['cogs'];
@endphp

<x-page-header title="Vendidos por producto" :subtitle="$periodLabel.' · unidades reales (los combos se cuentan por cada producto que incluyen) · sin anuladas'">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.sold.export', request()->query()) }}">Exportar CSV</a>
    </x-slot:actions>
</x-page-header>

<nav class="pill-tabs" aria-label="Período">
    @foreach ($periods as $key => $label)
        @continue($key === 'custom')
        <a class="{{ $filters['period'] === $key ? 'active' : '' }}" @if ($filters['period'] === $key) aria-current="page" @endif
           href="{{ route('inventory.sold.index', array_merge(request()->except(['period', 'from', 'to', 'page']), ['period' => $key])) }}">{{ $label }}</a>
    @endforeach
    <button type="button" id="sold-range-toggle" class="{{ $filters['period'] === 'custom' ? 'active' : '' }}">Rango de fechas…</button>
</nav>

<form class="card filter-card" method="GET" action="{{ route('inventory.sold.index') }}" role="search" aria-label="Filtrar vendidos">
    <input type="hidden" name="period" id="sold-period" value="{{ $filters['period'] }}">
    <div class="filters">
        <span id="sold-range" class="cluster filter-wide" @if ($filters['period'] !== 'custom') style="display:none" @endif>
            <x-field label="Desde" for="sold-from"><input id="sold-from" type="date" name="from" value="{{ $filters['from_input'] }}"></x-field>
            <x-field label="Hasta" for="sold-to"><input id="sold-to" type="date" name="to" value="{{ $filters['to_input'] }}"></x-field>
        </span>
        <x-field label="Buscar" for="sold-q" class="filter-wide">
            <input id="sold-q" type="text" name="q" value="{{ $filters['q'] }}" placeholder="Código o nombre">
        </x-field>
        <x-field label="Canal" for="sold-channel">
            <select id="sold-channel" name="channel" data-no-search>
                <option value="">Todos los canales</option>
                @foreach ($channels as $key => $label)
                    <option value="{{ $key }}" @selected($filters['channel'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        @if ($stores->count() > 1)
            <x-field label="Tienda" for="sold-store">
                <select id="sold-store" name="store_id" data-no-search>
                    <option value="">Todas las tiendas</option>
                    @foreach ($stores as $store)
                        <option value="{{ $store->id }}" @selected($filters['store_id'] === $store->id)>{{ $store->name }}</option>
                    @endforeach
                </select>
            </x-field>
        @endif
        <x-field label="Ordenar por" for="sold-sort">
            <select id="sold-sort" name="sort" data-no-search>
                @foreach ($sorts as $key => $label)
                    <option value="{{ $key }}" @selected($filters['sort'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <div class="filters-actions">
            <label class="check nowrap">
                <input type="checkbox" name="include_unsold" value="1" @checked($filters['include_unsold'])>
                Incluir sin ventas
            </label>
            <button class="btn" type="submit">Filtrar</button>
        </div>
    </div>
</form>

<div class="kpis">
    <x-kpi label="Unidades vendidas" :value="number_format($totals['units_sold'])" :hint="$totals['units_in_combos'] > 0 ? number_format($totals['units_in_combos']).' en combos' : null" accent />
    <x-kpi label="Productos distintos" :value="number_format($totals['products'])" />
    <x-kpi label="Ingreso c/IVA" :value="money($totals['revenue'])" title="Ventas de productos con IVA, sin envío" />
    @if ($canSeeCosts)
        <x-kpi label="Margen bruto c/IVA" :value="money($grossMargin)"
               :hint="$totals['revenue'] > 0 ? number_format($grossMargin / $totals['revenue'] * 100, 1).'% del ingreso' : null"
               :tone="$grossMargin < 0 ? 'danger' : 'ok'"
               title="Ingreso c/IVA − costo de productos (COGS)" />
    @endif
    <x-kpi label="Devoluciones" :value="number_format($totals['units_returned'])" hint="unidades" />
</div>

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>Producto</th>
                <th class="num">Vendidas</th>
                <th><span class="sr-only">Proporción</span></th>
                <th class="num" title="Unidades vendidas dentro de combos">En combos</th>
                <th class="num">Devol.</th>
                <th class="num" title="Número de ventas que incluyen el producto">Ventas</th>
                <th class="num" title="Ventas del producto con IVA, sin envío">Ingreso c/IVA</th>
                @if ($canSeeCosts)
                    <th class="num" title="Ingreso c/IVA − costo de productos (COGS)">Margen bruto c/IVA</th>
                @endif
                <th class="num">Stock</th>
                <th>Última venta</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                @php
                    $units = (int) $row->units_sold;
                    $stock = (int) $row->stock_on_hand;
                    $margin = (float) $row->revenue - (float) $row->cogs;
                @endphp
                <tr @unless ($row->is_active) class="row-muted" @endunless>
                    <td>
                        <a class="cell-title" href="{{ route('inventory.products.show', $row->id) }}">{{ $row->name }}</a>
                        <span class="cell-sub">{{ $row->code }}@unless ($row->is_active) · inactivo @endunless</span>
                    </td>
                    <td class="num fw-700">{{ number_format($units) }}</td>
                    <td class="w-full"><x-bar :value="$units" :max="$maxUnits" tone="accent" :label="$units.' unidades'" /></td>
                    <td class="num muted">{{ $row->units_in_combos ? number_format($row->units_in_combos) : '—' }}</td>
                    <td class="num">{{ $row->units_returned ? number_format($row->units_returned) : '—' }}</td>
                    <td class="num">{{ number_format($row->sales_count) }}</td>
                    <td class="num"><x-money :value="$row->revenue" /></td>
                    @if ($canSeeCosts)
                        <td class="num"><x-money :value="$margin" /></td>
                    @endif
                    <td class="num">
                        @if ($row->on_demand)
                            <span class="muted" title="On demand">{{ $stock }}</span>
                        @else
                            <x-badge :tone="$stock <= 0 ? 'danger' : 'neutral'">{{ $stock }} {{ $row->unit }}</x-badge>
                        @endif
                    </td>
                    <td class="nowrap muted">{{ $row->last_sold_at ? \Illuminate\Support\Carbon::parse($row->last_sold_at)->format('d/m/Y') : '—' }}</td>
                </tr>
            @empty
                <x-empty :colspan="$canSeeCosts ? 10 : 9" title="Sin ventas">No hay ventas con estos filtros.</x-empty>
            @endforelse
        </tbody>
    </x-table>
    <div class="card-footer">{{ $rows->links() }}</div>
</div>

<script>
document.getElementById('sold-range-toggle').addEventListener('click', () => {
    document.getElementById('sold-period').value = 'custom';
    const range = document.getElementById('sold-range');
    range.style.display = 'inline-flex';
    range.querySelector('input[name=from]').focus();
});
</script>
@endsection
