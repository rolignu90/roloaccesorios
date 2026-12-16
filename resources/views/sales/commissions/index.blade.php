@extends('layouts.app')

@section('title', 'Comisiones')

@section('content')
<x-page-header title="Comisiones por venta" subtitle="En tiempo real · solo ventas entregadas generan comisión · {{ $from->format('d/m/Y') }} – {{ $to->format('d/m/Y') }}">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('sales.seller-settlements.index') }}">Liquidaciones</a>
    </x-slot:actions>
</x-page-header>

@if ($error)
    <x-alert tone="danger">{{ $error }}</x-alert>
@endif

<form class="card filter-card" method="GET" action="{{ route('sales.commissions.index') }}" role="search" aria-label="Elegir período">
    <div class="filters">
        <x-field label="Período" for="period_type">
            <select id="period_type" name="period_type" data-no-search>
                @foreach (\App\Models\SellerSettlement::PERIOD_LABELS as $value => $label)
                    <option value="{{ $value }}" @selected($periodType === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Fecha de referencia" for="anchor_date" id="anchor-field">
            <input id="anchor_date" type="date" name="anchor_date" value="{{ $anchorDate }}">
        </x-field>
        <x-field label="Desde" for="from" id="from-field">
            <input id="from" type="date" name="from" value="{{ request('from', $from->toDateString()) }}">
        </x-field>
        <x-field label="Hasta" for="to" id="to-field">
            <input id="to" type="date" name="to" value="{{ request('to', $to->toDateString()) }}">
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Ver</button>
        </div>
    </div>
</form>

<div class="kpis">
    <x-kpi label="Ganada en el período" :value="money($totals['earned'])" hint="Ventas entregadas" />
    <x-kpi label="Ya liquidada" :value="money($totals['settled'])" />
    <x-kpi label="Pendiente de pagar" :value="money($totals['pending'])" tone="warn" accent />
    <x-kpi label="Por entregar (posible)" :value="money($totals['upcoming'])" hint="Confirmadas o en ruta" />
</div>

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>Vendedor</th>
                <th class="num" title="Ventas entregadas en el período y su total cobrado">Entregadas</th>
                <th class="num" title="Comisión ganada con la comisión actual del vendedor">Ganada</th>
                <th class="num">Ya liquidada</th>
                <th class="num" title="Ganada − ya liquidada">Pendiente</th>
                <th class="num" title="Comisión posible de ventas confirmadas o en ruta">Por entregar</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>
                        <a class="cell-title" href="{{ route('sales.sellers.show', $row['seller']) }}">{{ $row['seller']->name }}</a>
                        <span class="cell-sub">{{ $row['seller']->commissionSummary() }}</span>
                    </td>
                    <td class="num">
                        {{ $row['delivered_count'] }}
                        <span class="cell-sub"><x-money :value="$row['delivered_total']" muted /></span>
                    </td>
                    <td class="num strong"><x-money :value="$row['earned']" /></td>
                    <td class="num">
                        <x-money :value="$row['settled']" />
                        <span class="cell-sub">{{ $row['settled_count'] }} ventas</span>
                    </td>
                    <td class="num">
                        <x-money class="strong text-accent" :value="$row['pending']" />
                        <span class="cell-sub">{{ $row['pending_count'] }} ventas</span>
                    </td>
                    <td class="num">
                        <x-money :value="$row['upcoming']" muted />
                        <span class="cell-sub">{{ $row['upcoming_count'] }} en ruta / confirmadas</span>
                    </td>
                    <td class="actions-cell">
                        @if ($row['pending_count'] > 0)
                            <a class="btn btn-sm btn-secondary" href="{{ route('sales.seller-settlements.create', [
                                'seller_id' => $row['seller']->id,
                                'period_type' => $periodType,
                                'anchor_date' => $anchorDate,
                                'from' => $from->toDateString(),
                                'to' => $to->toDateString(),
                            ]) }}">Liquidar</a>
                        @endif
                    </td>
                </tr>
            @empty
                <x-empty :colspan="7" title="Ningún vendedor tiene comisión activa.">
                    Actívala en la ficha del vendedor (Editar → «Tiene comisión por venta»).
                </x-empty>
            @endforelse
        </tbody>
        @if ($rows->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="2">Total</td>
                    <td class="num"><x-money :value="$totals['earned']" /></td>
                    <td class="num"><x-money :value="$totals['settled']" /></td>
                    <td class="num"><x-money :value="$totals['pending']" /></td>
                    <td class="num"><x-money :value="$totals['upcoming']" /></td>
                    <td></td>
                </tr>
            </tfoot>
        @endif
    </x-table>
    <p class="card-footer small muted m-0">
        «Ganada» usa la comisión actual de cada vendedor. «Por entregar» son ventas confirmadas o en ruta vendidas en el período: generan comisión cuando se entreguen.
    </p>
</div>

<script>
(() => {
    const period = document.getElementById('period_type');
    const sync = () => {
        const custom = period.value === 'custom';
        document.getElementById('anchor-field').style.display = custom ? 'none' : '';
        document.getElementById('from-field').style.display = custom ? '' : 'none';
        document.getElementById('to-field').style.display = custom ? '' : 'none';
    };
    period.addEventListener('change', sync);
    sync();
})();
</script>
@endsection
