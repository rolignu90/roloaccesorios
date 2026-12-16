@extends('layouts.app')

@section('title', 'Editar '.$shipment->number)

@section('content')
@php
    $pageSubtitle = $shipment->statusLabel();
    if ($shipment->hasSistrackLabel()) {
        $pageSubtitle .= ' · Ya está en '.$shipment->sentCourierName().' (tracking '.($shipment->customerTrackingCode() ?? $shipment->sistrack_external_id).')';
    }
@endphp
<x-page-header :title="'Editar envío '.$shipment->number" :subtitle="$pageSubtitle" :back="route('logistics.shipments.show', $shipment)" :back-label="$shipment->number" />

<div class="card">
    <form method="POST" action="{{ route('logistics.shipments.update', $shipment) }}" data-geo-root>
        @csrf
        @method('PUT')

        @include('logistics.shipments._form', ['shipment' => $shipment])

        @if ($shipment->hasSistrackLabel())
            <div class="detail-box">
                <label class="check strong">
                    <input type="checkbox" name="update_sistrack" value="1" @checked(old('update_sistrack'))>
                    Actualizar también en {{ $shipment->sentCourierName() }}
                </label>
                <p class="field-hint mb-0">
                    Opcional. Si la marcas, se edita la misma orden en {{ $shipment->sentCourierName() }} (tracking {{ $shipment->customerTrackingCode() ?? $shipment->sistrack_external_id }}) con destinatario, dirección, descripción y COD; no se crea guía nueva. Si no la marcas, solo cambia aquí.
                    Si la etiqueta ya estaba impresa, vuelve a imprimirla.
                </p>
            </div>
        @endif

        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('logistics.shipments.show', $shipment) }}">Cancelar</a>
            <button class="btn" type="submit">Guardar cambios</button>
        </div>
    </form>
</div>
@endsection
