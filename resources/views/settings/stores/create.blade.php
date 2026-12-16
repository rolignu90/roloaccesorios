@extends('layouts.app')

@section('title', 'Nueva tienda')

@section('content')
<x-page-header title="Nueva tienda" subtitle="Datos que salen en el ticket y vendedor que numera sus ventas." :back="route('settings.stores.index')" back-label="Tiendas" />

<div class="card" style="max-width:860px">
    <form method="POST" action="{{ route('settings.stores.store') }}">
        @csrf
        @include('settings.stores._form')
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('settings.stores.index') }}">Cancelar</a>
            <button class="btn" type="submit">Crear tienda</button>
        </div>
    </form>
</div>
@endsection
