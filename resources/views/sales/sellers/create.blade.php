@extends('layouts.app')

@section('title', 'Nuevo vendedor')

@section('content')
<x-page-header title="Nuevo vendedor" :back="route('sales.sellers.index')" backLabel="Vendedores" />

<div class="card">
    <form method="POST" action="{{ route('sales.sellers.store') }}">
        @csrf
        @include('sales.sellers._form', ['nextCode' => $nextCode ?? \App\Models\Seller::nextCode(), 'customers' => $customers ?? collect()])
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('sales.sellers.index') }}">Cancelar</a>
            <button class="btn" type="submit">Guardar</button>
        </div>
    </form>
</div>
@endsection
