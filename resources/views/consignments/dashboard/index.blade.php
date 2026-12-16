@extends('layouts.app')

@section('title', 'Dashboard consignación')

@section('content')
<x-page-header title="Dashboard consignación" subtitle="Entregado, adeudado y pagado. Montos con IVA.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('consignments.index') }}">Listado</a>
        <a class="btn btn-secondary" href="{{ route('consignments.settle') }}">Liquidar</a>
        <a class="btn" href="{{ route('consignments.create') }}">Nueva consignación</a>
    </x-slot:actions>
</x-page-header>

<form class="card filter-card" method="GET" action="{{ route('consignments.dashboard') }}" role="search" aria-label="Filtrar período">
    <div class="filters">
        <x-field label="Desde" for="d-from">
            <input id="d-from" type="date" name="from" value="{{ $from->toDateString() }}">
        </x-field>
        <x-field label="Hasta" for="d-to">
            <input id="d-to" type="date" name="to" value="{{ $to->toDateString() }}">
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Filtrar período</button>
        </div>
    </div>
    <p class="filter-note">El saldo adeudado global incluye todas las consignaciones abiertas (no solo el período).</p>
</form>

<div class="kpis">
    <x-kpi label="Entregado (período)" :value="money($delivered)" />
    <x-kpi label="Devuelto (período)" :value="money($returned)" />
    <x-kpi label="Pagado (período)" :value="money($paid)" tone="ok" />
    <x-kpi label="Saldo adeudado" :value="money($balance)" tone="danger" hint="Todas las abiertas" accent />
    <x-kpi label="Abiertas / parciales" :value="number_format((int) $open_count)" />
    <x-kpi label="Liquidadas (período)" :value="number_format((int) $settled_count)" />
</div>

<div class="grid-2">
    <div class="card card-flush">
        <div class="card-header"><h2>Por consignatario</h2></div>
        <x-table class="table-compact">
            <thead>
                <tr>
                    <th>Consignatario</th>
                    <th class="num" title="Valor entregado (todas las fechas), con IVA">Entregado</th>
                    <th class="num" title="Pagos recibidos, con IVA">Pagado</th>
                    <th class="num" title="Saldo pendiente, con IVA">Adeudado</th>
                    <th><span class="sr-only">Acciones</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($by_party as $row)
                    <tr>
                        <td>
                            <span class="cell-title">{{ $row->code }} — {{ $row->name }}</span>
                            <span class="cell-sub">{{ $row->party_label }}</span>
                        </td>
                        <td class="num"><x-money :value="$row->delivered" /></td>
                        <td class="num"><x-money :value="$row->paid" /></td>
                        <td class="num strong"><x-money :value="$row->balance" /></td>
                        <td class="actions-cell">
                            @if ((float) $row->balance > 0.009)
                                <a class="btn btn-sm btn-secondary"
                                   href="{{ route('consignments.settle', [
                                       'party_type' => $row->party_type,
                                       $row->party_type === 'seller' ? 'seller_id' : 'customer_id' => $row->party_id,
                                   ]) }}">Liquidar</a>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty :colspan="5" title="Sin datos">No hay consignaciones registradas.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </div>
    <div class="card card-flush">
        <div class="card-header"><h2>Productos en consignación</h2></div>
        <x-table class="table-compact">
            <thead>
                <tr>
                    <th>Producto</th>
                    <th class="num" title="Unidades entregadas que no se han devuelto">Cant. fuera</th>
                    <th class="num">Valor c/IVA</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($top_products as $row)
                    <tr>
                        <td>
                            <span class="cell-title">{{ $row->name }}</span>
                            <span class="cell-sub">{{ $row->code }}</span>
                        </td>
                        <td class="num">{{ number_format((int) $row->qty_out) }}</td>
                        <td class="num"><x-money :value="$row->value_out" /></td>
                    </tr>
                @empty
                    <x-empty :colspan="3" title="Nada pendiente fuera">No hay unidades entregadas sin devolver.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </div>
</div>

<div class="grid-2 mt-4">
    <div class="card card-flush">
        <div class="card-header"><h2>Antigüedad (abiertas)</h2></div>
        <x-table class="table-compact">
            <thead>
                <tr>
                    <th>Número</th>
                    <th>Consignatario</th>
                    <th class="num" title="Días desde la entrega">Días</th>
                    <th class="num" title="Saldo pendiente, con IVA">Saldo</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($aging as $row)
                    <tr>
                        <td><a class="cell-title" href="{{ route('consignments.show', $row) }}">{{ $row->number }}</a></td>
                        <td>{{ $row->partyName() }}</td>
                        <td class="num">{{ (int) $row->days_open }}</td>
                        <td class="num"><x-money :value="$row->balance_with_vat" /></td>
                    </tr>
                @empty
                    <x-empty :colspan="4" title="Sin saldos abiertos" />
                @endforelse
            </tbody>
        </x-table>
    </div>
    <div class="card card-flush">
        <div class="card-header"><h2>Recientes</h2></div>
        <x-table class="table-compact">
            <thead>
                <tr>
                    <th>Número</th>
                    <th>Entrega</th>
                    <th>Estado</th>
                    <th class="num" title="Saldo pendiente, con IVA">Saldo</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recent as $row)
                    <tr>
                        <td><a class="cell-title" href="{{ route('consignments.show', $row) }}">{{ $row->number }}</a></td>
                        <td class="nowrap">{{ $row->delivered_at?->format('d/m/Y') }}</td>
                        <td>@include('consignments._status', ['consignment' => $row])</td>
                        <td class="num"><x-money :value="$row->balance_with_vat" /></td>
                    </tr>
                @empty
                    <x-empty :colspan="4" title="Aún no hay consignaciones" />
                @endforelse
            </tbody>
        </x-table>
    </div>
</div>
@endsection
