@extends('layouts.app')

@section('title', 'Nuevo cliente')

@section('content')
<x-page-header title="Nuevo cliente" :back="route('sales.customers.index')" backLabel="Clientes" />

<div class="card">
    <form method="POST" action="{{ route('sales.customers.store') }}">
        @csrf
        @include('sales.customers._form', ['nextCode' => \App\Models\Customer::nextCode()])
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('sales.customers.index') }}">Cancelar</a>
            <button class="btn" type="submit">Guardar</button>
        </div>
    </form>
</div>
@include('partials.sv-geo-script')
@endsection
