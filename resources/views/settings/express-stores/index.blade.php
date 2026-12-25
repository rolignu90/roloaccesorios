@extends('layouts.app')

@section('title', 'Tiendas Express')

@section('content')
<x-page-header title="Tiendas Express" subtitle="Tiendas registradas en el conector de Express. Abre una para darle soporte.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('settings.express-invitations.index') }}">Invitaciones</a>
    </x-slot:actions>
</x-page-header>

@if ($error)
    <div class="card"><x-badge tone="danger">No se pudo consultar el conector</x-badge> {{ $error }}</div>
@endif

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>Tienda</th>
                <th>Dueño</th>
                <th>Express</th>
                <th class="num">Envíos</th>
                <th class="num">Apps</th>
                <th>Registrada</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($stores as $store)
                <tr>
                    <td>
                        <a href="{{ route('settings.express-stores.show', $store['id']) }}">{{ $store['nombre'] }}</a>
                        <span class="cell-sub mono">{{ $store['tienda'] }}</span>
                    </td>
                    <td>{{ $store['dueno']['nombre'] ?? '—' }} <span class="cell-sub">{{ $store['dueno']['usuario'] ?? '' }}</span></td>
                    <td>
                        @include('settings.express-stores.partials.express-badge', ['estado' => $store['express_estado']])
                        <span class="cell-sub">{{ $store['express_email'] ?: '' }}</span>
                    </td>
                    <td class="num">{{ $store['enviados'] }} <span class="cell-sub">de {{ $store['envios'] }}</span></td>
                    <td class="num">{{ $store['apps'] }}</td>
                    <td>{{ $store['creada'] ? \Illuminate\Support\Carbon::parse($store['creada'])->timezone(config('app.timezone'))->format('d/m/Y') : '—' }}</td>
                    <td class="actions-cell"><a class="btn btn-sm btn-secondary" href="{{ route('settings.express-stores.show', $store['id']) }}">Ver</a></td>
                </tr>
            @empty
                <x-empty :colspan="7" title="Aún no hay tiendas">Cuando una tienda use su invitación aparecerá aquí.</x-empty>
            @endforelse
        </tbody>
    </x-table>
</div>
@endsection
