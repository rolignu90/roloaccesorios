<section class="form-section">
    <h2 class="form-section-title">Datos del ticket</h2>
    <div class="grid-2">
        <x-field label="Nombre" for="name" required>
            <input id="name" type="text" name="name" value="{{ old('name', $store->name) }}" maxlength="120" required>
        </x-field>
        <x-field label="Teléfono" for="phone">
            <input id="phone" type="text" name="phone" value="{{ old('phone', $store->phone) }}" maxlength="50">
        </x-field>
    </div>
    <x-field label="Dirección" for="address">
        <input id="address" type="text" name="address" value="{{ old('address', $store->address) }}" maxlength="255">
    </x-field>
    <div class="grid-2">
        <x-field label="NIT / NRC" for="tax_id" class="mb-0">
            <input id="tax_id" type="text" name="tax_id" value="{{ old('tax_id', $store->tax_id) }}" maxlength="50">
        </x-field>
        <x-field label="Pie del ticket" for="ticket_footer" class="mb-0">
            <input id="ticket_footer" type="text" name="ticket_footer" value="{{ old('ticket_footer', $store->ticket_footer) }}" maxlength="255">
        </x-field>
    </div>
</section>

<section class="form-section">
    <h2 class="form-section-title">Vendedor y numeración</h2>
    <div class="grid-2">
        <x-field label="Vendedor por defecto" for="seller_id" hint="El número de ticket usa el prefijo de este vendedor (ej. T-20260928-0001)." class="mb-0">
            <select id="seller_id" name="seller_id">
                <option value="">— Crear vendedor nuevo con el prefijo —</option>
                @foreach ($sellers as $seller)
                    <option value="{{ $seller->id }}" @selected((string) old('seller_id', $store->seller_id) === (string) $seller->id)>
                        {{ $seller->name }} ({{ $seller->sale_prefix }})
                    </option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Prefijo para vendedor nuevo" for="ticket_prefix" hint="Solo si no eliges un vendedor existente." class="mb-0">
            <input id="ticket_prefix" type="text" name="ticket_prefix" value="{{ old('ticket_prefix') }}" maxlength="10" placeholder="Ej. T2">
        </x-field>
    </div>
</section>

<section class="form-section">
    <input type="hidden" name="is_active" value="0">
    <label class="check">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $store->is_active))>
        Tienda activa
    </label>
</section>
