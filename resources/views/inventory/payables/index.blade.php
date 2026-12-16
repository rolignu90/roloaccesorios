@extends('layouts.app')

@section('title', 'Cuentas por pagar')

@section('content')
<x-page-header title="Cuentas por pagar" subtitle="Compras (entradas de stock) vs pagos a proveedores">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.stock.create') }}">Entrada de stock</a>
        <a class="btn" href="{{ route('inventory.payables.create') }}">Registrar pago</a>
    </x-slot:actions>
</x-page-header>

<div class="kpis">
    <x-kpi label="Comprado" :value="money($totalPurchased)" hint="Costo de compra de los lotes recibidos" />
    <x-kpi label="Pagado" :value="money($totalPaid)" hint="Pagos aplicados a esos lotes" tone="ok" />
    <x-kpi label="Adeudado" :value="money($totalBalance)" hint="Comprado − pagado" :tone="$totalBalance > 0.009 ? 'warn' : null" accent />
</div>

<div class="card card-flush">
    <div class="card-header">
        <h2>Saldo por proveedor</h2>
        <span class="muted">{{ $rows->count() }} proveedor(es)</span>
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Proveedor</th>
                <th class="num" title="Costo de compra de los lotes recibidos del proveedor">Comprado</th>
                <th class="num" title="Pagos aplicados a los lotes del proveedor">Pagado</th>
                <th class="num" title="Comprado − pagado">Saldo pendiente</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>
                        <a class="cell-title" href="{{ route('inventory.payables.show', $row->supplier) }}">{{ $row->supplier->name }}</a>
                        <span class="cell-sub">{{ $row->supplier->code }}</span>
                    </td>
                    <td class="num"><x-money :value="$row->purchased" /></td>
                    <td class="num"><x-money :value="$row->paid" /></td>
                    <td class="num strong">
                        <x-money :value="$row->balance" :muted="$row->balance <= 0.009" />
                    </td>
                    <td class="actions-cell">
                        <div class="cluster">
                            @if ($row->balance > 0.009)
                                <form method="POST" action="{{ route('inventory.payables.pay-full', $row->supplier) }}"
                                      onsubmit="return confirm('¿Pagar completo {{ money($row->balance) }} a {{ $row->supplier->name }}?')">
                                    @csrf
                                    <button class="btn btn-sm" type="submit">Pagar completo</button>
                                </form>
                                <a class="btn btn-sm btn-secondary" href="{{ route('inventory.payables.create', ['supplier_id' => $row->supplier->id]) }}">Pago parcial</a>
                            @endif
                            <a class="btn btn-sm btn-ghost" href="{{ route('inventory.payables.show', $row->supplier) }}">Ver</a>
                        </div>
                    </td>
                </tr>
            @empty
                <x-empty :colspan="5" title="Sin compras registradas aún">Las entradas de stock con proveedor aparecen aquí.</x-empty>
            @endforelse
        </tbody>
        @if ($rows->isNotEmpty())
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td class="num"><x-money :value="$totalPurchased" /></td>
                    <td class="num"><x-money :value="$totalPaid" /></td>
                    <td class="num"><x-money :value="$totalBalance" /></td>
                    <td></td>
                </tr>
            </tfoot>
        @endif
    </x-table>
</div>
@endsection
