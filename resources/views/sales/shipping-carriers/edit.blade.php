@extends('layouts.app')

@section('title', 'Editar empresa de envío')

@section('content')
<x-page-header title="Editar empresa de envío" :subtitle="$carrier->name" :back="route('sales.shipping-carriers.index')" backLabel="Empresas de envío" />

<div class="card">
    <form method="POST" action="{{ route('sales.shipping-carriers.update', $carrier) }}">
        @csrf
        @method('PUT')
        @include('sales.shipping-carriers._form', ['carrier' => $carrier])
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('sales.shipping-carriers.index') }}">Cancelar</a>
            <button class="btn" type="submit">Actualizar</button>
        </div>
    </form>
    <form class="mt-4 text-right" method="POST" action="{{ route('sales.shipping-carriers.destroy', $carrier) }}" onsubmit="return confirm('¿Eliminar o desactivar esta empresa?')">
        @csrf
        @method('DELETE')
        <button class="btn btn-danger-outline btn-sm" type="submit">Eliminar</button>
    </form>
</div>
@endsection
