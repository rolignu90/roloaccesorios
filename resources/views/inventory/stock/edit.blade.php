@extends('layouts.app')

@section('title', 'Rectificar entrada')

@section('content')
<x-page-header title="Rectificar entrada" :back="route('inventory.stock.index')" backLabel="Entradas de stock">
    <p class="page-header-sub">Lote <span class="mono">{{ $lot->lot_number }}</span> · {{ $lot->product?->code }} — {{ $lot->product?->name }}</p>
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.stock.index') }}">Volver</a>
    </x-slot:actions>
</x-page-header>

@if (! $unused)
    <x-alert tone="danger">
        <strong>Este lote ya tiene salidas ({{ $soldQty }} unidades vendidas).</strong>
        Solo puedes ajustar la cantidad restante. No se puede anular la entrada completa.
    </x-alert>
@endif

<section class="card mb-4" aria-labelledby="barcode-title">
    <div class="card-header">
        <h2 id="barcode-title">Código de barras del proveedor</h2>
        <span class="muted">Se guarda al instante; no necesitas guardar la rectificación.</span>
    </div>
    <div class="filters">
        <x-field label="Escanear o escribir código" for="barcode" class="filter-wide">
            <input id="barcode" type="text" autocomplete="off" autofocus
                   placeholder="Se vincula a {{ $lot->product?->code }} al instante">
        </x-field>
        <div class="filters-actions">
            <button class="btn btn-secondary" type="button" id="barcode-link">Vincular</button>
        </div>
    </div>
    <div id="barcode-status" class="strong mt-2" role="status" hidden></div>
    <p class="small muted mt-3 mb-0">
        Vinculados a este producto:
        <span id="barcode-list">
            @forelse ($lot->product?->barcodes ?? [] as $barcode)
                <code>{{ $barcode->code }}</code>@if ($barcode->supplier) ({{ $barcode->supplier->name }})@endif{{ $loop->last ? '' : ',' }}
            @empty
                <span data-empty>ninguno</span>
            @endforelse
        </span>
        · Se guarda con el proveedor de este lote ({{ $lot->supplier?->name ?? '—' }}).
    </p>
</section>

<div class="card">
    <div class="card-header">
        <h2>{{ $unused ? 'Datos de la entrada' : 'Ajustar cantidad restante' }}</h2>
    </div>
    <form method="POST" action="{{ route('inventory.stock.update', $lot) }}">
        @csrf
        @method('PUT')

        @if ($unused)
            <div class="grid-2">
                <x-field label="Proveedor" for="supplier_id" required>
                    <select id="supplier_id" name="supplier_id" required @if ($lot->product->productSuppliers->count() <= 5) data-no-search @endif>
                        @foreach ($lot->product->productSuppliers as $row)
                            <option value="{{ $row->supplier_id }}" @selected(old('supplier_id', $lot->supplier_id) == $row->supplier_id)>
                                {{ $row->supplier?->code }} — {{ $row->supplier?->name }}
                            </option>
                        @endforeach
                    </select>
                </x-field>
                <x-field label="Fecha de recepción" for="received_at" required>
                    <input id="received_at" type="date" name="received_at" value="{{ old('received_at', $lot->received_at?->toDateString()) }}" required>
                </x-field>
            </div>
            <div class="grid-2">
                <x-field label="Cantidad (unidades)" for="quantity" required>
                    <input id="quantity" type="number" min="1" name="quantity" value="{{ old('quantity', $lot->quantity_received) }}" required>
                </x-field>
                <x-field label="Precio de compra por unidad" for="purchase_price" required>
                    <input id="purchase_price" type="number" min="0" step="0.01" name="purchase_price" value="{{ old('purchase_price', $lot->purchase_price) }}" required>
                </x-field>
            </div>
            <x-field label="Factura / referencia" for="invoice_reference">
                <input id="invoice_reference" type="text" name="invoice_reference" value="{{ old('invoice_reference', $lot->invoice_reference) }}">
            </x-field>
        @else
            <div class="kpis">
                <x-kpi label="Recibido" :value="$lot->quantity_received" hint="unidades" />
                <x-kpi label="Vendido" :value="$soldQty" hint="unidades" />
                <x-kpi label="Restante actual" :value="$lot->quantity_remaining" hint="unidades" accent />
            </div>
            <x-field label="Nueva cantidad restante" for="quantity_remaining" required hint="Si aumentas, se suma stock. Si reduces, no puede quedar bajo 0.">
                <input id="quantity_remaining" type="number" min="0" name="quantity_remaining" value="{{ old('quantity_remaining', $lot->quantity_remaining) }}" required>
            </x-field>
        @endif

        <x-field label="Motivo / notas" for="notes">
            <textarea id="notes" name="notes" placeholder="Ej. Se capturó mal la cantidad">{{ old('notes') }}</textarea>
        </x-field>

        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('inventory.stock.index') }}">Cancelar</a>
            <button class="btn" type="submit">Guardar rectificación</button>
        </div>
    </form>

    @if ($unused)
        <hr class="divider">
        <form method="POST" action="{{ route('inventory.stock.destroy', $lot) }}" onsubmit="return confirm('¿Anular esta entrada por completo?')">
            @csrf
            @method('DELETE')
            <h3 class="form-section-title text-danger">Anular entrada</h3>
            <div class="filters">
                <x-field label="Motivo de anulación (solo si no se ha vendido nada)" for="reason" class="filter-wide">
                    <input id="reason" type="text" name="reason" placeholder="Ej. Entrada duplicada">
                </x-field>
                <div class="filters-actions">
                    <button class="btn btn-danger" type="submit">Anular entrada</button>
                </div>
            </div>
        </form>
    @endif
</div>

<script>
(() => {
    const input = document.getElementById('barcode');
    const status = document.getElementById('barcode-status');
    const list = document.getElementById('barcode-list');
    const url = @json(route('inventory.stock.barcode', $lot));
    const csrf = @json(csrf_token());

    const show = (text, ok) => {
        status.hidden = false;
        status.textContent = text;
        status.style.color = ok ? '#166534' : '#991b1b';
    };

    const link = async (raw) => {
        const code = String(raw || '').trim();
        if (!code) return;
        input.value = code;
        show('Vinculando…', true);
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ barcode: code }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.ok) {
                show('✗ ' + (data.message || 'No se pudo vincular.'), false);
                return;
            }
            show('✓ ' + data.message, true);
            if (data.created) {
                list.querySelector('[data-empty]')?.remove();
                const item = document.createElement('span');
                item.innerHTML = (list.querySelector('code') ? ', ' : '') + '<code></code>' + (data.supplier ? ' (' + data.supplier + ')' : '');
                item.querySelector('code').textContent = data.code;
                list.appendChild(item);
            }
            input.value = '';
        } catch (e) {
            show('✗ Error de red.', false);
        } finally {
            input.focus();
        }
    };

    input.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        link(input.value);
    });
    document.getElementById('barcode-link').addEventListener('click', () => link(input.value));

    // Scanners type like a very fast keyboard ending in Enter: catch scans in other fields
    // so the code never lands in (and submits) the quantity form.
    const scan = { buffer: '', last: 0, fast: true, field: null, fieldValue: '' };
    document.addEventListener('keydown', (e) => {
        if (e.target === input || e.ctrlKey || e.metaKey || e.altKey) return;
        const now = performance.now();
        if (e.key.length === 1) {
            if (now - scan.last > 80) {
                scan.buffer = '';
                scan.fast = true;
                scan.field = e.target && 'value' in e.target ? e.target : null;
                scan.fieldValue = scan.field ? scan.field.value : '';
            } else if (scan.buffer && now - scan.last > 50) {
                scan.fast = false;
            }
            scan.buffer += e.key;
            scan.last = now;
            return;
        }
        if (e.key !== 'Enter') return;
        const code = scan.buffer;
        const wasScan = code.length >= 4 && scan.fast && now - scan.last < 80;
        scan.buffer = '';
        if (!wasScan) return;
        e.preventDefault();
        if (scan.field) scan.field.value = scan.fieldValue;
        link(code);
    }, true);
})();
</script>
@endsection
