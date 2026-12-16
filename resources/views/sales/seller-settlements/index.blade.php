@extends('layouts.app')

@section('title', 'Liquidaciones de vendedores')

@section('content')
<x-page-header title="Liquidaciones de vendedores" subtitle="Semanal o mensual · externos (margen) e internos (salario + comisión)">
    <x-slot:actions>
        <a class="btn" href="{{ route('sales.seller-settlements.create') }}">Nueva liquidación</a>
    </x-slot:actions>
</x-page-header>

@if (session('success'))
    <x-alert tone="ok">{{ session('success') }}</x-alert>
@endif

<form class="card filter-card" method="GET" action="{{ route('sales.seller-settlements.index') }}" role="search" aria-label="Filtrar liquidaciones">
    <div class="filters">
        <x-field label="Vendedor" for="f-seller" class="filter-wide">
            <select id="f-seller" name="seller_id">
                <option value="">Todos los vendedores</option>
                @foreach ($sellers as $seller)
                    <option value="{{ $seller->id }}" @selected((string) request('seller_id') === (string) $seller->id)>
                        {{ $seller->code }} — {{ $seller->name }}
                    </option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Estado" for="f-status">
            <select id="f-status" name="status" data-no-search>
                <option value="">Todos los estados</option>
                <option value="paid" @selected(request('status') === 'paid')>Pagadas</option>
                <option value="voided" @selected(request('status') === 'voided')>Anuladas</option>
            </select>
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Filtrar</button>
            @if (request('seller_id') || request('status'))
                <a class="btn btn-ghost" href="{{ route('sales.seller-settlements.index') }}">Limpiar</a>
            @endif
        </div>
    </div>
</form>

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>Número</th>
                <th>Vendedor</th>
                <th>Período</th>
                <th class="num" title="Ventas entregadas / devoluciones incluidas">Ventas / dev.</th>
                <th class="num">Comisión</th>
                <th class="num" title="Total de la liquidación: parte aplicada a consignaciones + efectivo">A pagar</th>
                <th>Estado</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($settlements as $row)
                <tr @class(['row-muted' => $row->isVoided()])>
                    <td><a class="strong nowrap" href="{{ route('sales.seller-settlements.show', $row) }}">{{ $row->number }}</a></td>
                    <td>
                        <span class="cell-title">{{ $row->seller?->name }}</span>
                        <span class="cell-sub"><span class="mono">{{ $row->seller?->code }}</span> · {{ $row->sellerTypeLabel() }}</span>
                    </td>
                    <td>
                        {{ $row->periodLabel() }}
                        <span class="cell-sub">{{ $row->period_from->format('d/m/Y') }} – {{ $row->period_to->format('d/m/Y') }}</span>
                    </td>
                    <td class="num">{{ $row->sales_count }} / {{ $row->returns_count }} dev.</td>
                    <td class="num">
                        @if ($row->hasCommission())
                            <x-money :value="$row->commission_amount" />
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td class="num strong"><x-money :value="$row->amount_due" /></td>
                    <td>
                        <x-badge :tone="$row->isVoided() ? 'neutral' : 'ok'">{{ $row->isVoided() ? 'Anulada' : 'Pagada' }}</x-badge>
                    </td>
                    <td class="actions-cell"><a class="btn btn-sm btn-ghost" href="{{ route('sales.seller-settlements.show', $row) }}">Ver</a></td>
                </tr>
            @empty
                <x-empty :colspan="8" title="Aún no hay liquidaciones." />
            @endforelse
        </tbody>
    </x-table>
    @if ($settlements->hasPages())
        <div class="card-footer m-0">{{ $settlements->links() }}</div>
    @endif
</div>
@endsection
