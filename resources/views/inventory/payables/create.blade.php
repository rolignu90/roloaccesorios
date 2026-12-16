@extends('layouts.app')

@section('title', 'Registrar pago a proveedor')

@section('content')
<x-page-header title="Registrar pago" subtitle="Se aplica a los lotes impagos del proveedor (FIFO, o los que marques)" :back="route('inventory.payables.index')" backLabel="Cuentas por pagar">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.payables.index') }}">Volver</a>
    </x-slot:actions>
</x-page-header>

<div class="card">
    <form method="POST" action="{{ route('inventory.payables.store') }}" id="supplier-payment-form">
        @csrf
        <section class="form-section">
            <h2 class="form-section-title">Pago</h2>
            <div class="grid-2">
                <x-field label="Proveedor" for="supplier_id" required hint="Al cambiarlo se recargan sus lotes con saldo.">
                    <select id="supplier_id" name="supplier_id" required onchange="window.location='{{ route('inventory.payables.create') }}?supplier_id='+this.value">
                        <option value="">— Selecciona —</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) $selectedSupplierId === (string) $supplier->id)>
                                {{ $supplier->code }} — {{ $supplier->name }}
                            </option>
                        @endforeach
                    </select>
                </x-field>
                <x-field label="Fecha de pago" for="paid_at" required>
                    <input id="paid_at" type="datetime-local" name="paid_at"
                        value="{{ old('paid_at', now()->format('Y-m-d\TH:i')) }}" required>
                </x-field>
            </div>
            <div class="grid-3">
                <x-field label="Monto pagado" for="amount" required hint="Se precarga con el saldo total de los lotes.">
                    <input id="amount" type="number" min="0.01" step="0.01" name="amount"
                        value="{{ old('amount', $lots->sum(fn ($l) => $l->balanceDue())) }}" required>
                </x-field>
                <x-field label="Método" for="payment_method" required>
                    <select id="payment_method" name="payment_method" required @if (count($paymentMethods) <= 5) data-no-search @endif>
                        @foreach ($paymentMethods as $value => $label)
                            <option value="{{ $value }}" @selected(old('payment_method', 'transfer') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-field>
                <x-field label="Referencia" for="reference">
                    <input id="reference" type="text" name="reference" value="{{ old('reference') }}" placeholder="Nº transferencia / cheque">
                </x-field>
            </div>
            <x-field label="Notas" for="notes" class="mb-0">
                <textarea id="notes" name="notes">{{ old('notes') }}</textarea>
            </x-field>
        </section>

        @if ($lots->isNotEmpty())
            <section class="form-section">
                <h2 class="form-section-title">Lotes con saldo</h2>
                <p class="small muted mt-0">Si no marcas ninguno, se aplica en orden FIFO a todos.</p>
                <div class="detail-box p-0">
                    <x-table class="table-compact">
                        <thead>
                            <tr>
                                <th><span class="sr-only">Aplicar</span></th>
                                <th>Lote</th>
                                <th>Producto</th>
                                <th>Fecha</th>
                                <th class="num" title="Costo del lote − pagado">Saldo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lots as $lot)
                                <tr>
                                    <td>
                                        <input
                                            type="checkbox"
                                            name="lot_ids[]"
                                            value="{{ $lot->id }}"
                                            aria-label="Aplicar al lote {{ $lot->lot_number }}"
                                            @checked(collect(old('lot_ids', []))->contains($lot->id))
                                        >
                                    </td>
                                    <td class="mono nowrap">{{ $lot->lot_number }}</td>
                                    <td>
                                        <span class="cell-title">{{ $lot->product?->code }}</span>
                                        <span class="cell-sub">{{ $lot->product?->name }}</span>
                                    </td>
                                    <td class="nowrap">{{ $lot->received_at?->format('d/m/Y') }}</td>
                                    <td class="num"><x-money :value="$lot->balanceDue()" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4">Saldo total</td>
                                <td class="num"><x-money :value="$lots->sum(fn ($l) => $l->balanceDue())" /></td>
                            </tr>
                        </tfoot>
                    </x-table>
                </div>
            </section>
        @elseif ($selectedSupplierId)
            <x-alert tone="neutral">Este proveedor no tiene saldo pendiente.</x-alert>
        @endif

        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('inventory.payables.index') }}">Cancelar</a>
            <button class="btn" type="submit" @disabled($lots->isEmpty())>Guardar pago</button>
        </div>
    </form>
</div>
@endsection
