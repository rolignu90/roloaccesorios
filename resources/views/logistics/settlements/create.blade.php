@extends('layouts.app')

@section('title', 'Nueva liquidación logística')

@section('content')
<x-page-header title="Liquidar empresa logística" :back="route('logistics.settlements.index')" back-label="Historial">
    <p class="page-header-sub">Envíos <strong>entregados</strong> (pagan COD) y <strong>devoluciones</strong> (se descuenta el flete) · semanal o mensual</p>
</x-page-header>

@if ($errors->any())
    <x-alert tone="danger">{{ $errors->first() }}</x-alert>
@endif
@if ($error)
    <x-alert tone="danger">{{ $error }}</x-alert>
@endif

<form class="card filter-card" method="GET" action="{{ route('logistics.settlements.create') }}" aria-label="Calcular liquidación">
    <div class="filters">
        <x-field label="Empresa" for="logistics_client_id" :required="true" class="filter-wide">
            <select id="logistics_client_id" name="logistics_client_id" required>
                <option value="">—</option>
                @foreach ($clients as $client)
                    <option value="{{ $client->id }}" @selected((int) $clientId === (int) $client->id)>
                        {{ $client->code }} — {{ $client->name }}
                    </option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Período" for="period_type" :required="true">
            <select id="period_type" name="period_type" required data-no-search>
                <option value="week" @selected($periodType === 'week')>Semanal</option>
                <option value="month" @selected($periodType === 'month')>Mensual</option>
                <option value="custom" @selected($periodType === 'custom')>Personalizado</option>
            </select>
        </x-field>
        <x-field label="Fecha de referencia" for="anchor_date" id="anchor-field">
            <input id="anchor_date" type="date" name="anchor_date" value="{{ $anchorDate }}">
        </x-field>
        {{-- display:none inicial: el script de abajo alterna estos campos con style.display según el período. --}}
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
    @php $amountDue = (float) $preview['amount_due']; @endphp
    <div class="kpis">
        <x-kpi label="Empresa" :value="$preview['client']->name" />
        <x-kpi label="Período" :value="$preview['period_from']->format('d/m/Y').' – '.$preview['period_to']->format('d/m/Y')" />
        <x-kpi label="Entregados" :value="$preview['shipments_count']" />
        <x-kpi label="Devoluciones" :value="$preview['returns_count']" />
        @if ($amountDue < 0)
            <x-kpi label="La empresa te debe" :value="money(abs($amountDue))" tone="danger" />
        @else
            <x-kpi label="A pagar a la empresa" :value="money($amountDue)" accent />
        @endif
    </div>

    <div class="grid-main-side mb-4">
        <div class="stack">
            @if ($preview['shipments']->isNotEmpty())
                <div class="card card-flush">
                    <div class="card-header"><h2>Envíos entregados</h2></div>
                    <x-table class="table-compact">
                        <thead>
                            <tr>
                                <th>Número</th>
                                <th>Destinatario</th>
                                <th class="num">COD</th>
                                <th class="num">Comisión {{ courier_name() }}</th>
                                <th class="num">Flete</th>
                                <th class="num">Tu comisión</th>
                                <th class="num" title="COD − comisión − flete − tu comisión">A pagar</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['shipments'] as $shipment)
                                <tr>
                                    <td class="strong nowrap">{{ $shipment->number }}</td>
                                    <td>{{ $shipment->recipient_name }}</td>
                                    <td class="num"><x-money :value="$shipment->collect_amount" /></td>
                                    <td class="num"><x-money :value="$shipment->carrier_commission_amount" /></td>
                                    <td class="num"><x-money :value="$shipment->carrier_shipping_cost" /></td>
                                    <td class="num"><x-money :value="$shipment->service_commission" /></td>
                                    <td class="num strong"><x-money :value="$shipment->payable_to_client" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="2">Total entregados</td>
                                <td class="num"><x-money :value="$preview['collect_total']" /></td>
                                <td class="num"><x-money :value="$preview['carrier_commission_total']" /></td>
                                <td class="num"><x-money :value="$preview['delivered_shipping_total']" /></td>
                                <td class="num"><x-money :value="$preview['service_commission_total']" /></td>
                                <td class="num"><x-money :value="$preview['delivered_due']" /></td>
                            </tr>
                        </tfoot>
                    </x-table>
                </div>
            @endif

            @if ($preview['returns']->isNotEmpty())
                <div class="card card-flush">
                    <div class="card-header">
                        <h2>Devoluciones</h2>
                        <span class="muted">No pagan COD · se descuenta el flete</span>
                    </div>
                    <x-table class="table-compact">
                        <thead>
                            <tr>
                                <th>Número</th>
                                <th>Destinatario</th>
                                <th class="num">COD original</th>
                                <th class="num">Flete perdido</th>
                                <th class="num">A pagar</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['returns'] as $shipment)
                                <tr>
                                    <td class="strong nowrap">{{ $shipment->number }}</td>
                                    <td>{{ $shipment->recipient_name }}</td>
                                    <td class="num"><x-money :value="$shipment->collect_amount" muted /></td>
                                    <td class="num"><x-money :value="$shipment->carrier_shipping_cost" /></td>
                                    <td class="num strong"><x-money :value="-1 * (float) $shipment->carrier_shipping_cost" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3">Total devoluciones</td>
                                <td class="num"><x-money :value="$preview['return_shipping_total']" /></td>
                                <td class="num"><x-money :value="-1 * (float) $preview['return_shipping_total']" /></td>
                            </tr>
                        </tfoot>
                    </x-table>
                </div>
            @endif
        </div>

        <div class="stack sticky-side">
            <section class="card" aria-labelledby="settlement-summary-heading">
                <div class="card-header"><h2 id="settlement-summary-heading">Resumen</h2></div>
                <p class="muted small mt-0">{{ $preview['formula'] }}</p>
                <dl class="summary">
                    <div><dt>COD entregados</dt><dd>{{ money($preview['collect_total']) }}</dd></div>
                    <div><dt>− Comisión {{ courier_name() }}</dt><dd>{{ money($preview['carrier_commission_total']) }}</dd></div>
                    <div><dt>− Flete entregados</dt><dd>{{ money($preview['delivered_shipping_total']) }}</dd></div>
                    <div><dt>− Tu comisión</dt><dd>{{ money($preview['service_commission_total']) }}</dd></div>
                    <div><dt>= Entregados</dt><dd>{{ money($preview['delivered_due']) }}</dd></div>
                    <div><dt>− Flete perdido en devoluciones ({{ $preview['returns_count'] }})</dt><dd>{{ money($preview['return_shipping_total']) }}</dd></div>
                    <div class="summary-total">
                        <dt>= {{ $amountDue < 0 ? 'La empresa te debe' : 'A pagar' }}</dt>
                        <dd @class(['text-danger' => $amountDue < 0])>{{ money(abs($amountDue)) }}</dd>
                    </div>
                </dl>
            </section>

            <section class="card" aria-labelledby="settlement-confirm-heading">
                <div class="card-header"><h2 id="settlement-confirm-heading">Registrar pago</h2></div>
                <form method="POST" action="{{ route('logistics.settlements.store') }}">
                    @csrf
                    <input type="hidden" name="logistics_client_id" value="{{ $preview['client']->id }}">
                    <input type="hidden" name="period_type" value="{{ $preview['period_type'] }}">
                    <input type="hidden" name="period_from" value="{{ $preview['period_from']->toDateString() }}">
                    <input type="hidden" name="period_to" value="{{ $preview['period_to']->toDateString() }}">

                    <x-field label="Fecha de pago" for="paid_at">
                        <input id="paid_at" type="datetime-local" name="paid_at" value="{{ old('paid_at', now()->format('Y-m-d\\TH:i')) }}">
                    </x-field>
                    <x-field label="Método de pago" for="payment_method">
                        <input id="payment_method" type="text" name="payment_method" value="{{ old('payment_method') }}" placeholder="Transferencia, efectivo…">
                    </x-field>
                    <x-field label="Notas" for="notes">
                        <textarea id="notes" name="notes">{{ old('notes') }}</textarea>
                    </x-field>
                    <button class="btn w-full" type="submit" @disabled($preview['shipments_count'] === 0 && $preview['returns_count'] === 0)>
                        Confirmar liquidación · {{ $preview['amount_due'] < 0 ? 'te deben '.money(abs($preview['amount_due'])) : money($preview['amount_due']) }}
                    </button>
                </form>
            </section>
        </div>
    </div>
@endif

<script>
(() => {
    const period = document.getElementById('period_type');
    const anchor = document.getElementById('anchor-field');
    const from = document.getElementById('from-field');
    const to = document.getElementById('to-field');
    const toggle = () => {
        const custom = period.value === 'custom';
        anchor.style.display = custom ? 'none' : '';
        from.style.display = custom ? '' : 'none';
        to.style.display = custom ? '' : 'none';
    };
    period?.addEventListener('change', toggle);
    toggle();
})();
</script>
@endsection
