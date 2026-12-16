@extends('layouts.app')

@section('title', 'Editar '.$store->name)

@section('content')
<x-page-header :title="$store->name" subtitle="Datos que salen en el ticket y vendedor que numera sus ventas." :back="route('settings.stores.index')" back-label="Tiendas" />

<div class="card" style="max-width:860px">
    <form method="POST" action="{{ route('settings.stores.update', $store) }}">
        @csrf
        @method('PUT')
        @include('settings.stores._form')
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('settings.stores.index') }}">Cancelar</a>
            <button class="btn" type="submit">Guardar cambios</button>
        </div>
    </form>
</div>
@endsection
