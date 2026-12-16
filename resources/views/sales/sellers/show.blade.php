@extends('layouts.app')

@section('title', $seller->name)

@section('content')
<x-page-header :title="$seller->name" :back="route('sales.sellers.index')" backLabel="Vendedores">
    <div class="cluster mt-2 small muted">
        <span class="mono">{{ $seller->code }}</span>
        <span>· Prefijo <span class="code-tag">{{ $seller->sale_prefix ?: 'V-' }}</span></span>
        <span>· {{ $seller->typeLabel() }}</span>
        <x-badge :tone="$seller->is_active ? 'ok' : 'neutral'">{{ $seller->is_active ? 'Activo' : 'Inactivo' }}</x-badge>
        @if ($seller->customer)
            <x-badge tone="ok">Cliente vinculado</x-badge>
            <a href="{{ route('sales.customers.show', $seller->customer) }}">
                {{ $seller->customer->code }} — {{ $seller->customer->name }}
            </a>
        @endif
    </div>
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('sales.sellers.edit', $seller) }}">Editar</a>
        <a class="btn btn-secondary" href="{{ route('sales.seller-settlements.create', ['seller_id' => $seller->id]) }}">Liquidar</a>
        <a class="btn" href="{{ route('sales.sales.create', ['seller_id' => $seller->id]) }}">Nueva venta</a>
    </x-slot:actions>
</x-page-header>

<div class="grid-2">
    <section class="card" aria-labelledby="seller-data-title">
        <div class="card-header"><h2 id="seller-data-title">Datos del vendedor</h2></div>
        <dl class="dl">
            <dt>Prefijo de venta</dt>
            <dd><span class="code-tag">{{ $seller->sale_prefix ?: 'V-' }}</span></dd>
            <dt>Tipo</dt>
            <dd>{{ $seller->typeLabel() }}</dd>
            <dt>Cliente vinculado</dt>
            <dd>
                @if ($seller->customer)
                    <a href="{{ route('sales.customers.show', $seller->customer) }}">{{ $seller->customer->code }} — {{ $seller->customer->name }}</a>
                @else
                    —
                @endif
            </dd>
            @if ($seller->isInternal())
                <dt>Salario base</dt>
                <dd class="tabular">{{ $seller->salary_amount !== null ? money($seller->salary_amount) : '—' }}</dd>
            @else
                <dt>Liquidación</dt>
                <dd class="muted">Margen real c/IVA − costo de devoluciones.</dd>
            @endif
            <dt>Comisión</dt>
            <dd>{{ $seller->commissionSummary() }}</dd>
            <dt>Teléfono</dt>
            <dd>{{ $seller->phone ?: '—' }}</dd>
            <dt>Email</dt>
            <dd>{{ $seller->email ?: '—' }}</dd>
            <dt>Notas</dt>
            <dd>{{ $seller->notes ?: '—' }}</dd>
        </dl>
    </section>

    <section class="card card-flush" aria-labelledby="seller-sales-title">
        <div class="card-header"><h2 id="seller-sales-title">Últimas ventas</h2></div>
        <x-table class="table-compact">
            <thead>
                <tr>
                    <th>Venta</th>
                    <th>Cliente</th>
                    <th class="num" title="Productos con IVA + envío cobrado">Total cobrado</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($seller->sales as $sale)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('sales.sales.show', $sale) }}">{{ $sale->number }}</a>
                            <span class="cell-sub">{{ $sale->sold_at->format('d/m/Y') }}</span>
                        </td>
                        <td>{{ $sale->customer?->name }}</td>
                        <td class="num"><x-money :value="$sale->total" /></td>
                    </tr>
                @empty
                    <x-empty :colspan="3" title="Sin ventas." />
                @endforelse
            </tbody>
        </x-table>
    </section>
</div>
@endsection
