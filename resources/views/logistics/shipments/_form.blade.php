@php
    $shipment = $shipment ?? null;
    $editing = $shipment !== null && $shipment->exists;
    $lockCarrier = $editing && $shipment->isSistrackSent();
    $departments = \App\Support\ElSalvadorGeo::departmentNames();
    $selectedDepartment = old('department', $shipment?->department);
    $selectedMunicipality = old('municipality', $shipment?->municipality);
    $municipalities = filled($selectedDepartment)
        ? \App\Support\ElSalvadorGeo::municipalityNames($selectedDepartment)
        : [];
    $selectedCarrierId = old('shipping_carrier_id', $shipment?->shipping_carrier_id);
@endphp

<div class="form-section">
    <h2 class="form-section-title">Empresa y cobro</h2>
    <div class="grid-2">
        <x-field label="Empresa" for="logistics_client_id" :required="true">
            <select id="logistics_client_id" name="logistics_client_id" required>
                <option value="">—</option>
                @foreach ($clients as $client)
                    <option
                        value="{{ $client->id }}"
                        data-carrier="{{ $client->default_shipping_carrier_id }}"
                        data-commission-type="{{ $client->commission_type }}"
                        data-commission-value="{{ $client->commission_value }}"
                        @selected((string) old('logistics_client_id', $shipment?->logistics_client_id ?? $selectedClientId ?? null) === (string) $client->id)
                    >
                        {{ $client->code }} — {{ $client->name }} ({{ $client->commissionSummary() }})
                    </option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Empresa de envío" for="shipping_carrier_id" :hint="$lockCarrier ? 'Ya está en '.$shipment->sentCourierName().' con esta empresa; no se puede cambiar.' : null">
            @if ($lockCarrier)
                <input type="hidden" name="shipping_carrier_id" value="{{ $shipment->shipping_carrier_id }}">
            @endif
            <select id="shipping_carrier_id" @unless ($lockCarrier) name="shipping_carrier_id" @endunless @disabled($lockCarrier)>
                @unless ($editing)
                    <option value="">— Usar default de la empresa —</option>
                @endunless
                @foreach ($carriers as $carrier)
                    <option
                        value="{{ $carrier->id }}"
                        data-shipping="{{ $carrier->shipping_cost }}"
                        data-commission-type="{{ $carrier->commission_type }}"
                        data-commission-value="{{ $carrier->commission_value }}"
                        @selected((string) $selectedCarrierId === (string) $carrier->id)
                    >
                        {{ $carrier->name }} · {{ $carrier->rateSummary() }}
                    </option>
                @endforeach
            </select>
        </x-field>
    </div>

    <div class="grid-2">
        <x-field label="Fecha" for="shipped_at">
            <input id="shipped_at" type="datetime-local" name="shipped_at" value="{{ old('shipped_at', ($shipment?->shipped_at ?? now())->format('Y-m-d\\TH:i')) }}">
        </x-field>
        <x-field label="COD a cobrar (USD)" for="collect_amount" :required="true" hint="Monto contra entrega que el courier cobra al destinatario.">
            <input id="collect_amount" type="number" step="0.01" min="0" name="collect_amount" value="{{ old('collect_amount', $shipment?->collect_amount ?? '9.00') }}" required>
        </x-field>
    </div>

    <div class="detail-box mb-4" id="preview-box">
        <span class="eyebrow">Vista previa de la liquidación</span>
        <p class="muted small mt-0 mb-3">COD − comisión {{ courier_name() }} − flete − tu comisión = a devolver a la empresa</p>
        <div class="kpis mb-0">
            <div class="kpi"><span class="kpi-label">COD</span><strong class="kpi-value" id="pv-cod">—</strong></div>
            <div class="kpi"><span class="kpi-label">{{ courier_name() }}</span><strong class="kpi-value" id="pv-sistrack">—</strong></div>
            <div class="kpi"><span class="kpi-label">Flete</span><strong class="kpi-value" id="pv-shipping">—</strong></div>
            <div class="kpi"><span class="kpi-label">Tu comisión</span><strong class="kpi-value" id="pv-service">—</strong></div>
            <div class="kpi kpi-accent"><span class="kpi-label">A devolver</span><strong class="kpi-value" id="pv-payable">—</strong></div>
        </div>
        @if ($editing)
            <p class="field-hint mb-0">Los costos solo se recalculan si cambias el COD, la empresa o la empresa de envío.</p>
        @endif
    </div>

    <x-field label="Descripción / producto" for="description" :required="true" class="mb-0">
        <input id="description" type="text" name="description" value="{{ old('description', $shipment?->description) }}" required maxlength="500" placeholder="Ej. Kit facial ×2">
    </x-field>
</div>

<div class="form-section">
    <h2 class="form-section-title">Destinatario</h2>
    <div class="grid-2">
        <x-field label="Nombre" for="recipient_name" :required="true">
            <input id="recipient_name" type="text" name="recipient_name" value="{{ old('recipient_name', $shipment?->recipient_name) }}" required autocomplete="off">
        </x-field>
        <x-field label="Teléfono" for="recipient_phone" :required="true">
            <input id="recipient_phone" type="text" name="recipient_phone" value="{{ old('recipient_phone', $shipment?->recipient_phone) }}" autocomplete="off" inputmode="tel" required>
        </x-field>
    </div>

    @if (filled($shipment?->recipient_email))
        <input type="hidden" name="recipient_email" value="{{ old('recipient_email', $shipment->recipient_email) }}">
    @endif

    <x-field label="Dirección" for="recipient_address" :required="true">
        <input id="recipient_address" type="text" name="recipient_address" value="{{ old('recipient_address', $shipment?->recipient_address) }}" required autocomplete="off">
    </x-field>

    <div class="grid-2">
        <x-field label="Departamento" for="department" :required="true">
            <select id="department" name="department" required data-geo-department data-placeholder="Buscar…">
                <option value="">— Selecciona —</option>
                @foreach ($departments as $dept)
                    <option value="{{ $dept }}" @selected($selectedDepartment === $dept)>{{ $dept }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Municipio" for="municipality" :required="true">
            <select id="municipality" name="municipality" required data-geo-municipality data-selected="{{ $selectedMunicipality }}" data-placeholder="Buscar…" @disabled(empty($municipalities))>
                <option value="">— Selecciona —</option>
                @foreach ($municipalities as $muni)
                    <option value="{{ $muni }}" @selected($selectedMunicipality === $muni)>{{ $muni }}</option>
                @endforeach
            </select>
        </x-field>
    </div>

    <x-field label="Notas / observaciones {{ courier_name() }}" for="notes" class="mb-0" :hint="$editing && $shipment->hasSistrackLabel() ? $shipment->sentCourierName().' no permite editar las observaciones de una orden ya creada; este cambio solo queda aquí.' : null">
        <textarea id="notes" name="notes">{{ old('notes', $shipment?->notes) }}</textarea>
    </x-field>
</div>

@include('partials.sv-geo-script')

<script>
(() => {
    const clientSelect = document.getElementById('logistics_client_id');
    const carrierSelect = document.getElementById('shipping_carrier_id');
    const collectInput = document.getElementById('collect_amount');

    const fmt = (n) => window.crmMoney(Math.round(n * 100) / 100);

    const costsFromOption = (opt, collect) => {
        const shipping = parseFloat(opt.dataset.shipping || '0') || 0;
        const type = opt.dataset.commissionType || 'fixed';
        const value = parseFloat(opt.dataset.commissionValue || '0') || 0;
        const commission = type === 'percent' ? collect * (value / 100) : value;
        return { shipping, commission };
    };

    const carrierCosts = (collect) => {
        const opt = carrierSelect.selectedOptions[0];
        if (!opt || !opt.value) {
            const defaultId = clientSelect.selectedOptions[0]?.dataset?.carrier;
            if (defaultId) {
                for (const o of carrierSelect.options) {
                    if (o.value === defaultId) {
                        return costsFromOption(o, collect);
                    }
                }
            }
            return { shipping: 0, commission: 0 };
        }
        return costsFromOption(opt, collect);
    };

    const serviceCommission = (collect) => {
        const opt = clientSelect.selectedOptions[0];
        if (!opt || !opt.value) return 0;
        const type = opt.dataset.commissionType || 'fixed';
        const value = parseFloat(opt.dataset.commissionValue || '0') || 0;
        return type === 'percent' ? collect * (value / 100) : value;
    };

    const refresh = () => {
        const collect = Math.max(0, parseFloat(collectInput.value || '0') || 0);
        const { shipping, commission } = carrierCosts(collect);
        const service = serviceCommission(collect);
        const payable = Math.max(0, collect - commission - shipping - service);
        document.getElementById('pv-cod').textContent = fmt(collect);
        document.getElementById('pv-sistrack').textContent = fmt(commission);
        document.getElementById('pv-shipping').textContent = fmt(shipping);
        document.getElementById('pv-service').textContent = fmt(service);
        document.getElementById('pv-payable').textContent = fmt(payable);
    };

    clientSelect?.addEventListener('change', () => {
        const defaultId = clientSelect.selectedOptions[0]?.dataset?.carrier;
        if (defaultId && !carrierSelect.value && !carrierSelect.disabled) {
            carrierSelect.value = defaultId;
        }
        refresh();
    });
    carrierSelect?.addEventListener('change', refresh);
    collectInput?.addEventListener('input', refresh);
    refresh();
})();
</script>
