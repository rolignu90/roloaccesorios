@extends('layouts.app')

@section('title', $role->exists ? 'Editar '.$role->name : 'Nuevo rol')

@section('content')
@php $selected = old('permissions', $role->permissions ?? []); @endphp
<x-page-header :title="$role->exists ? $role->name : 'Nuevo rol'" subtitle="Marca los permisos del rol. “Todos” activa o desactiva el grupo completo." :back="route('settings.roles.index')" back-label="Roles" />

<form method="POST" action="{{ $role->exists ? route('settings.roles.update', $role) : route('settings.roles.store') }}">
    @csrf
    @if ($role->exists) @method('PUT') @endif

    <div class="card mb-4">
        <div class="grid-2">
            <x-field label="Nombre" for="name" required class="mb-0">
                <input id="name" type="text" name="name" value="{{ old('name', $role->name) }}" maxlength="80" required>
            </x-field>
            <x-field label="Descripción" for="description" class="mb-0">
                <input id="description" type="text" name="description" value="{{ old('description', $role->description) }}" maxlength="255">
            </x-field>
        </div>
    </div>

    <div class="grid-auto mb-4">
        @foreach ($groups as $group => $permissions)
            <section class="card m-0" aria-label="{{ $group }}">
                <div class="between mb-3">
                    <h2 class="h3 m-0">{{ $group }}</h2>
                    <button type="button" class="btn-link small" data-toggle-group>Todos</button>
                </div>
                <div class="stack-sm">
                    @foreach ($permissions as $key => $label)
                        <div>
                            <label class="check">
                                <input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key, $selected, true))>
                                <span>{{ $label }}</span>
                            </label>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>

    <div class="form-actions">
        <a class="btn btn-ghost" href="{{ route('settings.roles.index') }}">Cancelar</a>
        <button class="btn" type="submit">{{ $role->exists ? 'Guardar permisos' : 'Crear rol' }}</button>
    </div>
</form>

<script>
document.querySelectorAll('[data-toggle-group]').forEach((btn) => {
    btn.addEventListener('click', () => {
        const boxes = btn.closest('.card').querySelectorAll('input[type=checkbox]');
        const allOn = [...boxes].every((b) => b.checked);
        boxes.forEach((b) => { b.checked = !allOn; });
    });
});
</script>
@endsection
