@extends('layouts.app')

@section('title', 'Nuevo combo')

@section('content')
<x-page-header title="Nuevo combo" subtitle="Define productos, cantidades y el precio final del paquete (c/IVA)." :back="route('inventory.combos.index')" backLabel="Combos" />

<div class="card">
    <form method="POST" action="{{ route('inventory.combos.store') }}">
        @csrf
        @include('inventory.combos._form')
        <div class="actions">
            <button class="btn" type="submit">Guardar combo</button>
            <a class="btn btn-ghost" href="{{ route('inventory.combos.index') }}">Cancelar</a>
        </div>
    </form>
</div>
@endsection
