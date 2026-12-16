@extends('layouts.app')

@section('title', $client->name)

@section('content')
<x-page-header :title="$client->name" :subtitle="$client->code.' · '.$client->commissionSummary()" :back="route('logistics.clients.index')" back-label="Clientes logísticos">
    <x-slot:actions>
        @can('logistics.create')
            <a class="btn" href="{{ route('logistics.shipments.create', ['client_id' => $client->id]) }}">Nuevo envío</a>
        @endcan
        @can('logistics.settlements')
            <a class="btn btn-secondary" href="{{ route('logistics.settlements.create', ['logistics_client_id' => $client->id]) }}">Liquidar</a>
        @endcan
        @can('logistics.clients')
            <a class="btn btn-secondary" href="{{ route('logistics.clients.edit', $client) }}">Editar</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<section class="card mb-4" aria-label="Datos de la empresa">
    <dl class="dl-stack">
        <div>
            <dt>Teléfono</dt>
            <dd class="tabular">{{ $client->phone ?: '—' }}</dd>
        </div>
        <div>
            <dt>Email</dt>
            <dd class="truncate" title="{{ $client->email }}">{{ $client->email ?: '—' }}</dd>
        </div>
        <div>
            <dt>Courier por defecto</dt>
            <dd>{{ $client->defaultShippingCarrier?->name ?? '—' }}</dd>
        </div>
        <div>
            <dt>Estado</dt>
            <dd><x-badge :tone="$client->is_active ? 'ok' : 'neutral'">{{ $client->is_active ? 'Activo' : 'Inactivo' }}</x-badge></dd>
        </div>
        @if ($client->notes)
            <div class="span-all">
                <dt>Notas</dt>
                <dd class="muted">{{ $client->notes }}</dd>
            </div>
        @endif
    </dl>
</section>

<div class="card card-flush">
    <div class="card-header"><h2>Últimos envíos</h2></div>
    <x-table>
        <thead>
            <tr>
                <th>Número</th>
                <th>Fecha</th>
                <th>Destinatario</th>
                <th class="num" title="Monto contra entrega que el courier cobra al destinatario">COD a cobrar</th>
                <th class="num" title="COD − comisión {{ courier_name() }} − flete − tu comisión">A devolver a la empresa</th>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($recentShipments as $shipment)
                <tr>
                    <td><a class="strong nowrap" href="{{ route('logistics.shipments.show', $shipment) }}">{{ $shipment->number }}</a></td>
                    <td class="nowrap">
                        @if ($shipment->shipped_at)
                            {{ $shipment->shipped_at->format('d/m/Y') }}<span class="cell-sub">{{ $shipment->shipped_at->format('H:i') }}</span>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td>{{ $shipment->recipient_name }}</td>
                    <td class="num"><x-money :value="$shipment->collect_amount" /></td>
                    <td class="num strong"><x-money :value="$shipment->payable_to_client" /></td>
                    <td><span class="badge {{ $shipment->statusBadgeClass() }}">{{ $shipment->statusLabel() }}</span></td>
                </tr>
            @empty
                <x-empty :colspan="6" title="Sin envíos">Esta empresa todavía no tiene envíos registrados.</x-empty>
            @endforelse
        </tbody>
    </x-table>
</div>
@endsection
