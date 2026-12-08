@extends('layouts.app')

@section('title', 'Comisiones')

@section('content')
<div class="topbar">
    <div>
        <h1>Comisiones por venta</h1>
        <p class="muted">En tiempo real · solo ventas <strong>entregadas</strong> generan comisión · {{ $from->format('d/m/Y') }} – {{ $to->format('d/m/Y') }}</p>
    </div>
    <a class="btn btn-secondary" href="{{ route('sales.seller-settlements.index') }}">Liquidaciones</a>
</div>

@if ($error)
    <div class="flash" style="background:#fef2f2;color:#991b1b;border-color:#fecaca;margin-bottom:1rem">{{ $error }}</div>
@endif

<div class="card" style="margin-bottom:1rem">
    <form class="search" method="GET" action="{{ route('sales.commissions.index') }}" style="flex-wrap:wrap;align-items:end">
        <div class="field" style="margin:0">
            <label for="period_type">Período</label>
            <select id="period_type" name="period_type">
                @foreach (\App\Models\SellerSettlement::PERIOD_LABELS as $value => $label)
                    <option value="{{ $value }}" @selected($periodType === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="field" style="margin:0" id="anchor-field">
            <label for="anchor_date">Fecha de referencia</label>
            <input id="anchor_date" type="date" name="anchor_date" value="{{ $anchorDate }}">
        </div>
        <div class="field" style="margin:0" id="from-field">
            <label for="from">Desde</label>
            <input id="from" type="date" name="from" value="{{ request('from', $from->toDateString()) }}">
        </div>
        <div class="field" style="margin:0" id="to-field">
            <label for="to">Hasta</label>
            <input id="to" type="date" name="to" value="{{ request('to', $to->toDateString()) }}">
        </div>
        <button class="btn" type="submit">Ver</button>
    </form>
</div>

<div class="meta" style="margin-bottom:1rem;grid-template-columns:repeat(auto-fit,minmax(170px,1fr))">
    <div class="card">Ganada en el período<strong>{{ money($totals['earned']) }}</strong></div>
    <div class="card">Ya liquidada<strong>{{ money($totals['settled']) }}</strong></div>
    <div class="card">Pendiente de pagar<strong style="color:var(--signal)">{{ money($totals['pending']) }}</strong></div>
    <div class="card">Por entregar (posible)<strong class="muted">{{ money($totals['upcoming']) }}</strong></div>
</div>

<div class="card">
    <table>
        <thead>
            <tr>
                <th>Vendedor</th>
                <th>Comisión</th>
                <th>Entregadas</th>
                <th>Ganada</th>
                <th>Ya liquidada</th>
                <th>Pendiente</th>
                <th>Por entregar</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td><a href="{{ route('sales.sellers.show', $row['seller']) }}">{{ $row['seller']->name }}</a></td>
                    <td class="muted">{{ $row['seller']->commissionSummary() }}</td>
                    <td>{{ $row['delivered_count'] }}<div class="muted">{{ money($row['delivered_total']) }}</div></td>
                    <td><strong>{{ money($row['earned']) }}</strong></td>
                    <td>{{ money($row['settled']) }}<div class="muted">{{ $row['settled_count'] }} ventas</div></td>
                    <td><strong style="color:var(--signal)">{{ money($row['pending']) }}</strong><div class="muted">{{ $row['pending_count'] }} ventas</div></td>
                    <td class="muted">{{ money($row['upcoming']) }}<div>{{ $row['upcoming_count'] }} en ruta / confirmadas</div></td>
                    <td>
                        @if ($row['pending_count'] > 0)
                            <a class="btn btn-secondary" href="{{ route('sales.seller-settlements.create', [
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
                <tr><td colspan="8" class="muted">Ningún vendedor tiene comisión activa. Actívala en la ficha del vendedor (Editar → «Tiene comisión por venta»).</td></tr>
            @endforelse
        </tbody>
    </table>
    <p class="muted" style="margin:.75rem 0 0;font-size:.85rem">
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
