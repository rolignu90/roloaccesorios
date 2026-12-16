@extends('layouts.app')

@section('title', 'Nuevo gasto')

@section('content')
<x-page-header title="Nuevo gasto" subtitle="Costo operativo fuera del COGS de inventario." :back="route('costs.expenses.index')" back-label="Gastos" />
<div class="card">
    <form method="POST" action="{{ route('costs.expenses.store') }}">
        @csrf
        @include('costs.expenses._form')
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('costs.expenses.index') }}">Cancelar</a>
            <button class="btn" type="submit">Guardar</button>
        </div>
    </form>
</div>
@endsection
