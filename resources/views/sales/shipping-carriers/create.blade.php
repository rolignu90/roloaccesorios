@extends('layouts.app')

@section('title', 'Nueva empresa de envío')

@section('content')
<x-page-header title="Nueva empresa de envío" :back="route('sales.shipping-carriers.index')" backLabel="Empresas de envío" />

<div class="card">
    <form method="POST" action="{{ route('sales.shipping-carriers.store') }}">
        @csrf
        @include('sales.shipping-carriers._form')
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('sales.shipping-carriers.index') }}">Cancelar</a>
            <button class="btn" type="submit">Guardar</button>
        </div>
    </form>
</div>
@endsection
