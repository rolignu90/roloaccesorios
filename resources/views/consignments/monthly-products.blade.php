@extends('layouts.app')

@section('title', 'Entregas por mes')

@section('content')
<x-page-header title="Entregas por mes" subtitle="Cantidad de productos entregados en consignación por mes y consignatario. Montos con IVA.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('consignments.dashboard') }}">Dashboard</a>
        <a class="btn btn-secondary" href="{{ route('consignments.index') }}">Entregas</a>
        <a class="btn" href="{{ route('consignments.create') }}">Nueva consignación</a>
    </x-slot:actions>
</x-page-header>

<form class="card filter-card" method="GET" action="{{ route('consignments.monthly-products') }}" role="search" aria-label="Filtrar entregas por mes">
    <div class="filters">
        <x-field label="Desde" for="from">
            <input id="from" type="date" name="from" value="{{ $from->toDateString() }}">
        </x-field>
        <x-field label="Hasta" for="to">
            <input id="to" type="date" name="to" value="{{ $to->toDateString() }}">
        </x-field>
        <x-field label="Consignatario" for="m-party-type">
            <select id="m-party-type" name="party_type" data-no-search>
                <option value="">Todos (cliente/vendedor)</option>
                <option value="customer" @selected(request('party_type') === 'customer')>Cliente</option>
                <option value="seller" @selected(request('party_type') === 'seller')>Vendedor</option>
            </select>
        </x-field>
        <x-field label="Buscar" for="m-q" class="filter-wide">
            <input id="m-q" type="text" name="q" value="{{ request('q') }}" placeholder="Cliente, vendedor o producto">
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Filtrar</button>
        </div>
    </div>
    <p class="filter-note">Suma la cantidad entregada (sin descontar devoluciones). Las consignaciones anuladas no se incluyen.</p>
</form>

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>Mes</th>
                <th>Consignatario</th>
                <th>Producto</th>
                <th class="num" title="Unidades entregadas, sin descontar devoluciones">Cantidad</th>
                <th class="num">Precio c/IVA</th>
                <th class="num" title="Cantidad × precio, con IVA">Total entregado c/IVA</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="nowrap">{{ \Illuminate\Support\Str::ucfirst($row->month_label) }}</td>
                    <td>
                        <span class="cell-title">{{ $row->party_name }}</span>
                        <span class="cell-sub">{{ $row->party_type === 'seller' ? 'Vendedor' : 'Cliente' }}</span>
                    </td>
                    <td>
                        {{ $row->product_name }}
                        <span class="cell-sub">{{ $row->product_code }}</span>
                    </td>
                    <td class="num strong">{{ number_format((int) $row->quantity) }}</td>
                    <td class="num"><x-money :value="$row->unit_price_with_vat" /></td>
                    <td class="num strong"><x-money :value="$row->total_with_vat" /></td>
                </tr>
            @empty
                <x-empty :colspan="6" title="Sin entregas">No hay entregas en el período seleccionado.</x-empty>
            @endforelse
        </tbody>
        @if ($rows->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="3">Totales</td>
                    <td class="num">{{ number_format((int) $rows->sum('quantity')) }}</td>
                    <td></td>
                    <td class="num"><x-money :value="$rows->sum('total_with_vat')" /></td>
                </tr>
            </tfoot>
        @endif
    </x-table>
</div>
@endsection
