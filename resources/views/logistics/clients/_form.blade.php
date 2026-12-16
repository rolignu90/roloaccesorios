@php
    $client = $client ?? null;
@endphp

<div class="form-section">
    <h2 class="form-section-title">Datos de la empresa</h2>
    <div class="grid-2">
        <x-field label="Código" for="code" hint="Se asigna automáticamente (LOG-####).">
            <input id="code" type="text" value="{{ $client?->code ?? ($nextCode ?? '') }}" readonly>
        </x-field>
        <x-field label="Nombre" for="name" :required="true">
            <input id="name" type="text" name="name" value="{{ old('name', $client?->name) }}" required autocomplete="off">
        </x-field>
    </div>

    <div class="grid-2">
        <x-field label="Teléfono" for="phone" class="mb-0">
            <input id="phone" type="text" name="phone" value="{{ old('phone', $client?->phone) }}" autocomplete="off">
        </x-field>
        <x-field label="Email" for="email" class="mb-0">
            <input id="email" type="email" name="email" value="{{ old('email', $client?->email) }}" autocomplete="off">
        </x-field>
    </div>
</div>

<fieldset>
    <legend>Tu comisión por envío</legend>
    <p class="field-hint mt-0 mb-3">Se descuenta del COD junto con el flete y la comisión COD del courier.</p>
    <div class="grid-2">
        <x-field label="Tipo" for="commission_type" :required="true" class="mb-0">
            <select id="commission_type" name="commission_type" required data-no-search>
                @foreach (\App\Models\LogisticsClient::COMMISSION_TYPES as $value => $label)
                    <option value="{{ $value }}" @selected(old('commission_type', $client?->commission_type ?? 'fixed') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Valor" for="commission_value" :required="true" class="mb-0" hint="USD si es monto fijo; % si es porcentaje del COD.">
            <input id="commission_value" type="number" step="0.01" min="0" name="commission_value" value="{{ old('commission_value', $client?->commission_value ?? '1.00') }}" required>
        </x-field>
    </div>
</fieldset>

<x-field label="Empresa de envío por defecto" for="default_shipping_carrier_id">
    <select id="default_shipping_carrier_id" name="default_shipping_carrier_id">
        <option value="">—</option>
        @foreach ($carriers as $carrier)
            <option value="{{ $carrier->id }}" @selected((string) old('default_shipping_carrier_id', $client?->default_shipping_carrier_id) === (string) $carrier->id)>
                {{ $carrier->name }}
                @if ($carrier->sistrack_enabled) · {{ $carrier->courierName() }} @endif
                · {{ $carrier->rateSummary() }}
            </option>
        @endforeach
    </select>
</x-field>

<x-field label="Notas" for="notes">
    <textarea id="notes" name="notes">{{ old('notes', $client?->notes) }}</textarea>
</x-field>

<div class="field mb-0">
    <label class="check">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $client?->is_active ?? true))>
        Activo
    </label>
</div>
