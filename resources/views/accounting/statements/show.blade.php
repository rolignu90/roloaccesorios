@extends('layouts.app')

@section('title', 'Estado de cuenta')

@section('content')
@php
    $party = $statement['party'];
    $summary = $statement['summary'];
    $isSeller = ($party['type'] ?? '') === 'seller';
    $paymentLabels = config('sales.payment_methods', []);
@endphp
<x-page-header title="Estado de cuenta" :back="route('accounting.statements', ['from' => $from->toDateString(), 'to' => $to->toDateString()])" back-label="Estados de cuenta">
    <p class="page-header-sub">
        {{ $isSeller ? 'Vendedor' : 'Cliente' }}:
        <strong>{{ $party['code'] ?? '' }} — {{ $party['name'] ?? '' }}</strong>
        @if (!empty($party['phone']))
            · {{ $party['phone'] }}
        @endif
        · {{ $from->format('d/m/Y') }} – {{ $to->format('d/m/Y') }}
    </p>
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('accounting.statements', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Otro estado</a>
        <a class="btn btn-secondary" href="{{ route('accounting.dashboard', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Balances</a>
    </x-slot:actions>
</x-page-header>

<section class="card filter-card" aria-label="Período">
    @include('accounting._periods')
    <form method="GET" action="{{ $isSeller ? route('accounting.statements.seller', $party['id']) : route('accounting.statements.customer', $party['id']) }}" role="search" aria-label="Filtrar por fechas">
        <div class="filters">
            <x-field label="Desde" for="f-from"><input id="f-from" type="date" name="from" value="{{ $from->toDateString() }}"></x-field>
            <x-field label="Hasta" for="f-to"><input id="f-to" type="date" name="to" value="{{ $to->toDateString() }}"></x-field>
            <div class="filters-actions"><button class="btn" type="submit">Filtrar</button></div>
        </div>
    </form>
</section>

<div class="kpis">
    <x-kpi label="# Ventas" :value="(int) $summary['sales_count']" />
    <x-kpi label="Saldo en proceso" tone="warn" :value="money($summary['open_total'])" :hint="(int) $summary['open_count'].' pedidos'" />
    <x-kpi label="Entregado" tone="ok" :value="money($summary['delivered_total'])" :hint="(int) $summary['delivered_count'].' ventas'" />
    <x-kpi label="Devoluciones" :value="money($summary['returned_total'])" :hint="(int) $summary['returned_count'].' ventas'" />
    <x-kpi label="Actividad total" accent :value="money($summary['activity_total'])" hint="suma del período" />
</div>

<div class="card card-flush">
    <div class="card-header"><h2>Movimientos</h2><span class="muted">Montos = total cobrado (productos c/IVA + envío cobrado)</span></div>
    <x-table>
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Venta</th>
                <th>Estado</th>
                @if ($isSeller)
                    <th>Cliente</th>
                @else
                    <th>Vendedor</th>
                @endif
                <th>Courier</th>
                <th>Pago</th>
                <th class="num" title="Productos con IVA + envío cobrado.">Total cobrado</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($statement['lines'] as $line)
                <tr>
                    <td class="nowrap">{{ $line->sold_at?->format('d/m/Y') }}<span class="cell-sub">{{ $line->sold_at?->format('H:i') }}</span></td>
                    <td><a class="strong nowrap" href="{{ route('sales.sales.show', $line->id) }}">{{ $line->number }}</a></td>
                    <td><span class="badge {{ $line->status_badge }}">{{ $line->status_label }}</span></td>
                    <td>{{ $isSeller ? ($line->customer ?: '—') : ($line->seller ?: '—') }}</td>
                    <td>{{ $line->carrier ?: '—' }}</td>
                    <td>
                        @if ($line->payment_method && isset($paymentLabels[$line->payment_method]))
                            {{ $paymentLabels[$line->payment_method] }}
                        @elseif ($line->payment_method)
                            <span class="cell-sub">{{ $line->payment_method }}</span>
                        @else
                            —
                        @endif
                    </td>
                    <td class="num strong"><x-money :value="$line->total" /></td>
                </tr>
            @empty
                <x-empty :colspan="7" title="Sin ventas">No hay ventas en el período.</x-empty>
            @endforelse
        </tbody>
        @if ($statement['lines']->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="6">Total actividad</td>
                    <td class="num"><x-money :value="$summary['activity_total']" /></td>
                </tr>
            </tfoot>
        @endif
    </x-table>
</div>
@endsection
