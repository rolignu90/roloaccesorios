@extends('layouts.app')

@section('title', 'Editar '.$user->name)

@section('content')
<x-page-header :title="$user->name" :subtitle="'Último acceso: '.($user->last_login_at?->format('d/m/Y H:i') ?? 'nunca')" :back="route('settings.users.index')" back-label="Usuarios" />

<div class="card" style="max-width:860px">
    <form method="POST" action="{{ route('settings.users.update', $user) }}">
        @csrf
        @method('PUT')
        @include('settings.users._form')
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('settings.users.index') }}">Cancelar</a>
            <button class="btn" type="submit">Guardar cambios</button>
        </div>
    </form>
</div>
@endsection
