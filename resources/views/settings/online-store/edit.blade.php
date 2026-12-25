@extends('layouts.app')

@section('title', 'Tienda en línea')

@section('content')
<x-page-header title="Tienda en línea" subtitle="Datos de contacto y de pago que ven los clientes en roloaccesorios.com." />

<div class="card form-narrow">
    <form method="POST" action="{{ route('settings.online-store.update') }}">
        @csrf
        @method('PUT')

        <div class="form-section">
            <h2 class="form-section-title">Métodos de compra</h2>
            <p class="muted">Activa o desactiva lo que el cliente puede usar en roloaccesorios.com. Tiene que quedar al menos uno.</p>
            @php
                $selected = old('pay_whatsapp') !== null || old('pay_cash') !== null || old('pay_transfer') !== null || old('pay_card') !== null
                    ? collect(['whatsapp', 'cash', 'transfer', 'card'])->filter(fn ($method) => old('pay_'.$method))->all()
                    : $enabledMethods;
            @endphp
            @foreach ($methods as $value => $label)
                <div>
                    <label class="check">
                        <input type="checkbox" name="pay_{{ $value }}" value="1" @checked(in_array($value, $selected, true))>
                        {{ $label }}
                    </label>
                </div>
            @endforeach
            @error('pay_whatsapp')<span class="error">{{ $message }}</span>@enderror
        </div>

        <div class="form-section">
            <h2 class="form-section-title">Contacto</h2>
            <x-field label="WhatsApp" for="whatsapp" hint="Pie de página y botón de comprar. Si «Comprar por WhatsApp» está activo, el número es obligatorio.">
                <input id="whatsapp" name="whatsapp" inputmode="tel" placeholder="7777-1234"
                       value="{{ old('whatsapp', $values['store.whatsapp'] ? substr($values['store.whatsapp'], 3, 4).'-'.substr($values['store.whatsapp'], 7) : '') }}">
            </x-field>
            <x-field label="Instagram" for="instagram">
                <input id="instagram" name="instagram" type="url" placeholder="https://instagram.com/…" value="{{ old('instagram', $values['store.instagram']) }}">
            </x-field>
            <x-field label="Facebook" for="facebook">
                <input id="facebook" name="facebook" type="url" placeholder="https://facebook.com/…" value="{{ old('facebook', $values['store.facebook']) }}">
            </x-field>
        </div>

        <div class="form-section">
            <h2 class="form-section-title">Local</h2>
            <x-field label="Dirección" for="address" hint="Se muestra en el pie de página de la tienda.">
                <input id="address" name="address" maxlength="255" placeholder="Av. Bernal, Col. Santa Matilde, Local 57-B, Zacamil, Mejicanos" value="{{ old('address', $values['store.address']) }}">
            </x-field>
            <x-field label="Horario" for="hours">
                <input id="hours" name="hours" maxlength="255" placeholder="Lunes a sábado 9:00 a. m. – 6:00 p. m." value="{{ old('hours', $values['store.hours']) }}">
            </x-field>
            <x-field label="Enlace de Google Maps" for="maps_url" hint="En Google Maps: Compartir → Copiar enlace. Si lo dejas vacío, se busca la dirección.">
                <input id="maps_url" name="maps_url" type="url" placeholder="https://maps.app.goo.gl/…" value="{{ old('maps_url', $values['store.maps_url']) }}">
            </x-field>
            <x-field label="Enlace de Waze" for="waze_url" hint="En Waze: Compartir → Copiar enlace. Si lo dejas vacío, se busca la dirección.">
                <input id="waze_url" name="waze_url" type="url" placeholder="https://waze.com/ul/…" value="{{ old('waze_url', $values['store.waze_url']) }}">
            </x-field>
        </div>

        <div class="form-section">
            <h2 class="form-section-title">Pago por transferencia</h2>
            <x-field label="Datos para transferir" for="transfer_instructions" hint="Se muestran al elegir transferencia y en la confirmación del pedido. Una línea por dato.">
                <textarea id="transfer_instructions" name="transfer_instructions" rows="5" placeholder="Banco Agrícola · Cuenta de ahorro&#10;No. 000-000000-0&#10;A nombre de: …">{{ old('transfer_instructions', $values['store.transfer_instructions']) }}</textarea>
            </x-field>
        </div>

        <div class="form-actions">
            <button class="btn" type="submit">Guardar</button>
        </div>
    </form>
</div>
@endsection
