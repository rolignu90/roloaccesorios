@extends('layouts.app')

@section('title', 'Liquidar consignatario')

@section('content')
<x-page-header title="Liquidar consignatario" subtitle="Varias entregas en un solo pago (vendedor o cliente). Montos con IVA.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('consignments.dashboard') }}">Dashboard</a>
        <a class="btn btn-secondary" href="{{ route('consignments.index') }}">Listado</a>
    </x-slot:actions>
</x-page-header>

@if ($errors->has('settle') || $errors->has('allocations'))
    <x-alert tone="danger">
        {{ $errors->first('settle') ?: $errors->first('allocations') }}
    </x-alert>
@endif

<form class="card filter-card" method="GET" action="{{ route('consignments.settle') }}" id="party-picker" aria-label="Elegir consignatario">
    <div class="filters">
        <x-field label="Tipo" for="party_type" required>
            <select id="party_type" name="party_type" required data-no-search>
                <option value="">—</option>
                <option value="seller" @selected($partyType === 'seller')>Vendedor</option>
                <option value="customer" @selected($partyType === 'customer')>Cliente</option>
            </select>
        </x-field>
        <div class="field filter-wide" id="seller-field" @style(['display:none' => $partyType === 'customer'])>
            <label for="seller_id">Vendedor</label>
            <select id="seller_id" name="seller_id">
                <option value="">—</option>
                @foreach ($sellers as $seller)
                    <option value="{{ $seller->id }}" @selected((int) $sellerId === (int) $seller->id)>
                        {{ $seller->code }} — {{ $seller->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="field filter-wide" id="customer-field" @style(['display:none' => $partyType === 'seller' || ! $partyType])>
            <label for="customer_id">Cliente</label>
            <select id="customer_id" name="customer_id">
                <option value="">—</option>
                @foreach ($customers as $customer)
                    <option value="{{ $customer->id }}" @selected((int) $customerId === (int) $customer->id)>
                        {{ $customer->code }} — {{ $customer->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="filters-actions">
            <button class="btn" type="submit">Ver entregas</button>
        </div>
    </div>
</form>

@if ($partyType && ($sellerId || $customerId))
    <div class="kpis">
        <x-kpi label="Consignatario" :value="$partyName ?? '—'" />
        <x-kpi label="Entregas con saldo" :value="$openConsignments->count()" />
        <x-kpi label="Saldo total" :value="money($totalBalance)" tone="danger" hint="Suma de saldos adeudados" accent />
    </div>

    @if ($openConsignments->isEmpty())
        <div class="card">
            <x-empty title="Sin saldo pendiente">No hay entregas abiertas o parciales con saldo para este consignatario.</x-empty>
        </div>
    @else
        <form method="POST" action="{{ route('consignments.settle.store') }}" id="settle-form">
            @csrf
            <input type="hidden" name="party_type" value="{{ $partyType }}">
            @if ($partyType === 'seller')
                <input type="hidden" name="seller_id" value="{{ $sellerId }}">
            @else
                <input type="hidden" name="customer_id" value="{{ $customerId }}">
            @endif

            <div class="card mb-4">
                <div class="grid-main-side">
                    <x-field label="Monto total a aplicar (opcional)" for="apply_total" class="mb-0">
                        <input id="apply_total" type="number" min="0.01" step="0.01" value="{{ number_format($totalBalance, 2, '.', '') }}" placeholder="Ej. {{ number_format($totalBalance, 2, '.', '') }}">
                        <div class="cluster mt-2">
                            <button class="btn" type="button" id="btn-apply-fifo">Aplicar monto (auto)</button>
                            <button class="btn btn-secondary" type="button" id="btn-fill-balances">Llenar todos los saldos</button>
                            <button class="btn btn-ghost" type="button" id="btn-clear">Limpiar</button>
                        </div>
                        <span class="field-hint">
                            Escribe el monto total y pulsa <strong>Aplicar monto (auto)</strong>: se reparte solo en las entregas más antiguas.
                            O usa <strong>Llenar todos los saldos</strong> para pagar todo.
                        </span>
                    </x-field>
                    <div class="kpi kpi-accent">
                        <span class="kpi-label">Total a liquidar</span>
                        <strong class="kpi-value" id="settle-total-display" aria-live="polite">{{ money(0) }}</strong>
                        <span class="kpi-hint">Suma de los montos marcados, con IVA</span>
                    </div>
                </div>
            </div>

            <div class="card card-flush mb-4">
                <div class="card-header"><h2>Entregas con saldo</h2></div>
                <x-table>
                    <thead>
                        <tr>
                            <th>
                                <input type="checkbox" id="select-all" checked title="Seleccionar todas" aria-label="Seleccionar todas">
                            </th>
                            <th>Número</th>
                            <th>Entrega</th>
                            <th>Estado</th>
                            <th class="num" title="Saldo adeudado de la entrega, con IVA">Saldo</th>
                            <th class="num">Monto a pagar</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($openConsignments as $index => $consignment)
                            @php
                                $balance = (float) $consignment->balance_with_vat;
                                $oldAmount = old('allocations.'.$index.'.amount', number_format($balance, 2, '.', ''));
                                $oldSelected = old('allocations.'.$index.'.selected', '1');
                            @endphp
                            <tr data-balance="{{ number_format($balance, 2, '.', '') }}">
                                <td>
                                    <input type="hidden" name="allocations[{{ $index }}][consignment_id]" value="{{ $consignment->id }}">
                                    <input
                                        type="checkbox"
                                        class="row-select"
                                        name="allocations[{{ $index }}][selected]"
                                        value="1"
                                        aria-label="Incluir {{ $consignment->number }}"
                                        @checked($oldSelected)
                                    >
                                </td>
                                <td>
                                    <a class="cell-title" href="{{ route('consignments.show', $consignment) }}" target="_blank">{{ $consignment->number }}</a>
                                </td>
                                <td class="nowrap">{{ $consignment->delivered_at?->format('d/m/Y') }}</td>
                                <td>@include('consignments._status')</td>
                                <td class="num"><x-money :value="$balance" /></td>
                                <td class="num">
                                    <input
                                        type="number"
                                        class="row-amount w-auto"
                                        name="allocations[{{ $index }}][amount]"
                                        min="0"
                                        max="{{ number_format($balance, 2, '.', '') }}"
                                        step="0.01"
                                        value="{{ $oldAmount }}"
                                        aria-label="Monto a pagar {{ $consignment->number }}"
                                    >
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-table>
            </div>

            <div class="card">
                <h2 class="form-section-title">Pago</h2>
                <div class="grid-2">
                    <x-field label="Fecha del pago" for="paid_at" required>
                        <input id="paid_at" type="datetime-local" name="paid_at" value="{{ old('paid_at', now()->format('Y-m-d\\TH:i')) }}" required>
                    </x-field>
                    <x-field label="Método" for="method" required>
                        <select id="method" name="method" required data-no-search>
                            @foreach ($paymentMethods as $key => $label)
                                <option value="{{ $key }}" @selected(old('method', 'cash') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </x-field>
                </div>
                <x-field label="Notas" for="notes" class="mb-0">
                    <input id="notes" type="text" name="notes" value="{{ old('notes', 'Liquidación múltiple') }}" maxlength="2000">
                </x-field>
                <div class="form-actions">
                    <button class="btn" type="submit" id="settle-submit">Registrar liquidación</button>
                </div>
            </div>
        </form>
    @endif
@else
    <div class="card">
        <x-empty title="Elige un consignatario">Elige vendedor o cliente y pulsa «Ver entregas».</x-empty>
    </div>
@endif

<script>
(() => {
    const partyType = document.getElementById('party_type');
    const sellerField = document.getElementById('seller-field');
    const customerField = document.getElementById('customer-field');
    const sellerSelect = document.getElementById('seller_id');
    const customerSelect = document.getElementById('customer_id');

    function syncPartyFields() {
        const type = partyType?.value;
        if (sellerField) sellerField.style.display = type === 'seller' ? '' : 'none';
        if (customerField) customerField.style.display = type === 'customer' ? '' : 'none';
        if (type !== 'seller' && sellerSelect) sellerSelect.value = '';
        if (type !== 'customer' && customerSelect) customerSelect.value = '';
    }

    partyType?.addEventListener('change', syncPartyFields);

    const form = document.getElementById('settle-form');
    if (!form) return;

    const rows = () => Array.from(form.querySelectorAll('tbody tr[data-balance]'));
    const moneyFmt = (n) => window.crmMoney(n);

    function updateTotal() {
        let total = 0;
        rows().forEach((tr) => {
            const selected = tr.querySelector('.row-select')?.checked;
            const amount = parseFloat(tr.querySelector('.row-amount')?.value || '0');
            if (selected && amount > 0) total += amount;
        });
        const el = document.getElementById('settle-total-display');
        if (el) el.textContent = moneyFmt(Math.round(total * 100) / 100);
    }

    function setRow(tr, selected, amount) {
        const cb = tr.querySelector('.row-select');
        const input = tr.querySelector('.row-amount');
        if (cb) cb.checked = selected;
        if (input) {
            input.value = selected ? (Math.round(amount * 100) / 100).toFixed(2) : '0.00';
            input.disabled = !selected;
        }
    }

    document.getElementById('select-all')?.addEventListener('change', (e) => {
        const on = e.target.checked;
        rows().forEach((tr) => {
            const bal = parseFloat(tr.dataset.balance || '0');
            setRow(tr, on, on ? bal : 0);
        });
        updateTotal();
    });

    document.getElementById('btn-fill-balances')?.addEventListener('click', () => {
        rows().forEach((tr) => {
            const bal = parseFloat(tr.dataset.balance || '0');
            setRow(tr, true, bal);
        });
        const all = document.getElementById('select-all');
        if (all) all.checked = true;
        updateTotal();
    });

    document.getElementById('btn-clear')?.addEventListener('click', () => {
        rows().forEach((tr) => setRow(tr, false, 0));
        const all = document.getElementById('select-all');
        if (all) all.checked = false;
        updateTotal();
    });

    document.getElementById('btn-apply-fifo')?.addEventListener('click', () => {
        let remaining = parseFloat(document.getElementById('apply_total')?.value || '0');
        if (!(remaining > 0)) {
            alert('Indica un monto total a aplicar.');
            return;
        }
        rows().forEach((tr) => setRow(tr, false, 0));
        rows().forEach((tr) => {
            if (remaining <= 0.009) return;
            const bal = parseFloat(tr.dataset.balance || '0');
            const take = Math.min(bal, remaining);
            if (take > 0.009) {
                setRow(tr, true, take);
                remaining = Math.round((remaining - take) * 100) / 100;
            }
        });
        updateTotal();
    });

    form.addEventListener('change', (e) => {
        if (e.target.classList.contains('row-select')) {
            const tr = e.target.closest('tr');
            const bal = parseFloat(tr?.dataset.balance || '0');
            if (e.target.checked) {
                const input = tr.querySelector('.row-amount');
                if (input && !(parseFloat(input.value) > 0)) input.value = bal.toFixed(2);
                if (input) input.disabled = false;
            } else {
                const input = tr.querySelector('.row-amount');
                if (input) {
                    input.value = '0.00';
                    input.disabled = true;
                }
            }
            updateTotal();
        }
        if (e.target.classList.contains('row-amount')) updateTotal();
    });

    form.addEventListener('input', (e) => {
        if (e.target.classList.contains('row-amount')) updateTotal();
    });

    form.addEventListener('submit', (e) => {
        let total = 0;
        let count = 0;
        rows().forEach((tr) => {
            const selected = tr.querySelector('.row-select')?.checked;
            const amount = parseFloat(tr.querySelector('.row-amount')?.value || '0');
            if (selected && amount > 0) {
                count += 1;
                total += amount;
            }
        });
        if (count === 0) {
            e.preventDefault();
            alert('Selecciona al menos una entrega con monto.');
            return;
        }
        if (!confirm(`¿Registrar liquidación de ${count} entrega(s) por ${moneyFmt(total)}?`)) {
            e.preventDefault();
        }
    });

    rows().forEach((tr) => {
        const cb = tr.querySelector('.row-select');
        const input = tr.querySelector('.row-amount');
        if (input && cb && !cb.checked) input.disabled = true;
    });
    updateTotal();
})();
</script>
@endsection
