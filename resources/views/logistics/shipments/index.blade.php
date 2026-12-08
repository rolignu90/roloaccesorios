@extends('layouts.app')

@section('title', 'Envíos terceros')

@section('content')
<div class="topbar">
    <div>
        <h1>Envíos a terceros</h1>
        <p class="muted">Sin inventario ROLO · COD − {{ courier_name() }} − flete − tu comisión</p>
    </div>
    @can('logistics.create')
        <div class="actions">
            <form method="POST" action="{{ route('logistics.shipments.sync-sistrack-status') }}" style="display:inline">
                @csrf
                <button class="btn btn-secondary" type="submit">Sync pendientes {{ courier_name() }}</button>
            </form>
            <a class="btn" href="{{ route('logistics.shipments.create') }}">Nuevo envío</a>
        </div>
    @endcan
</div>

<div class="card" style="margin-bottom:1rem">
    <form class="search" method="GET" action="{{ route('logistics.shipments.index') }}" style="flex-wrap:wrap">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Número, destinatario, teléfono…">
        <select name="client_id">
            <option value="">Todas las empresas</option>
            @foreach ($clients as $client)
                <option value="{{ $client->id }}" @selected((string) request('client_id') === (string) $client->id)>
                    {{ $client->code }} — {{ $client->name }}
                </option>
            @endforeach
        </select>
        <select name="status">
            <option value="">Todos los estados</option>
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="settled" data-no-search>
            <option value="">Liquidado: todos</option>
            <option value="1" @selected(request('settled') === '1')>Liquidados</option>
            <option value="0" @selected(request('settled') === '0')>Sin liquidar</option>
        </select>
        <label style="display:flex;align-items:center;gap:.35rem;font-size:.9rem">
            <input type="checkbox" name="pending_sync" value="1" @checked(request()->boolean('pending_sync'))>
            Solo sync pendiente
        </label>
        <button class="btn" type="submit">Filtrar</button>
    </form>
</div>

<div class="card">
    <form method="POST" action="{{ route('logistics.shipments.send-sistrack') }}" id="bulk-sistrack">
        @csrf
        @php
            $canCreate = auth()->user()->can('logistics.create');
            $canSeeSettlements = auth()->user()->can('logistics.settlements');
        @endphp
        <div class="actions" style="margin-bottom:.75rem;flex-wrap:wrap;align-items:center">
            @if ($canCreate)
                <button class="btn btn-secondary" type="submit">Enviar seleccionados a {{ courier_name() }}</button>
            @endif
        </div>
        <table>
            <thead>
                <tr>
                    <th style="width:2rem"></th>
                    <th>Número</th>
                    <th>Empresa</th>
                    <th>Destinatario</th>
                    <th>COD</th>
                    <th>A pagarles</th>
                    <th>Estado</th>
                    <th style="text-align:center">Liquidado</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($shipments as $shipment)
                    <tr>
                        <td>
                            @if ($canCreate && $shipment->canSendToSistrack())
                                <input type="checkbox" name="ids[]" value="{{ $shipment->id }}">
                            @elseif ($shipment->isSistrackSent())
                                <input type="checkbox" disabled title="Ya enviado a {{ $shipment->sentCourierName() }}" aria-label="Ya enviado a {{ $shipment->sentCourierName() }}">
                            @endif
                        </td>
                        <td><a href="{{ route('logistics.shipments.show', $shipment) }}">{{ $shipment->number }}</a></td>
                        <td>{{ $shipment->client?->name }}</td>
                        <td>
                            {{ $shipment->recipient_name }}
                            @if ($shipment->recipient_phone)
                                <div class="muted" style="font-size:.82rem">{{ $shipment->recipient_phone }}</div>
                            @endif
                        </td>
                        <td>{{ money($shipment->collect_amount) }}</td>
                        <td>{{ money($shipment->payable_to_client) }}</td>
                        <td>
                            <span class="badge {{ $shipment->statusBadgeClass() }}">{{ $shipment->statusLabel() }}</span>
                            <div style="font-size:.78rem;margin-top:.25rem">
                                @if ($shipment->isSistrackSent())
                                    <span class="muted">{{ $shipment->sentCourierName() }} ✓</span>
                                    @if ($shipment->customerTrackingCode())
                                        · <strong title="Tracking para el cliente">{{ $shipment->customerTrackingCode() }}</strong>
                                    @endif
                                    @if ($shipment->hasCourierLabel())
                                        · <a href="{{ route('logistics.shipments.sistrack-label', $shipment) }}" target="_blank" rel="noopener">Etiqueta</a>
                                    @endif
                                @elseif ($shipment->sistrack_status === 'failed')
                                    <span style="color:#991b1b">{{ courier_name() }}: falló</span>
                                @elseif (! $shipment->isVoided())
                                    <span class="muted">{{ courier_name() }}: pendiente</span>
                                @endif
                            </div>
                        </td>
                        <td style="text-align:center">
                            @php $settlement = $shipment->activeSettlement(); @endphp
                            @if ($settlement)
                                <span class="badge badge-ok" title="Liquidado en {{ $settlement->number }}">✓ Sí</span>
                                <div style="font-size:.78rem;margin-top:.25rem">
                                    @if ($canSeeSettlements)
                                        <a href="{{ route('logistics.settlements.show', $settlement) }}">{{ $settlement->number }}</a>
                                    @else
                                        <span class="muted">{{ $settlement->number }}</span>
                                    @endif
                                </div>
                            @elseif ($shipment->isVoided())
                                <span class="muted">—</span>
                            @else
                                <span class="muted">No</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="muted">Sin envíos.</td></tr>
                @endforelse
            </tbody>
        </table>
    </form>
    {{ $shipments->links() }}
</div>
@endsection
