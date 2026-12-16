@extends('layouts.app')

@section('title', isset($sourceProduct) ? 'Duplicar producto' : 'Nuevo producto')

@section('content')
<x-page-header
    :title="isset($sourceProduct) ? 'Duplicar producto' : 'Nuevo producto'"
    :subtitle="isset($sourceProduct) ? 'Basado en '.$sourceProduct->code.' — '.$sourceProduct->name.'. El stock no se copia.' : 'Precios con IVA en USD. El stock se carga después con una entrada de stock.'"
    :back="route('inventory.products.index')"
    backLabel="Productos"
/>

<div class="card">
    <form method="POST" action="{{ route('inventory.products.store') }}">
        @csrf
        @include('inventory.products._form')
        <div class="actions">
            <button class="btn" type="submit">{{ isset($sourceProduct) ? 'Guardar copia' : 'Guardar' }}</button>
            <a class="btn btn-ghost" href="{{ route('inventory.products.index') }}">Cancelar</a>
        </div>
    </form>
</div>
@endsection
