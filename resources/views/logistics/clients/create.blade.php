@extends('layouts.app')

@section('title', 'Nueva empresa logística')

@section('content')
<x-page-header title="Nueva empresa logística" subtitle="Define su comisión; el flete y 2.5% {{ courier_name() }} salen del courier" :back="route('logistics.clients.index')" back-label="Clientes logísticos" />

<div class="card">
    <form method="POST" action="{{ route('logistics.clients.store') }}">
        @csrf
        @include('logistics.clients._form', ['client' => null, 'nextCode' => $nextCode, 'carriers' => $carriers])
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('logistics.clients.index') }}">Cancelar</a>
            <button class="btn" type="submit">Guardar</button>
        </div>
    </form>
</div>
@endsection
