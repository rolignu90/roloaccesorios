@extends('layouts.app')

@section('title', 'Caja '.$session->number)

@section('content')
@php
    $methodLabels = config('sales.payment_methods');
    $diff = (float) $session->difference;
@endphp
<x-page-header :title="'Caja '.$session->number.($session->store ? ' · '.$session->store->name : '')" :back="route('store.cash.index')" back-label="Caja">
    <p class="page-header-sub">
        @if ($session->isOpen())
            <x-badge tone="ok">Abierta</x-badge>
        @else
            <x-badge tone="neutral">Cerrada</x-badge>
        @endif
        Apertura {{ $session->opened_at->format('d/m/Y H:i') }}{{ $session->opened_by ? ' por '.$session->opened_by : '' }}
        @if ($session->cashier) · Cajero: <strong>{{ $session->cashier->name }}</strong>@endif
        @if ($session->closed_at)
            · Cierre {{ $session->closed_at->format('d/m/Y H:i') }}{{ $session->closed_by ? ' por '.$session->closed_by : '' }}
        @endif
    </p>
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('store.cash.report', $session) }}" target="_blank">Imprimir corte</a>
        <a class="btn btn-secondary" href="{{ route('store.cash.index') }}">Historial</a>
        @if ($session->isOpen())
            <a class="btn" href="{{ route('store.pos') }}">Punto de venta</a>
        @endif
    </x-slot:actions>
</x-page-header>

<div class="kpis">
    <x-kpi label="Total vendido" :value="money($summary['sales_total'])" :hint="$summary['sales_count'].' ventas, todas las formas de pago'" />
    <x-kpi label="Efectivo esperado" :value="money($summary['expected_cash'])" hint="Lo que debe haber en la gaveta" accent />
    @unless ($session->isOpen())
        <x-kpi label="Efectivo contado" :value="money($session->counted_cash)" />
        <x-kpi label="Diferencia" :value="abs($diff) < 0.01 ? 'Cuadrada' : ($diff > 0 ? 'Sobrante +' : 'Faltante −').money(abs($diff))" :tone="abs($diff) < 0.01 ? 'ok' : ($diff > 0 ? 'warn' : 'danger')" hint="Contado − esperado" />
    @endunless
</div>

<div class="grid-main-side mb-4">
    <section class="card m-0" aria-labelledby="cash-summary-title">
        <div class="card-header"><h2 id="cash-summary-title">Resumen</h2></div>
        <dl class="summary">
            <div><dt>Fondo inicial</dt><dd><x-money :value="$session->opening_amount" /></dd></div>
            @foreach (['cash', 'card', 'transfer', 'other'] as $method)
                @continue($method === 'other' && $summary['by_method']['other'] <= 0)
                <div>
                    <dt>Ventas {{ strtolower($methodLabels[$method] ?? 'otros') }}</dt>
                    <dd><x-money :value="$summary['by_method'][$method]" /></dd>
                </div>
            @endforeach
            <div><dt>Entradas de efectivo</dt><dd class="text-ok">+{{ money($summary['cash_in_total']) }}</dd></div>
            <div><dt>Salidas de efectivo</dt><dd class="text-warn">−{{ money($summary['cash_out_total']) }}</dd></div>
            <div class="summary-total"><dt>Total vendido ({{ $summary['sales_count'] }})</dt><dd><x-money :value="$summary['sales_total']" /></dd></div>
            <div class="summary-total"><dt title="Fondo inicial + ventas en efectivo + entradas − salidas">Efectivo esperado en caja</dt><dd><x-money :value="$summary['expected_cash']" /></dd></div>
            @unless ($session->isOpen())
                <div><dt>Efectivo contado</dt><dd><x-money :value="$session->counted_cash" /></dd></div>
                <div>
                    <dt><strong>Diferencia</strong></dt>
                    <dd>
                        @if (abs($diff) < 0.01)
                            <x-badge tone="ok">Cuadrada</x-badge>
                        @else
                            <x-badge :tone="$diff > 0 ? 'warn' : 'danger'">{{ $diff > 0 ? 'Sobrante +' : 'Faltante −' }}{{ money(abs($diff)) }}</x-badge>
                        @endif
                    </dd>
                </div>
            @endunless
        </dl>
        <p class="field-hint mt-4 mb-0">Efectivo esperado = fondo inicial + ventas en efectivo + entradas − salidas. Tarjeta y transferencia no entran a la gaveta.</p>
        @if ($session->closing_notes)
            <p class="mt-3 mb-0"><strong>Nota de cierre:</strong> {{ $session->closing_notes }}</p>
        @endif
    </section>

    @if ($session->isOpen())
        <div class="stack">
            <section class="card" id="cajero" aria-labelledby="cash-cashier-title">
                <div class="card-header"><h2 id="cash-cashier-title">Cajero</h2></div>
                <form method="POST" action="{{ route('store.cash.cashier', $session) }}">
                    @csrf
                    @method('PATCH')
                    <x-field label="Vendedor a cargo de la caja" for="cashier_id" hint="Las ventas nuevas saldrán a nombre del cajero por defecto; en el punto de venta se puede elegir otro vendedor.">
                        <select id="cashier_id" name="cashier_id">
                            <option value="">— Sin cajero —</option>
                            @foreach ($sellers as $seller)
                                <option value="{{ $seller->id }}" @selected($session->cashier_id === $seller->id)>{{ $seller->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <button class="btn btn-secondary w-full" type="submit">Cambiar cajero</button>
                </form>
            </section>

            <section class="card" aria-labelledby="cash-movement-title">
                <div class="card-header"><h2 id="cash-movement-title">Entrada / salida de efectivo</h2></div>
                <form method="POST" action="{{ route('store.cash.movements.store', $session) }}">
                    @csrf
                    <div class="grid-2">
                        <x-field label="Tipo" for="type">
                            <select id="type" name="type" data-no-search>
                                <option value="out">Salida (pago, retiro)</option>
                                <option value="in">Entrada (cambio, depósito)</option>
                            </select>
                        </x-field>
                        <x-field label="Monto" for="amount">
                            <input id="amount" type="number" step="0.01" min="0.01" name="amount" required>
                        </x-field>
                    </div>
                    <x-field label="Motivo" for="reason" required>
                        <input id="reason" type="text" name="reason" maxlength="255" required placeholder="Ej. compra de bolsas, retiro para depósito">
                    </x-field>
                    <button class="btn btn-secondary w-full" type="submit">Registrar movimiento</button>
                </form>
            </section>

            <section class="card" aria-labelledby="cash-close-title">
                <div class="card-header"><h2 id="cash-close-title">Cerrar caja (corte)</h2></div>
                <form method="POST" action="{{ route('store.cash.close', $session) }}" onsubmit="return confirm('¿Cerrar la caja? Ya no se podrán registrar ventas en ella.')">
                    @csrf
                    <div class="field">
                        <label for="counted_cash" class="required">Efectivo contado en gaveta</label>
                        <input id="counted_cash" type="number" step="0.01" min="0" name="counted_cash" value="{{ old('counted_cash') }}" required>
                        <span class="field-hint">Esperado: {{ money($summary['expected_cash']) }} · <span id="close-diff" class="strong"></span></span>
                    </div>
                    <x-field label="Cerrado por" for="closed_by_member_id" required>
                        @php $closerDefault = (int) old('closed_by_member_id', $team->contains('id', auth()->id()) ? auth()->id() : $team->firstWhere('seller_id', $session->cashier_id)?->id); @endphp
                        <select id="closed_by_member_id" name="closed_by_member_id" required>
                            <option value="">— Selecciona —</option>
                            @foreach ($team as $member)
                                <option value="{{ $member->id }}" @selected($closerDefault === $member->id)>
                                    {{ $member->name }}@if ($session->cashier_id && $member->seller_id === $session->cashier_id) (cajero de esta caja)@endif
                                </option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field label="Nota" for="closing_notes">
                        <input id="closing_notes" type="text" name="closing_notes" value="{{ old('closing_notes') }}" maxlength="1000">
                    </x-field>
                    <button class="btn btn-danger w-full" type="submit">Cerrar caja</button>
                </form>
                <script>
                (() => {
                    const expected = {{ json_encode((float) $summary['expected_cash']) }};
                    const input = document.getElementById('counted_cash');
                    const out = document.getElementById('close-diff');
                    const update = () => {
                        if (input.value === '') { out.textContent = ''; return; }
                        const d = Math.round((parseFloat(input.value) - expected) * 100) / 100;
                        out.textContent = Math.abs(d) < 0.01 ? 'Cuadrada' : (d > 0 ? `Sobrante ${window.crmMoney(d)}` : `Faltante ${window.crmMoney(Math.abs(d))}`);
                        out.style.color = Math.abs(d) < 0.01 ? 'var(--ok)' : 'var(--danger)';
                    };
                    input.addEventListener('input', update);
                    update();
                })();
                </script>
            </section>
        </div>
    @else
        <section class="card card-flush m-0" aria-labelledby="cash-movements-title">
            <div class="card-header"><h2 id="cash-movements-title">Movimientos de efectivo</h2></div>
            @include('store.cash._movements', ['movements' => $session->movements])
        </section>
    @endif
</div>

@if ($session->isOpen())
    <section class="card card-flush mb-4" aria-labelledby="cash-movements-title">
        <div class="card-header"><h2 id="cash-movements-title">Movimientos de efectivo</h2></div>
        @include('store.cash._movements', ['movements' => $session->movements])
    </section>
@endif

<section class="card card-flush" aria-labelledby="cash-sales-title">
    <div class="card-header"><h2 id="cash-sales-title">Ventas de esta caja</h2></div>
    <x-table>
        <thead>
            <tr>
                <th>Venta</th>
                <th>Hora</th>
                <th>Cliente</th>
                <th>Vendedor</th>
                <th>Pago</th>
                <th class="num" title="Productos con IVA + envío cobrado, menos descuento">Total cobrado</th>
                <th><span class="sr-only">Ticket</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($session->sales as $sale)
                @php $isVoided = $sale->status === \App\Models\Sale::STATUS_VOIDED; @endphp
                <tr @class(['row-muted' => $isVoided])>
                    <td>
                        <a class="cell-title mono" href="{{ route('sales.sales.show', $sale) }}">{{ $sale->number }}</a>
                        @if ($isVoided)<x-badge tone="neutral">Anulada</x-badge>@endif
                    </td>
                    <td class="nowrap">{{ $sale->sold_at?->format('H:i') }}<span class="cell-sub">{{ $sale->sold_at?->format('d/m/Y') }}</span></td>
                    <td>{{ $sale->customer?->name }}</td>
                    <td>{{ $sale->seller?->name }}</td>
                    <td>{{ $methodLabels[$sale->payment_method] ?? $sale->payment_method }}</td>
                    <td class="num"><x-money :value="$sale->total" :muted="$isVoided" /></td>
                    <td class="actions-cell"><a class="btn btn-sm btn-ghost" href="{{ route('store.sales.ticket', $sale) }}" target="_blank">Ticket</a></td>
                </tr>
            @empty
                <x-empty :colspan="7" title="Sin ventas en esta caja" />
            @endforelse
        </tbody>
    </x-table>
</section>
@endsection
