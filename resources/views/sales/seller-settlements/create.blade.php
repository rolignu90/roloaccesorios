@extends('layouts.app')

@section('title', 'Nueva liquidación')

@section('content')
<x-page-header title="Nueva liquidación de vendedor" subtitle="Solo ventas entregadas · semanal o mensual · compensación opcional a consignaciones" :back="route('sales.seller-settlements.index')" backLabel="Historial" />

@if ($errors->any())
    <x-alert tone="danger">{{ $errors->first() }}</x-alert>
@endif
@if ($error)
    <x-alert tone="danger">{{ $error }}</x-alert>
@endif

<form class="card filter-card" method="GET" action="{{ route('sales.seller-settlements.create') }}" id="preview-form" aria-label="Calcular liquidación">
    <div class="filters">
        <x-field label="Vendedor" for="seller_id" class="filter-wide" required>
            <select id="seller_id" name="seller_id" required>
                <option value="">—</option>
                @foreach ($sellers as $seller)
                    <option
                        value="{{ $seller->id }}"
                        data-type="{{ $seller->type }}"
                        data-salary="{{ $seller->salary_amount }}"
                        @selected((int) $sellerId === (int) $seller->id)
                    >
                        {{ $seller->code }} — {{ $seller->name }} ({{ $seller->typeLabel() }}{{ $seller->hasCommission() ? ' · comisión '.$seller->commissionSummary() : '' }})
                    </option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Período" for="period_type" required>
            <select id="period_type" name="period_type" required data-no-search>
                <option value="week" @selected($periodType === 'week')>Semanal</option>
                <option value="month" @selected($periodType === 'month')>Mensual</option>
                <option value="custom" @selected($periodType === 'custom')>Personalizado</option>
            </select>
        </x-field>
        <x-field label="Fecha de referencia" for="anchor_date" id="anchor-field" hint="Semana (lun–dom) o mes de esa fecha.">
            <input id="anchor_date" type="date" name="anchor_date" value="{{ $anchorDate }}">
        </x-field>
        <x-field label="Desde" for="from" id="from-field" style="display:none">
            <input id="from" type="date" name="from" value="{{ $from }}">
        </x-field>
        <x-field label="Hasta" for="to" id="to-field" style="display:none">
            <input id="to" type="date" name="to" value="{{ $to }}">
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Calcular</button>
        </div>
    </div>
</form>

@if ($preview)
    <div class="kpis">
        <x-kpi label="Vendedor" :value="$preview['seller']->name" :hint="$preview['seller']->code.' · '.$preview['seller']->typeLabel()" />
        <x-kpi label="Período" :value="$preview['period_from']->format('d/m/Y').' – '.$preview['period_to']->format('d/m/Y')" />
        <x-kpi label="A pagar" :value="money($preview['amount_due'])" accent />
        <x-kpi label="A consignación" :value="money($preview['applied_to_consignments'])" />
        <x-kpi label="Efectivo a pagar" :value="money($preview['cash_paid'])" />
    </div>

    <section class="card mb-4" aria-labelledby="preview-breakdown-title">
        <div class="card-header">
            <h2 id="preview-breakdown-title">Cálculo</h2>
            <span class="muted">{{ $preview['formula'] }}</span>
        </div>
        <div class="grid-2">
            <dl class="summary">
                <div><dt>Ventas entregadas</dt><dd class="strong">{{ $preview['sales_count'] }}</dd></div>
                <div><dt title="Productos con IVA + envío cobrado">Total cobrado de ventas</dt><dd><x-money :value="$preview['sales_total']" /></dd></div>
                <div><dt title="Costo de los productos vendidos">COGS ventas</dt><dd><x-money :value="$preview['sales_cogs']" /></dd></div>
                <div><dt title="Total cobrado − COGS − costo del courier">Margen real c/IVA</dt><dd><x-money :value="$preview['sales_real_margin_with_vat']" /></dd></div>
            </dl>
            <dl class="summary">
                <div><dt>Devoluciones</dt><dd class="strong">{{ $preview['returns_count'] }}</dd></div>
                <div><dt>COGS devoluciones</dt><dd><x-money :value="$preview['returns_cogs']" /></dd></div>
                <div><dt>Costo envío/COD devoluciones</dt><dd><x-money :value="$preview['returns_carrier_cost']" /></dd></div>
                <div class="summary-total"><dt>Costo total devoluciones</dt><dd><x-money :value="$preview['returns_cost_total']" /></dd></div>
            </dl>
        </div>
        <hr class="divider">
        <div class="stack-sm">
            @if ($preview['seller']->isInternal())
                <p class="m-0">Salario: <span class="tabular">{{ money($preview['salary_amount']) }}</span></p>
            @else
                <p class="m-0">Margen: <span class="tabular">{{ money($preview['sales_real_margin_with_vat']) }} − {{ money($preview['returns_cost_total']) }} = {{ money(round($preview['sales_real_margin_with_vat'] - $preview['returns_cost_total'], 2)) }}</span></p>
            @endif
            @if ($preview['commission_type'] === \App\Models\Seller::COMMISSION_PER_SALE)
                <p class="m-0">Comisión: <span class="tabular">{{ (int) $preview['commission_base'] }} ventas × {{ money($preview['commission_value']) }} = <strong>{{ money($preview['commission_amount']) }}</strong></span></p>
            @elseif ($preview['commission_type'] === \App\Models\Seller::COMMISSION_PERCENT)
                <p class="m-0">Comisión: <span class="tabular">{{ number_format((float) $preview['commission_value'], 2) }}% de {{ money($preview['commission_base']) }} = <strong>{{ money($preview['commission_amount']) }}</strong></span></p>
            @else
                <p class="m-0 muted">Sin comisión (actívala en la ficha del vendedor).</p>
            @endif
            <p class="m-0 fw-700">Total a pagar: <span class="tabular">{{ money($preview['amount_due']) }}</span></p>
            @if ($preview['commission_amount'] > 0.009)
                <p class="m-0 small muted">La comisión se registrará como gasto «{{ \App\Services\SellerSettlementService::COMMISSION_EXPENSE_CATEGORY }}».</p>
            @endif
        </div>

        <hr class="divider">
        <dl class="dl">
            <dt>Cliente vinculado</dt>
            <dd>
                @if ($preview['linked_customer'])
                    {{ $preview['linked_customer']->code }} — {{ $preview['linked_customer']->name }}
                @else
                    <span class="muted">Ninguno (edita el vendedor para vincular)</span>
                @endif
            </dd>
            <dt>Saldo consignaciones abiertas</dt>
            <dd><span class="tabular">{{ money($preview['consignment_balance']) }}</span> <span class="muted">({{ $preview['open_consignments']->count() }} entregas)</span></dd>
        </dl>
    </section>

    @if ($preview['max_apply_to_consignments'] > 0)
        @php
            $offsetMode = old('offset_mode', request('offset_mode', 'auto'));
            if (! in_array($offsetMode, ['auto', 'none', 'custom'], true)) {
                $offsetMode = 'auto';
            }
            $displayApplied = $offsetMode === 'none'
                ? 0.0
                : (float) $preview['applied_to_consignments'];
            $displayCash = round((float) $preview['amount_due'] - $displayApplied, 2);
        @endphp
        <section class="card kpi-accent mb-4" id="offset-card" aria-labelledby="offset-card-title"
             data-max-apply="{{ number_format($preview['max_apply_to_consignments'], 2, '.', '') }}"
             data-amount-due="{{ number_format($preview['amount_due'], 2, '.', '') }}">
            <h2 id="offset-card-title">¿Compensar con consignaciones?</h2>
            <p class="small muted">
                Saldo abierto: {{ money($preview['consignment_balance']) }} en {{ $preview['open_consignments']->count() }} entregas.
                Puedes usarlo para bajar la deuda o pagar la liquidación completa en efectivo.
            </p>

            <div class="field stack-sm" role="radiogroup" aria-labelledby="offset-card-title">
                <div>
                    <label class="check">
                        <input type="radio" name="offset_mode" value="auto" form="confirm-settle-form" data-offset-mode @checked($offsetMode === 'auto')>
                        <span>
                            Sí, compensar automáticamente
                            <span class="cell-sub">Aplica {{ money($preview['max_apply_to_consignments']) }} a las consignaciones más antiguas.</span>
                        </span>
                    </label>
                </div>
                <div>
                    <label class="check">
                        <input type="radio" name="offset_mode" value="none" form="confirm-settle-form" data-offset-mode @checked($offsetMode === 'none')>
                        <span>
                            No compensar
                            <span class="cell-sub">No toca consignaciones. Todo el monto ({{ money($preview['amount_due']) }}) queda como efectivo a pagar.</span>
                        </span>
                    </label>
                </div>
                <div>
                    <label class="check">
                        <input type="radio" name="offset_mode" value="custom" form="confirm-settle-form" data-offset-mode @checked($offsetMode === 'custom')>
                        <span>
                            Compensar un monto distinto
                            <span class="cell-sub">Eliges cuánto aplicar a consignaciones (máx. {{ money($preview['max_apply_to_consignments']) }}).</span>
                        </span>
                    </label>
                </div>
            </div>

            <div class="field" id="custom-offset-field" @style(['display:none' => $offsetMode !== 'custom'])>
                <label for="custom_apply_amount">Monto a consignación</label>
                <input
                    id="custom_apply_amount"
                    type="number"
                    min="0"
                    max="{{ number_format($preview['max_apply_to_consignments'], 2, '.', '') }}"
                    step="0.01"
                    value="{{ old('custom_apply_amount', request('apply_to_consignments', $preview['applied_to_consignments'])) }}"
                >
            </div>

            <p class="mb-3 tabular">
                A consignación: <strong id="offset-applied-label">{{ money($displayApplied) }}</strong>
                · Efectivo: <strong id="offset-cash-label">{{ money($displayCash) }}</strong>
            </p>

            <div id="planned-allocations-wrap" @style(['display:none' => $displayApplied <= 0.009])>
                <span class="eyebrow">Reparto automático (más antiguas primero)</span>
                <x-table class="table-compact">
                    <thead>
                        <tr>
                            <th>Consignación</th>
                            <th class="num">Saldo</th>
                            <th class="num">Se aplicará</th>
                        </tr>
                    </thead>
                    <tbody id="planned-allocations-body"
                           data-rows='@json($preview['planned_allocations'])'
                           data-max-apply="{{ number_format($preview['max_apply_to_consignments'], 2, '.', '') }}">
                        @foreach ($preview['planned_allocations'] as $row)
                            <tr>
                                <td>{{ $row['number'] }}</td>
                                <td class="num"><x-money :value="$row['balance']" /></td>
                                <td class="num strong"><x-money :value="$row['amount']" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-table>
            </div>
        </section>
    @elseif ($preview['linked_customer'] && $preview['consignment_balance'] <= 0)
        <x-alert tone="neutral">El cliente vinculado no tiene saldo de consignación pendiente. Toda la liquidación quedará como efectivo a pagar.</x-alert>
    @endif

    <form method="POST" action="{{ route('sales.seller-settlements.store') }}" class="card mb-4" id="confirm-settle-form" aria-label="Confirmar liquidación">
        @csrf
        <input type="hidden" name="seller_id" value="{{ $preview['seller']->id }}">
        <input type="hidden" name="period_type" value="{{ $preview['period_type'] }}">
        <input type="hidden" name="anchor_date" value="{{ $anchorDate }}">
        <input type="hidden" name="from" value="{{ $preview['period_from']->toDateString() }}">
        <input type="hidden" name="to" value="{{ $preview['period_to']->toDateString() }}">
        <input type="hidden" name="apply_to_consignments" id="apply_to_consignments_hidden" value="{{ number_format($displayApplied ?? $preview['applied_to_consignments'], 2, '.', '') }}">

        @if ($preview['seller']->isInternal() || $preview['commission_type'])
            <div class="grid-2">
                @if ($preview['seller']->isInternal())
                    <div class="field">
                        <label for="salary_amount">Salario de esta liquidación</label>
                        <input id="salary_amount" type="number" min="0" step="0.01" name="salary_amount" value="{{ old('salary_amount', $preview['salary_amount']) }}">
                    </div>
                @endif
                @if ($preview['commission_type'])
                    <div class="field">
                        <label for="commission_value">{{ $preview['commission_type'] === \App\Models\Seller::COMMISSION_PER_SALE ? 'Comisión por venta (USD)' : 'Comisión %' }}</label>
                        <input id="commission_value" type="number" min="0" step="0.01" name="commission_value" value="{{ old('commission_value', $preview['commission_value']) }}"
                            @if ($preview['commission_type'] === \App\Models\Seller::COMMISSION_PERCENT) max="100" @endif>
                        <span class="field-hint">Solo para esta liquidación; el total se recalcula al confirmar.</span>
                    </div>
                @endif
            </div>
        @endif

        <div class="grid-2">
            <div class="field">
                <label for="paid_at">Fecha de pago</label>
                <input id="paid_at" type="datetime-local" name="paid_at" value="{{ old('paid_at', now()->format('Y-m-d\\TH:i')) }}">
            </div>
            <div class="field">
                <label for="payment_method">Método (solo la parte en efectivo)</label>
                <select id="payment_method" name="payment_method" @if (count($paymentMethods) <= 5) data-no-search @endif>
                    <option value="">—</option>
                    @foreach ($paymentMethods as $value => $label)
                        <option value="{{ $value }}" @selected(old('payment_method') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="field">
            <label for="notes">Notas</label>
            <input id="notes" type="text" name="notes" value="{{ old('notes') }}">
        </div>
        <div class="form-actions between">
            <p id="confirm-summary" class="m-0 tabular">
                Total liquidación <strong>{{ money($preview['amount_due']) }}</strong>
                · a consignación <strong id="confirm-applied">{{ money($displayApplied ?? $preview['applied_to_consignments']) }}</strong>
                · efectivo <strong id="confirm-cash">{{ money($displayCash ?? $preview['cash_paid']) }}</strong>
            </p>
            <button class="btn" type="submit" id="confirm-settle-btn" @disabled($preview['sales_count'] === 0 && $preview['returns_count'] === 0 && abs($preview['amount_due']) < 0.01)>
                Confirmar liquidación
            </button>
        </div>
    </form>

    <div class="grid-2">
        <section class="card card-flush" aria-labelledby="preview-sales-title">
            <div class="card-header"><h2 id="preview-sales-title">Ventas entregadas del período ({{ $preview['sales_count'] }})</h2></div>
            <x-table class="table-compact">
                <thead>
                    <tr>
                        <th>Venta</th>
                        <th class="num" title="Productos con IVA + envío cobrado">Total cobrado</th>
                        <th class="num" title="Total cobrado − COGS − costo del courier">Margen real</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($preview['sales'] as $sale)
                        <tr>
                            <td>
                                <a class="cell-title" href="{{ route('sales.sales.show', $sale) }}">{{ $sale->number }}</a>
                                <span class="cell-sub">{{ $sale->sold_at?->format('d/m/Y') }} · {{ $sale->customer?->name }}</span>
                            </td>
                            <td class="num"><x-money :value="$sale->total" /></td>
                            <td class="num"><x-money :value="$sale->realMarginWithVat()" /></td>
                        </tr>
                    @empty
                        <x-empty :colspan="3" title="Sin ventas entregadas pendientes en el período." />
                    @endforelse
                </tbody>
            </x-table>
        </section>
        <section class="card card-flush" aria-labelledby="preview-returns-title">
            <div class="card-header"><h2 id="preview-returns-title">Devoluciones ({{ $preview['returns_count'] }})</h2></div>
            <x-table class="table-compact">
                <thead>
                    <tr>
                        <th>Venta</th>
                        <th class="num" title="Costo de los productos devueltos">COGS</th>
                        <th class="num" title="Costo de envío y comisión COD del courier">Envío/COD</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($preview['returns'] as $sale)
                        <tr>
                            <td>
                                <a class="cell-title" href="{{ route('sales.sales.show', $sale) }}">{{ $sale->number }}</a>
                                <span class="cell-sub">{{ optional($sale->status_changed_at ?? $sale->sold_at)->format('d/m/Y') }}</span>
                            </td>
                            <td class="num"><x-money :value="$sale->cogs_total" /></td>
                            <td class="num"><x-money :value="$sale->carrierCostTotal()" /></td>
                        </tr>
                    @empty
                        <x-empty :colspan="3" title="Sin devoluciones pendientes en el período." />
                    @endforelse
                </tbody>
            </x-table>
        </section>
    </div>
@endif

<script>
(() => {
    const period = document.getElementById('period_type');
    const anchor = document.getElementById('anchor-field');
    const fromField = document.getElementById('from-field');
    const toField = document.getElementById('to-field');
    const syncPeriod = () => {
        const custom = period?.value === 'custom';
        if (anchor) anchor.style.display = custom ? 'none' : '';
        if (fromField) fromField.style.display = custom ? '' : 'none';
        if (toField) toField.style.display = custom ? '' : 'none';
    };
    period?.addEventListener('change', syncPeriod);
    syncPeriod();

    const card = document.getElementById('offset-card');
    if (!card) return;

    const moneyFmt = (n) => window.crmMoney(n);

    const maxApply = parseFloat(card.dataset.maxApply || '0');
    const amountDue = parseFloat(card.dataset.amountDue || '0');
    const hidden = document.getElementById('apply_to_consignments_hidden');
    const customField = document.getElementById('custom-offset-field');
    const customInput = document.getElementById('custom_apply_amount');
    const appliedLabel = document.getElementById('offset-applied-label');
    const cashLabel = document.getElementById('offset-cash-label');
    const confirmApplied = document.getElementById('confirm-applied');
    const confirmCash = document.getElementById('confirm-cash');
    const confirmBtn = document.getElementById('confirm-settle-btn');
    const planWrap = document.getElementById('planned-allocations-wrap');
    const planBody = document.getElementById('planned-allocations-body');
    let planRows = [];
    try {
        planRows = JSON.parse(planBody?.dataset?.rows || '[]');
    } catch (_) {
        planRows = [];
    }

    const planForAmount = (amount) => {
        let remaining = Math.round(amount * 100) / 100;
        const out = [];
        planRows.forEach((row) => {
            if (remaining <= 0.009) return;
            const bal = Number(row.balance || 0);
            const take = Math.min(bal, remaining);
            if (take > 0.009) {
                out.push({ ...row, amount: Math.round(take * 100) / 100 });
                remaining = Math.round((remaining - take) * 100) / 100;
            }
        });
        // If custom amount exceeds the precomputed plan rows total, keep what we have;
        // server will re-plan on submit.
        return out;
    };

    const renderPlan = (amount) => {
        if (!planBody || !planWrap) return;
        if (amount <= 0.009) {
            planWrap.style.display = 'none';
            return;
        }
        planWrap.style.display = '';
        const rows = planForAmount(amount);
        planBody.innerHTML = rows.map((row) => (
            `<tr><td>${row.number}</td><td class="num">${moneyFmt(row.balance)}</td><td class="num strong">${moneyFmt(row.amount)}</td></tr>`
        )).join('') || '<tr><td colspan="3" class="empty">Sin filas para ese monto.</td></tr>';
    };

    const syncOffset = () => {
        const mode = document.querySelector('[data-offset-mode]:checked')?.value || 'auto';
        if (customField) customField.style.display = mode === 'custom' ? '' : 'none';

        let applied = 0;
        if (mode === 'auto') applied = maxApply;
        else if (mode === 'none') applied = 0;
        else {
            applied = parseFloat(customInput?.value || '0');
            if (!(applied >= 0)) applied = 0;
            if (applied > maxApply) applied = maxApply;
        }
        applied = Math.round(applied * 100) / 100;
        const cash = Math.round(Math.max(0, amountDue - applied) * 100) / 100;

        if (hidden) hidden.value = applied.toFixed(2);
        if (appliedLabel) appliedLabel.textContent = moneyFmt(applied);
        if (cashLabel) cashLabel.textContent = moneyFmt(cash);
        if (confirmApplied) confirmApplied.textContent = moneyFmt(applied);
        if (confirmCash) confirmCash.textContent = moneyFmt(cash);
        if (confirmBtn) {
            confirmBtn.textContent = applied > 0.009
                ? `Confirmar · compensar ${moneyFmt(applied)} en consignaciones`
                : `Confirmar liquidación · ${moneyFmt(amountDue)} (sin compensar)`;
        }
        renderPlan(mode === 'auto' ? maxApply : applied);
    };

    document.querySelectorAll('[data-offset-mode]').forEach((el) => {
        el.addEventListener('change', syncOffset);
    });
    customInput?.addEventListener('input', syncOffset);
    syncOffset();
})();
</script>
@endsection
