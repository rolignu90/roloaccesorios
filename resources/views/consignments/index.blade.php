@extends('layouts.app')

@section('title', 'Consignaciones')

@section('content')
@php
    $hasFilters = collect(request()->only(['q', 'party_type', 'status']))->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
@endphp

<x-page-header title="Consignaciones" subtitle="Productos entregados sin pago inmediato. Montos con IVA.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('consignments.dashboard') }}">Dashboard</a>
        <a class="btn btn-secondary" href="{{ route('consignments.settle') }}">Liquidar</a>
        <a class="btn" href="{{ route('consignments.create') }}">Nueva consignación</a>
    </x-slot:actions>
</x-page-header>

<form class="card filter-card" method="GET" action="{{ route('consignments.index') }}" role="search" aria-label="Filtrar consignaciones">
    <div class="filters">
        <x-field label="Buscar" for="f-q" class="filter-wide">
            <input id="f-q" type="text" name="q" value="{{ request('q') }}" placeholder="Número o consignatario">
        </x-field>
        <x-field label="Consignatario" for="f-party-type">
            <select id="f-party-type" name="party_type" data-no-search>
                <option value="">Todos (vendedor/cliente)</option>
                <option value="seller" @selected(request('party_type') === 'seller')>Vendedor</option>
                <option value="customer" @selected(request('party_type') === 'customer')>Cliente</option>
            </select>
        </x-field>
        <x-field label="Estado" for="f-status">
            <select id="f-status" name="status" data-no-search>
                <option value="">Todos los estados</option>
                @foreach (\App\Models\Consignment::STATUSES as $key => $label)
                    <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Filtrar</button>
            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('consignments.index') }}">Limpiar</a>
            @endif
        </div>
    </div>
</form>

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>Número</th>
                <th>Entrega</th>
                <th>Consignatario</th>
                <th class="num" title="Valor de los productos entregados, con IVA">Entregado c/IVA</th>
                <th class="num" title="Pagos recibidos, con IVA">Pagado</th>
                <th class="num" title="Valor de los productos devueltos, con IVA">Devuelto</th>
                <th class="num" title="Entregado − devuelto − pagado, con IVA">Saldo adeudado</th>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($consignments as $row)
                <tr @class(['row-muted' => $row->isVoided()])>
                    <td><a class="cell-title" href="{{ route('consignments.show', $row) }}">{{ $row->number }}</a></td>
                    <td class="nowrap">
                        {{ $row->delivered_at?->format('d/m/Y') }}
                        <span class="cell-sub">{{ $row->delivered_at?->format('H:i') }}</span>
                    </td>
                    <td>{{ $row->partyLabel() }}</td>
                    <td class="num"><x-money :value="$row->total_with_vat" /></td>
                    <td class="num"><x-money :value="$row->paid_with_vat" /></td>
                    <td class="num"><x-money :value="$row->returned_with_vat" /></td>
                    <td class="num strong"><x-money :value="$row->balance_with_vat" /></td>
                    <td>@include('consignments._status', ['consignment' => $row])</td>
                </tr>
            @empty
                <x-empty :colspan="8" title="Aún no hay consignaciones">Registra una con «Nueva consignación» o prueba con otros filtros.</x-empty>
            @endforelse
        </tbody>
    </x-table>
</div>
{{ $consignments->links() }}
@endsection
