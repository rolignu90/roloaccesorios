@extends('layouts.app')

@section('title', 'Liquidaciones logísticas')

@section('content')
<x-page-header title="Liquidaciones a empresas" subtitle="Pagas el neto: COD − {{ courier_name() }} − flete − tu comisión">
    <x-slot:actions>
        <a class="btn" href="{{ route('logistics.settlements.create') }}">Nueva liquidación</a>
    </x-slot:actions>
</x-page-header>

<form class="card filter-card" method="GET" action="{{ route('logistics.settlements.index') }}" role="search" aria-label="Filtrar liquidaciones">
    <div class="filters">
        <x-field label="Empresa" for="f-client" class="filter-wide">
            <select id="f-client" name="client_id">
                <option value="">Todas las empresas</option>
                @foreach ($clients as $client)
                    <option value="{{ $client->id }}" @selected((string) request('client_id') === (string) $client->id)>
                        {{ $client->code }} — {{ $client->name }}
                    </option>
                @endforeach
            </select>
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Filtrar</button>
            @if (filled(request('client_id')))
                <a class="btn btn-ghost" href="{{ route('logistics.settlements.index') }}">Limpiar</a>
            @endif
        </div>
    </div>
</form>

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>Número</th>
                <th>Empresa</th>
                <th>Período</th>
                <th class="num">Entregados</th>
                <th class="num" title="COD cobrado de los envíos entregados">COD entregados</th>
                <th class="num" title="COD − comisión {{ courier_name() }} − flete − tu comisión − flete de devoluciones. Si es negativo, la empresa te debe. En liquidaciones anuladas no se pagó.">Neto a la empresa</th>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($settlements as $settlement)
                <tr @class(['row-muted' => $settlement->isVoided()])>
                    <td><a class="strong nowrap" href="{{ route('logistics.settlements.show', $settlement) }}">{{ $settlement->number }}</a></td>
                    <td>{{ $settlement->client?->name }}</td>
                    <td>
                        <span class="cell-title">{{ $settlement->periodLabel() }}</span>
                        <span class="cell-sub tabular">{{ $settlement->period_from->format('d/m/Y') }} – {{ $settlement->period_to->format('d/m/Y') }}</span>
                    </td>
                    <td class="num">{{ $settlement->shipments_count }}</td>
                    <td class="num"><x-money :value="$settlement->collect_total" /></td>
                    <td class="num strong">
                        @if ((float) $settlement->amount_due < 0)
                            <span class="text-danger">Te deben {{ money(abs((float) $settlement->amount_due)) }}</span>
                        @else
                            <x-money :value="$settlement->amount_due" />
                        @endif
                    </td>
                    <td>
                        <x-badge :tone="$settlement->isVoided() ? 'neutral' : 'ok'">{{ $settlement->isVoided() ? 'Anulada' : 'Pagada' }}</x-badge>
                    </td>
                </tr>
            @empty
                <x-empty :colspan="7" title="Sin liquidaciones">Crea una nueva liquidación para pagar a una empresa.</x-empty>
            @endforelse
        </tbody>
    </x-table>
    <div class="card-footer">{{ $settlements->links() }}</div>
</div>
@endsection
