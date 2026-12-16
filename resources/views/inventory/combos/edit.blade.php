@extends('layouts.app')

@section('title', 'Editar combo')

@section('content')
<x-page-header title="Editar combo" :subtitle="$combo->code.' — '.$combo->name" :back="route('inventory.combos.show', $combo)" backLabel="Ver combo" />

@if (session('success'))
    <x-alert tone="ok">{{ session('success') }}</x-alert>
@endif

<div class="card">
    <form method="POST" action="{{ route('inventory.combos.update', $combo) }}">
        @csrf
        @method('PUT')
        @include('inventory.combos._form', ['combo' => $combo, 'products' => $products])
        <div class="actions">
            <button class="btn" type="submit">Guardar cambios</button>
            <a class="btn btn-ghost" href="{{ route('inventory.combos.show', $combo) }}">Cancelar</a>
        </div>
    </form>
</div>
@endsection
