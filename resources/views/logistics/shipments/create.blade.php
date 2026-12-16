@extends('layouts.app')

@section('title', isset($sourceNumber) ? 'Duplicar '.$sourceNumber : 'Nuevo envío tercero')

@section('content')
@php
    $pageSubtitle = isset($sourceNumber)
        ? 'Copia de '.$sourceNumber.' · número tentativo '.$nextNumber.' · no copia la guía'
        : 'Número tentativo: '.$nextNumber.' · sin descontar inventario';
@endphp
<x-page-header :title="isset($sourceNumber) ? 'Duplicar envío' : 'Nuevo envío a terceros'" :subtitle="$pageSubtitle" :back="route('logistics.shipments.index')" back-label="Envíos" />

<div class="card">
    <form method="POST" action="{{ route('logistics.shipments.store') }}" data-geo-root>
        @csrf

        @include('logistics.shipments._form')

        <div class="field mb-0">
            <label class="check">
                <input type="checkbox" name="send_to_sistrack" value="1" @checked(old('send_to_sistrack', true))>
                Enviar a {{ courier_name() }} al guardar
            </label>
        </div>

        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('logistics.shipments.index') }}">Cancelar</a>
            <button class="btn" type="submit">Crear envío</button>
        </div>
    </form>
</div>
@endsection
