@extends('layouts.app')

@section('title', 'Proveedor '.$supplier->name)

@section('content')
<x-page-header :title="$supplier->code.' — '.$supplier->name" subtitle="Detalle de lotes y pagos" :back="route('inventory.payables.index')" backLabel="Cuentas por pagar">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.payables.index') }}">Volver</a>
        @if ($balance > 0.009)
            <a class="btn btn-secondary" href="{{ route('inventory.payables.create', ['supplier_id' => $supplier->id]) }}">Pago parcial</a>
            <form method="POST" action="{{ route('inventory.payables.pay-full', $supplier) }}"
                  onsubmit="return confirm('¿Pagar completo {{ money($balance) }} a {{ $supplier->name }}?')">
                @csrf
                <button class="btn" type="submit">Pagar completo ({{ money($balance) }})</button>
            </form>
        @endif
    </x-slot:actions>
</x-page-header>

<div class="kpis">
    <x-kpi label="Comprado" :value="money($purchased)" hint="Costo de compra de los lotes" />
    <x-kpi label="Pagado" :value="money($paid)" hint="Pagos aplicados a los lotes" tone="ok" />
    <x-kpi label="Adeudado" :value="money($balance)" hint="Comprado − pagado" :tone="$balance > 0.009 ? 'warn' : null" accent />
</div>

<section class="card card-flush mb-4" aria-labelledby="lots-title">
    <div class="card-header">
        <h2 id="lots-title">Lotes / compras</h2>
        <span class="muted">{{ $lots->count() }} lote(s)</span>
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Lote</th>
                <th>Producto</th>
                <th class="num">Cant.</th>
                <th class="num" title="Precio de compra por unidad">Costo unit.</th>
                <th class="num" title="Cantidad recibida × costo unitario">Costo del lote</th>
                <th class="num" title="Pagos aplicados a este lote">Pagado</th>
                <th class="num" title="Costo del lote − pagado">Saldo</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($lots as $lot)
                <tr>
                    <td class="nowrap">{{ $lot->received_at?->format('d/m/Y') }}</td>
                    <td class="mono nowrap">{{ $lot->lot_number }}</td>
                    <td>
                        <span class="cell-title">{{ $lot->product?->code }}</span>
                        <span class="cell-sub">{{ $lot->product?->name }}</span>
                    </td>
                    <td class="num">{{ (int) $lot->quantity_received }}</td>
                    <td class="num"><x-money :value="$lot->purchase_price" /></td>
                    <td class="num"><x-money :value="$lot->purchaseCost()" /></td>
                    <td class="num"><x-money :value="$lot->amount_paid" /></td>
                    <td class="num">
                        @if ($lot->balanceDue() > 0.009)
                            <x-badge tone="warn">{{ money($lot->balanceDue()) }}</x-badge>
                        @else
                            <x-badge tone="ok">Pagado</x-badge>
                        @endif
                    </td>
                </tr>
            @empty
                <x-empty :colspan="8" title="Sin lotes">Este proveedor aún no tiene entradas de stock.</x-empty>
            @endforelse
        </tbody>
        @if ($lots->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="5">Total</td>
                    <td class="num"><x-money :value="$purchased" /></td>
                    <td class="num"><x-money :value="$paid" /></td>
                    <td class="num" title="Comprado − pagado (igual al KPI Adeudado)"><x-money :value="$balance" /></td>
                </tr>
            </tfoot>
        @endif
    </x-table>
</section>

<section class="card card-flush" aria-labelledby="payments-title">
    <div class="card-header">
        <h2 id="payments-title">Pagos</h2>
        <span class="muted">{{ $payments->total() }} pago(s)</span>
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Fecha</th>
                <th class="num" title="Monto total del pago al proveedor">Monto pagado</th>
                <th>Método</th>
                <th>Referencia</th>
                <th>Aplicado a</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($payments as $payment)
                <tr>
                    <td class="nowrap">
                        {{ $payment->paid_at?->format('d/m/Y') }}
                        <span class="cell-sub">{{ $payment->paid_at?->format('H:i') }}</span>
                    </td>
                    <td class="num strong"><x-money :value="$payment->amount" /></td>
                    <td>{{ config('sales.payment_methods')[$payment->payment_method] ?? $payment->payment_method }}</td>
                    <td>{{ $payment->reference ?: '—' }}</td>
                    <td>
                        @foreach ($payment->allocations as $alloc)
                            <span class="cell-sub">
                                <span class="mono">{{ $alloc->inventoryLot?->lot_number }}</span>
                                ({{ $alloc->inventoryLot?->product?->code }})
                                · <span class="tabular">{{ money($alloc->amount) }}</span>
                            </span>
                        @endforeach
                    </td>
                </tr>
            @empty
                <x-empty :colspan="5" title="Sin pagos aún">Usa “Pago parcial” o “Pagar completo” para registrar uno.</x-empty>
            @endforelse
        </tbody>
    </x-table>
    @if ($payments->hasPages())
        <div class="card-footer">{{ $payments->links() }}</div>
    @endif
</section>
@endsection
