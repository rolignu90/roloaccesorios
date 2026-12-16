@extends('layouts.app')

@section('title', 'Nuevo usuario')

@section('content')
<x-page-header title="Nuevo usuario" subtitle="Cada persona entra con su propio usuario. Sin contraseña se genera una temporal." :back="route('settings.users.index')" back-label="Usuarios" />

<div class="card" style="max-width:860px">
    <form method="POST" action="{{ route('settings.users.store') }}">
        @csrf
        @include('settings.users._form')
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('settings.users.index') }}">Cancelar</a>
            <button class="btn" type="submit">Crear usuario</button>
        </div>
    </form>
</div>
@endsection
