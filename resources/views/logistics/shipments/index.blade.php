@extends('layouts.app')

@section('title', 'Envíos terceros')

@section('content')
@php
    $hasFilters = collect(request()->only(['q', 'client_id', 'status', 'settled', 'pending_sync']))->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
@endphp

<x-page-header title="Envíos a terceros" subtitle="Sin inventario ROLO · a devolver = COD − {{ courier_name() }} − flete − tu comisión">
    <x-slot:actions>
        @can('logistics.create')
            <form method="POST" action="{{ route('logistics.shipments.sync-sistrack-status') }}">
                @csrf
                <button class="btn btn-secondary" type="submit">Sync pendientes {{ courier_name() }}</button>
            </form>
            <a class="btn" href="{{ route('logistics.shipments.create') }}">Nuevo envío</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<form class="card filter-card" method="GET" action="{{ route('logistics.shipments.index') }}" role="search" aria-label="Filtrar envíos">
    <div class="filters">
        <x-field label="Buscar" for="f-q" class="filter-wide">
            <input id="f-q" type="text" name="q" value="{{ request('q') }}" placeholder="Número, destinatario, teléfono…">
        </x-field>
        <x-field label="Empresa" for="f-client">
            <select id="f-client" name="client_id">
                <option value="">Todas las empresas</option>
                @foreach ($clients as $client)
                    <option value="{{ $client->id }}" @selected((string) request('client_id') === (string) $client->id)>
                        {{ $client->code }} — {{ $client->name }}
                    </option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Estado" for="f-status">
            <select id="f-status" name="status">
                <option value="">Todos los estados</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Liquidado" for="f-settled">
            <select id="f-settled" name="settled" data-no-search>
                <option value="">Liquidado: todos</option>
                <option value="1" @selected(request('settled') === '1')>Liquidados</option>
                <option value="0" @selected(request('settled') === '0')>Sin liquidar</option>
            </select>
        </x-field>
        <div class="filters-actions">
            <label class="check">
                <input type="checkbox" name="pending_sync" value="1" @checked(request()->boolean('pending_sync'))>
                Solo sync pendiente
            </label>
            <button class="btn" type="submit">Filtrar</button>
            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('logistics.shipments.index') }}">Limpiar</a>
            @endif
        </div>
    </div>
</form>

<div class="card card-flush">
    <form method="POST" action="{{ route('logistics.shipments.send-sistrack') }}" id="bulk-sistrack">
        @csrf
        @php
            $canCreate = auth()->user()->can('logistics.create');
            $canSeeSettlements = auth()->user()->can('logistics.settlements');
        @endphp
        <div class="card-header">
            <div>
                <h2>Listado</h2>
                @if ($canCreate)
                    <span class="muted">Marca envíos pendientes para mandarlos juntos a {{ courier_name() }}</span>
                @endif
            </div>
            @if ($canCreate)
                <div class="actions">
                    <button class="btn btn-sm btn-secondary" type="submit">Enviar seleccionados a {{ courier_name() }}</button>
                </div>
            @endif
        </div>
        <x-table>
            <thead>
                <tr>
                    <th><span class="sr-only">Seleccionar</span></th>
                    <th>Número</th>
                    <th>Empresa</th>
                    <th>Destinatario</th>
                    <th class="num" title="Monto contra entrega que el courier cobra al destinatario">COD a cobrar</th>
                    <th class="num" title="COD − comisión {{ courier_name() }} − flete − tu comisión">A devolver a la empresa</th>
                    <th>Estado</th>
                    <th class="text-center">Liquidado</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($shipments as $shipment)
                    <tr>
                        <td>
                            @if ($canCreate && $shipment->canSendToSistrack())
                                <input type="checkbox" name="ids[]" value="{{ $shipment->id }}" aria-label="Seleccionar {{ $shipment->number }}">
                            @elseif ($shipment->isSistrackSent())
                                <input type="checkbox" disabled title="Ya enviado a {{ $shipment->sentCourierName() }}" aria-label="Ya enviado a {{ $shipment->sentCourierName() }}">
                            @endif
                        </td>
                        <td>
                            <a class="strong nowrap" href="{{ route('logistics.shipments.show', $shipment) }}">{{ $shipment->number }}</a>
                            @if ($canCreate)
                                <span class="cell-sub">
                                    <a href="{{ route('logistics.shipments.duplicate', $shipment) }}">Duplicar</a>
                                </span>
                            @endif
                        </td>
                        <td>{{ $shipment->client?->name }}</td>
                        <td>
                            <span class="cell-title">{{ $shipment->recipient_name }}</span>
                            @if ($shipment->recipient_phone)
                                <span class="cell-sub tabular">{{ $shipment->recipient_phone }}</span>
                            @endif
                        </td>
                        <td class="num"><x-money :value="$shipment->collect_amount" /></td>
                        <td class="num strong"><x-money :value="$shipment->payable_to_client" /></td>
                        <td>
                            <span class="badge {{ $shipment->statusBadgeClass() }}">{{ $shipment->statusLabel() }}</span>
                            <span class="cell-sub">
                                @if ($shipment->isSistrackSent())
                                    {{ $shipment->sentCourierName() }} ✓
                                    @if ($shipment->customerTrackingCode())
                                        · <strong class="tabular" title="Tracking para el cliente">{{ $shipment->customerTrackingCode() }}</strong>
                                    @endif
                                    @if ($shipment->hasCourierLabel())
                                        · <a href="{{ route('logistics.shipments.sistrack-label', $shipment) }}" target="_blank" rel="noopener">Etiqueta</a>
                                    @endif
                                @elseif ($shipment->sistrack_status === 'failed')
                                    <span class="text-danger">{{ courier_name() }}: falló</span>
                                @elseif (! $shipment->isVoided())
                                    {{ courier_name() }}: pendiente
                                @endif
                            </span>
                        </td>
                        <td class="text-center">
                            @php $settlement = $shipment->activeSettlement(); @endphp
                            @if ($settlement)
                                <x-badge tone="ok" title="Liquidado en {{ $settlement->number }}">✓ Sí</x-badge>
                                <span class="cell-sub">
                                    @if ($canSeeSettlements)
                                        <a href="{{ route('logistics.settlements.show', $settlement) }}">{{ $settlement->number }}</a>
                                    @else
                                        {{ $settlement->number }}
                                    @endif
                                </span>
                            @elseif ($shipment->isVoided())
                                <span class="muted">—</span>
                            @else
                                <span class="muted">No</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty :colspan="8" title="Sin envíos">Prueba con otros filtros o crea un envío nuevo.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </form>
    <div class="card-footer">{{ $shipments->links() }}</div>
</div>
@endsection
