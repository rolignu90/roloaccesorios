@extends('layouts.app')

@section('title', 'Usuarios')

@section('content')
<x-page-header title="Usuarios" subtitle="Cada persona entra con su usuario. El rol define qué puede ver y hacer; el vendedor vinculado se usa como cajero y vendedor por defecto.">
    <x-slot:actions>
        <a class="btn" href="{{ route('settings.users.create') }}">Nuevo usuario</a>
    </x-slot:actions>
</x-page-header>

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>Nombre</th>
                <th>Rol</th>
                <th>Vendedor</th>
                <th>Tiendas</th>
                <th title="PIN para cambiar de cajero en el punto de venta">PIN caja</th>
                <th>Último acceso</th>
                <th>Estado</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($users as $u)
                <tr @class(['row-muted' => ! $u->is_active])>
                    <td>
                        <span class="cell-title">{{ $u->name }}</span>
                        <span class="cell-sub mono">{{ $u->username }}</span>
                    </td>
                    <td>{{ $u->role?->name ?? '—' }}</td>
                    <td>{{ $u->seller ? $u->seller->name.' ('.$u->seller->sale_prefix.')' : '—' }}</td>
                    <td>{{ $u->stores->pluck('name')->join(', ') ?: ($u->hasPermission('cash.view_all') ? 'Todas' : '—') }}</td>
                    <td>{{ $u->pos_pin ? 'Sí' : 'No' }}</td>
                    <td class="nowrap">
                        @if ($u->last_login_at)
                            {{ $u->last_login_at->format('d/m/Y') }}
                            <span class="cell-sub">{{ $u->last_login_at->format('H:i') }}</span>
                        @else
                            <span class="muted">Nunca</span>
                        @endif
                    </td>
                    <td>
                        <div class="cluster">
                            @if ($u->is_active)
                                <x-badge tone="ok">Activo</x-badge>
                            @else
                                <x-badge tone="neutral">Inactivo</x-badge>
                            @endif
                            @if ($u->must_change_password)<x-badge tone="warn">Debe cambiar contraseña</x-badge>@endif
                        </div>
                    </td>
                    <td class="actions-cell"><a class="btn btn-sm btn-secondary" href="{{ route('settings.users.edit', $u) }}">Editar</a></td>
                </tr>
            @empty
                <x-empty :colspan="8" title="Aún no hay usuarios" />
            @endforelse
        </tbody>
    </x-table>
</div>
@endsection
