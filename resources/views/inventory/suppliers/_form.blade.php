@php($supplier = $supplier ?? null)
<section class="form-section">
    <h2 class="form-section-title">Identificación</h2>
    <div class="grid-2">
        <x-field label="Código" for="code" required>
            <input id="code" type="text" name="code" value="{{ old('code', $supplier?->code) }}" required>
        </x-field>
        <x-field label="Nombre" for="name" required>
            <input id="name" type="text" name="name" value="{{ old('name', $supplier?->name) }}" required>
        </x-field>
    </div>
    <x-field label="NIT / Tax ID" for="tax_id" class="mb-0">
        <input id="tax_id" type="text" name="tax_id" value="{{ old('tax_id', $supplier?->tax_id) }}">
    </x-field>
</section>
<section class="form-section">
    <h2 class="form-section-title">Contacto</h2>
    <div class="grid-3">
        <x-field label="Contacto" for="contact_name">
            <input id="contact_name" type="text" name="contact_name" value="{{ old('contact_name', $supplier?->contact_name) }}">
        </x-field>
        <x-field label="Email" for="email">
            <input id="email" type="email" name="email" value="{{ old('email', $supplier?->email) }}">
        </x-field>
        <x-field label="Teléfono" for="phone">
            <input id="phone" type="text" name="phone" value="{{ old('phone', $supplier?->phone) }}">
        </x-field>
    </div>
    <x-field label="Dirección" for="address" class="mb-0">
        <textarea id="address" name="address">{{ old('address', $supplier?->address) }}</textarea>
    </x-field>
</section>
<section class="form-section">
    <h2 class="form-section-title">Otros</h2>
    <x-field label="Notas" for="notes">
        <textarea id="notes" name="notes">{{ old('notes', $supplier?->notes) }}</textarea>
    </x-field>
    <div class="field mb-0">
        <input type="hidden" name="is_active" value="0">
        <label class="check">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $supplier?->is_active ?? true))>
            Activo
        </label>
        <span class="field-hint">Los proveedores inactivos no aparecen al registrar pagos.</span>
    </div>
</section>
