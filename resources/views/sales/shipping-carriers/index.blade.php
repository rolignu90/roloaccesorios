@extends('layouts.app')

@section('title', 'Empresas de envío')

@section('content')
<x-page-header title="Empresas de envío" subtitle="Costo de envío y comisión COD (fijo o % del total c/IVA)">
    <x-slot:actions>
        <a class="btn" href="{{ route('sales.shipping-carriers.create') }}">Nueva empresa</a>
    </x-slot:actions>
</x-page-header>

<form class="card filter-card" method="GET" action="{{ route('sales.shipping-carriers.index') }}" role="search" aria-label="Buscar empresas de envío">
    <div class="filters">
        <x-field label="Buscar" for="f-q" class="filter-wide">
            <input id="f-q" type="search" name="q" value="{{ request('q') }}" placeholder="Nombre o código">
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Buscar</button>
            @if (request('q'))
                <a class="btn btn-ghost" href="{{ route('sales.shipping-carriers.index') }}">Limpiar</a>
            @endif
        </div>
    </div>
</form>

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>Empresa</th>
                <th class="num" title="Lo que te cobra la empresa por cada envío (tu costo)">Costo envío</th>
                <th class="num" title="Comisión por cobrar efectivo contra entrega">Comisión COD</th>
                <th>Sistrack</th>
                <th>Estado</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($carriers as $carrier)
                <tr @class(['row-muted' => ! $carrier->is_active])>
                    <td>
                        <span class="cell-title">{{ $carrier->name }}</span>
                        <span class="cell-sub mono">{{ $carrier->code ?: '—' }}</span>
                    </td>
                    <td class="num"><x-money :value="$carrier->shipping_cost" /></td>
                    <td class="num">
                        @if ($carrier->commission_type === 'percent')
                            {{ rtrim(rtrim(number_format((float) $carrier->commission_value, 4, '.', ''), '0'), '.') }}%
                            <span class="cell-sub">del total c/IVA</span>
                        @else
                            <x-money :value="$carrier->commission_value" />
                            <span class="cell-sub">fijo</span>
                        @endif
                    </td>
                    <td>
                        <x-badge :tone="$carrier->supportsSistrack() ? 'ok' : ($carrier->sistrack_enabled ? 'warn' : 'neutral')">
                            {{ $carrier->sistrack_enabled ? ($carrier->supportsSistrack() ? 'Sí' : 'Incompleto') : 'No' }}
                        </x-badge>
                    </td>
                    <td>
                        <x-badge :tone="$carrier->is_active ? 'ok' : 'neutral'">{{ $carrier->is_active ? 'Activa' : 'Inactiva' }}</x-badge>
                    </td>
                    <td class="actions-cell">
                        <a class="btn btn-sm btn-secondary" href="{{ route('sales.shipping-carriers.edit', $carrier) }}">Editar</a>
                    </td>
                </tr>
            @empty
                <x-empty :colspan="6" title="Aún no hay empresas de envío." />
            @endforelse
        </tbody>
    </x-table>
    @if ($carriers->hasPages())
        <div class="card-footer m-0">{{ $carriers->links() }}</div>
    @endif
</div>
@endsection
