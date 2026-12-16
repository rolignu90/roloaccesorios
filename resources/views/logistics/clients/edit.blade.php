@extends('layouts.app')

@section('title', 'Editar '.$client->name)

@section('content')
<x-page-header :title="'Editar '.$client->name" :subtitle="$client->code" :back="route('logistics.clients.show', $client)" :back-label="$client->name" />

<div class="card">
    <form method="POST" action="{{ route('logistics.clients.update', $client) }}">
        @csrf
        @method('PUT')
        @include('logistics.clients._form', ['client' => $client, 'carriers' => $carriers])
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('logistics.clients.show', $client) }}">Cancelar</a>
            <button class="btn" type="submit">Guardar cambios</button>
        </div>
    </form>
</div>
@endsection
