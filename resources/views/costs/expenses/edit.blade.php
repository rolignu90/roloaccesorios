@extends('layouts.app')

@section('title', 'Editar gasto')

@section('content')
<x-page-header title="Editar gasto" :back="route('costs.expenses.index')" back-label="Gastos" />
<div class="card">
    <form method="POST" action="{{ route('costs.expenses.update', $expense) }}">
        @csrf
        @method('PUT')
        @include('costs.expenses._form')
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('costs.expenses.index') }}">Cancelar</a>
            <button class="btn" type="submit">Actualizar</button>
        </div>
    </form>
</div>
<div class="card mt-4 between">
    <span class="muted small">Eliminar quita este gasto del resultado del período.</span>
    <form method="POST" action="{{ route('costs.expenses.destroy', $expense) }}" onsubmit="return confirm('¿Eliminar gasto?')">
        @csrf
        @method('DELETE')
        <button class="btn btn-danger-outline" type="submit">Eliminar</button>
    </form>
</div>
@endsection
