@extends('layouts.app')

@section('title', 'Roles')

@section('content')
@php $labels = collect($groups)->collapse(); @endphp
<x-page-header title="Roles y permisos" subtitle="Marca qué puede hacer cada rol. Los cambios aplican de inmediato a todos sus usuarios.">
    <x-slot:actions>
        <a class="btn" href="{{ route('settings.roles.create') }}">Nuevo rol</a>
    </x-slot:actions>
</x-page-header>

<div class="grid-auto">
    @foreach ($roles as $role)
        <section class="card card-flush" aria-labelledby="role-title-{{ $role->id }}">
            <div class="card-header">
                <div>
                    <h2 id="role-title-{{ $role->id }}">{{ $role->name }}</h2>
                    @if ($role->description)<span class="muted">{{ $role->description }}</span>@endif
                </div>
                <span class="muted small nowrap">{{ $role->users_count }} usuario(s)</span>
            </div>
            <div class="card-body">
                @if ($role->is_admin)
                    <x-badge tone="ok">Acceso total</x-badge>
                @else
                    <span class="eyebrow">Permisos</span>
                    <ul class="m-0 small stack-sm">
                        @forelse ($role->permissions ?? [] as $permission)
                            <li>{{ $labels[$permission] ?? $permission }}</li>
                        @empty
                            <li class="muted">Sin permisos</li>
                        @endforelse
                    </ul>
                @endif
            </div>
            @unless ($role->is_admin)
                <div class="card-footer actions m-0">
                    <a class="btn btn-sm btn-secondary" href="{{ route('settings.roles.edit', $role) }}">Editar permisos</a>
                    @if ($role->users_count === 0)
                        <form method="POST" action="{{ route('settings.roles.destroy', $role) }}" onsubmit="return confirm('¿Eliminar este rol?')">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-danger-outline" type="submit">Eliminar</button>
                        </form>
                    @endif
                </div>
            @endunless
        </section>
    @endforeach
</div>
@endsection
