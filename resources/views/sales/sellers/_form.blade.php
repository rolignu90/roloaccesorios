@php
    $seller = $seller ?? null;
    $prefixValue = old('sale_prefix', $seller?->sale_prefix);
    if (is_string($prefixValue) && $prefixValue !== '' && ! str_ends_with($prefixValue, '-')) {
        $prefixValue .= '-';
    }
@endphp

<div class="form-section">
    <h2 class="form-section-title">Datos del vendedor</h2>
    <div class="grid-2">
        <div class="field">
            <label for="code">Código</label>
            <input
                id="code"
                type="text"
                name="code_display"
                value="{{ $seller?->code ?? ($nextCode ?? '') }}"
                readonly
            >
            <span class="field-hint">Se asigna automáticamente (VEN-####).</span>
        </div>
        <div class="field">
            <label for="sale_prefix" class="required">Prefijo de venta</label>
            <input
                id="sale_prefix"
                type="text"
                name="sale_prefix"
                value="{{ $prefixValue }}"
                required
                maxlength="10"
                placeholder="M-"
                autocomplete="off"
                style="text-transform:uppercase"
            >
            <span class="field-hint">Ej. <strong>M-</strong> → las ventas saldrán como M-{{ now()->format('Ymd') }}-0001. Debe ser único.</span>
        </div>
    </div>

    <div class="field">
        <label for="name" class="required">Nombre</label>
        <input id="name" type="text" name="name" value="{{ old('name', $seller?->name) }}" required autocomplete="off">
    </div>

    <div class="grid-2">
        <div class="field">
            <label for="phone">Teléfono</label>
            <input id="phone" type="text" name="phone" value="{{ old('phone', $seller?->phone) }}" autocomplete="off">
        </div>
        <div class="field">
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email', $seller?->email) }}" autocomplete="off">
        </div>
    </div>

    <div class="field mb-0">
        <label for="notes">Notas</label>
        <textarea id="notes" name="notes">{{ old('notes', $seller?->notes) }}</textarea>
    </div>
</div>

<div class="form-section">
    <h2 class="form-section-title">Cliente vinculado</h2>
    <p class="small muted">
        Si el vendedor también es cliente (ej. Fatima), vincúlalo para compensar la liquidación contra su deuda de consignación.
    </p>
    @if ($seller?->customer)
        <p class="small">
            Ahora:
            <a href="{{ route('sales.customers.show', $seller->customer) }}">
                <strong>{{ $seller->customer->code }} — {{ $seller->customer->name }}</strong>
            </a>
        </p>
    @endif
    <div class="field mb-0">
        <label for="customer_id">Elegir cliente</label>
        <select id="customer_id" name="customer_id">
            <option value="">— Sin vincular —</option>
            @foreach (($customers ?? collect()) as $customer)
                <option value="{{ $customer->id }}" @selected((string) old('customer_id', $seller?->customer_id) === (string) $customer->id)>
                    {{ $customer->code }} — {{ $customer->name }}
                </option>
            @endforeach
        </select>
    </div>
</div>

<div class="form-section">
    <h2 class="form-section-title">Liquidación</h2>
    <p class="small muted">
        Externos: se liquida margen real c/IVA menos costo de devoluciones.
        Internos: salario del período.
        Si tiene comisión, se suma a la liquidación.
    </p>
    <div class="field" role="radiogroup" aria-labelledby="seller-type-label">
        <label id="seller-type-label" class="required">Tipo</label>
        <div class="cluster">
            <label class="check">
                <input type="radio" name="type" value="external" @checked(old('type', $seller?->type ?? 'external') === 'external') data-seller-type>
                Externo
            </label>
            <label class="check">
                <input type="radio" name="type" value="internal" @checked(old('type', $seller?->type ?? 'external') === 'internal') data-seller-type>
                Interno
            </label>
        </div>
    </div>
    <div class="grid-2" id="internal-pay-fields" @style(['display:none' => old('type', $seller?->type ?? 'external') !== 'internal'])>
        <div class="field mb-0">
            <label for="salary_amount">Salario base del período (USD)</label>
            <input id="salary_amount" type="number" min="0" step="0.01" name="salary_amount" value="{{ old('salary_amount', $seller?->salary_amount) }}">
            <span class="field-hint">Se usa como default al liquidar (puedes cambiarlo en cada liquidación).</span>
        </div>
    </div>
</div>

@php
    $commissionEnabled = (bool) old('commission_enabled', $seller?->commission_enabled ?? false);
    $commissionType = old('commission_type', $seller?->commission_type ?? \App\Models\Seller::COMMISSION_PERCENT);
@endphp
<div class="form-section">
    <h2 class="form-section-title">Comisión</h2>
    <input type="hidden" name="commission_enabled" value="0">
    <label class="check">
        <input type="checkbox" name="commission_enabled" value="1" id="commission_enabled" @checked($commissionEnabled)>
        Tiene comisión por venta
    </label>
    <span class="field-hint">Se calcula sobre las ventas entregadas del período al hacer la liquidación (semanal, mensual o personalizada).</span>

    <div id="commission-fields" class="mt-4" @style(['display:none' => ! $commissionEnabled])>
        <div class="grid-2">
            <div class="field mb-0">
                <label for="commission_type">Cómo se calcula</label>
                <select id="commission_type" name="commission_type" data-no-search>
                    @foreach (\App\Models\Seller::COMMISSION_TYPES as $value => $label)
                        <option value="{{ $value }}" @selected($commissionType === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field mb-0">
                <label for="commission_value" id="commission_value_label">{{ $commissionType === \App\Models\Seller::COMMISSION_PER_SALE ? 'Monto por venta (USD)' : 'Porcentaje (%)' }}</label>
                <input id="commission_value" type="number" min="0" step="0.01" name="commission_value" value="{{ old('commission_value', $seller?->commission_value) }}">
                <span class="field-hint" id="commission_value_help">
                    {{ $commissionType === \App\Models\Seller::COMMISSION_PER_SALE ? 'Ej. 0.50 = $0.50 por cada venta entregada.' : 'Ej. 5 = 5% del total c/IVA de cada venta entregada.' }}
                </span>
            </div>
        </div>
    </div>
</div>

<div class="field mb-0">
    <input type="hidden" name="is_active" value="0">
    <label class="check">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $seller?->is_active ?? true))>
        Activo
    </label>
</div>

<script>
(() => {
    const sync = () => {
        const type = document.querySelector('[data-seller-type]:checked')?.value || 'external';
        const box = document.getElementById('internal-pay-fields');
        if (box) box.style.display = type === 'internal' ? '' : 'none';
    };
    document.querySelectorAll('[data-seller-type]').forEach((el) => el.addEventListener('change', sync));
    sync();

    const enabled = document.getElementById('commission_enabled');
    const type = document.getElementById('commission_type');
    const syncCommission = () => {
        document.getElementById('commission-fields').style.display = enabled.checked ? '' : 'none';
        const perSale = type.value === 'per_sale';
        document.getElementById('commission_value_label').textContent = perSale ? 'Monto por venta (USD)' : 'Porcentaje (%)';
        document.getElementById('commission_value_help').textContent = perSale
            ? 'Ej. 0.50 = $0.50 por cada venta entregada.'
            : 'Ej. 5 = 5% del total c/IVA de cada venta entregada.';
        document.getElementById('commission_value').max = perSale ? '' : '100';
    };
    enabled.addEventListener('change', syncCommission);
    type.addEventListener('change', syncCommission);
    syncCommission();
})();
</script>
