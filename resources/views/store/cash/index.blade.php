@extends('layouts.app')

@section('title', 'Caja')

@section('content')
<x-page-header title="Caja">
    <p class="page-header-sub">
        Apertura, movimientos y corte por tienda.
        @if ($deviceStore) Este equipo: <strong>{{ $deviceStore->name }}</strong> · <a href="{{ route('store.select', ['redirect' => 'cash']) }}">cambiar</a>@endif
    </p>
    <x-slot:actions>
        <a class="btn" href="{{ route('store.pos') }}">Punto de venta</a>
    </x-slot:actions>
</x-page-header>

@if ($panels->isEmpty())
    <div class="card mb-4">
        <x-empty title="No hay tiendas activas">
            <a class="btn mt-3" href="{{ route('settings.stores.create') }}">Crear tienda</a>
        </x-empty>
    </div>
@endif

<div class="grid-auto mb-6">
    @foreach ($panels as $panel)
        @php($store = $panel['store'])
        @php($current = $panel['session'])
        <section class="card m-0" aria-labelledby="cash-store-{{ $store->id }}">
            <div class="card-header">
                <h2 id="cash-store-{{ $store->id }}">{{ $store->name }}</h2>
                @if ($current)
                    <x-badge tone="ok">Abierta</x-badge>
                @else
                    <x-badge tone="neutral">Cerrada</x-badge>
                @endif
            </div>

            @if ($current)
                <p class="muted small mb-3">
                    <span class="mono">{{ $current->number }}</span> · desde {{ $current->opened_at->format('d/m/Y H:i') }}{{ $current->opened_by ? ' · '.$current->opened_by : '' }}
                    @if ($current->cashier)<br>Cajero: <strong>{{ $current->cashier->name }}</strong>@endif
                </p>
                <dl class="summary">
                    <div><dt>Fondo inicial</dt><dd><x-money :value="$current->opening_amount" /></dd></div>
                    <div><dt title="Todas las formas de pago">Ventas ({{ $panel['summary']['sales_count'] }})</dt><dd><x-money :value="$panel['summary']['sales_total']" /></dd></div>
                    <div><dt>En efectivo</dt><dd><x-money :value="$panel['summary']['by_method']['cash']" /></dd></div>
                    <div class="summary-total"><dt title="Fondo inicial + ventas en efectivo + entradas − salidas">Efectivo esperado</dt><dd><x-money :value="$panel['summary']['expected_cash']" /></dd></div>
                </dl>
                <a class="btn btn-secondary w-full mt-4" href="{{ route('store.cash.show', $current) }}">Ver caja / hacer corte</a>
            @else
                <form method="POST" action="{{ route('store.cash.open') }}">
                    @csrf
                    <input type="hidden" name="store_id" value="{{ $store->id }}">
                    <div class="grid-2">
                        <x-field label="Fondo inicial" for="opening-{{ $store->id }}" required class="mb-0">
                            <input id="opening-{{ $store->id }}" type="number" step="0.01" min="0" name="opening_amount" value="0.00" required>
                        </x-field>
                        <x-field label="Cajero" for="cashier-{{ $store->id }}" class="mb-0">
                            <select id="cashier-{{ $store->id }}" name="cashier_id">
                                <option value="">— Sin cajero —</option>
                                @foreach ($sellers as $seller)
                                    <option value="{{ $seller->id }}" @selected(auth()->user()->seller_id === $seller->id)>{{ $seller->name }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <button class="btn w-full mt-4" type="submit">Abrir caja</button>
                </form>
            @endif
        </section>
    @endforeach
</div>

<div class="card card-flush">
    <div class="card-header">
        <h2>Historial de cortes</h2>
        @if ($allStores->count() > 1)
            <form method="GET" action="{{ route('store.cash.index') }}" class="actions" role="search" aria-label="Filtrar cortes por tienda">
                <label for="cash-history-store" class="sr-only">Tienda</label>
                <select id="cash-history-store" class="w-auto" name="store_id" data-no-search onchange="this.form.submit()">
                    <option value="">Todas las tiendas</option>
                    @foreach ($allStores as $s)
                        <option value="{{ $s->id }}" @selected((string) request('store_id') === (string) $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Caja</th>
                <th>Tienda</th>
                <th>Apertura</th>
                <th>Cierre</th>
                <th class="num" title="Número de ventas · total cobrado en todas las formas de pago">Ventas</th>
                <th class="num" title="Fondo inicial + ventas en efectivo + entradas − salidas">Efectivo esperado</th>
                <th class="num" title="Efectivo contado en la gaveta al cerrar">Contado</th>
                <th class="num" title="Contado − esperado">Diferencia</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($sessions as $s)
                @php($diff = (float) $s->difference)
                <tr>
                    <td>
                        <span class="cell-title mono">{{ $s->number }}</span>
                        @if ($s->isOpen())<x-badge tone="ok">Abierta</x-badge>@endif
                    </td>
                    <td>{{ $s->store?->name ?? '—' }}</td>
                    <td class="nowrap">{{ $s->opened_at->format('d/m/Y') }}<span class="cell-sub">{{ $s->opened_at->format('H:i') }} · {{ $s->opened_by }}</span></td>
                    <td class="nowrap">
                        @if ($s->closed_at)
                            {{ $s->closed_at->format('d/m/Y') }}<span class="cell-sub">{{ $s->closed_at->format('H:i') }} · {{ $s->closed_by }}</span>
                        @else
                            —<span class="cell-sub">{{ $s->closed_by }}</span>
                        @endif
                    </td>
                    <td class="num">
                        @if ($s->isOpen())
                            —
                        @else
                            <x-money :value="$s->sales_total" /><span class="cell-sub">{{ $s->sales_count }} ventas</span>
                        @endif
                    </td>
                    <td class="num">@if ($s->isOpen()) — @else <x-money :value="$s->expected_cash" /> @endif</td>
                    <td class="num">@if ($s->isOpen()) — @else <x-money :value="$s->counted_cash" /> @endif</td>
                    <td class="num">
                        @if ($s->isOpen())
                            —
                        @elseif (abs($diff) < 0.01)
                            <x-badge tone="ok">Cuadrada</x-badge>
                        @else
                            <x-badge :tone="$diff > 0 ? 'warn' : 'danger'">{{ $diff > 0 ? 'Sobrante +' : 'Faltante −' }}{{ money(abs($diff)) }}</x-badge>
                        @endif
                    </td>
                    <td class="actions-cell"><a class="btn btn-sm btn-secondary" href="{{ route('store.cash.show', $s) }}">Ver</a></td>
                </tr>
            @empty
                <x-empty :colspan="9" title="Todavía no hay cajas registradas" />
            @endforelse
        </tbody>
    </x-table>
    @if ($sessions->hasPages())
        <div class="card-footer m-0">{{ $sessions->links() }}</div>
    @endif
</div>
@endsection
