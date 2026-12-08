@extends('layouts.app')

@section('title', 'Rectificar entrada')

@section('content')
<div class="topbar">
    <div>
        <h1>Rectificar entrada</h1>
        <p class="muted">Lote {{ $lot->lot_number }} · {{ $lot->product?->code }} — {{ $lot->product?->name }}</p>
    </div>
    <a class="btn btn-secondary" href="{{ route('inventory.stock.index') }}">Volver</a>
</div>

@if (! $unused)
    <div class="errors" style="margin-bottom:1rem">
        <strong>Este lote ya tiene salidas ({{ $soldQty }} unidades vendidas).</strong>
        Solo puedes ajustar la cantidad restante. No se puede anular la entrada completa.
    </div>
@endif

<div class="card" style="margin-bottom:1rem">
    <h2 style="margin-top:0;font-size:1.05rem">Código de barras del proveedor</h2>
    <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
        <input id="barcode" type="text" autocomplete="off" autofocus style="flex:1;min-width:220px;margin:0"
               placeholder="Escanea el código (se vincula a {{ $lot->product?->code }} al instante)">
        <button class="btn btn-secondary" type="button" id="barcode-link">Vincular</button>
    </div>
    <div id="barcode-status" style="margin-top:.5rem;font-size:.9rem;font-weight:600" hidden></div>
    <div class="muted" style="margin-top:.5rem;font-size:.88rem">
        Vinculados a este producto:
        <span id="barcode-list">
            @forelse ($lot->product?->barcodes ?? [] as $barcode)
                <code>{{ $barcode->code }}</code>@if ($barcode->supplier) ({{ $barcode->supplier->name }})@endif{{ $loop->last ? '' : ',' }}
            @empty
                <span data-empty>ninguno</span>
            @endforelse
        </span>
        · Se guarda con el proveedor de este lote ({{ $lot->supplier?->name ?? '—' }}). No necesitas guardar la rectificación.
    </div>
</div>

<div class="card">
    <form method="POST" action="{{ route('inventory.stock.update', $lot) }}">
        @csrf
        @method('PUT')

        @if ($unused)
            <div class="grid-2">
                <div class="field">
                    <label for="supplier_id">Proveedor *</label>
                    <select id="supplier_id" name="supplier_id" required>
                        @foreach ($lot->product->productSuppliers as $row)
                            <option value="{{ $row->supplier_id }}" @selected(old('supplier_id', $lot->supplier_id) == $row->supplier_id)>
                                {{ $row->supplier?->code }} — {{ $row->supplier?->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="received_at">Fecha de recepción *</label>
                    <input id="received_at" type="date" name="received_at" value="{{ old('received_at', $lot->received_at?->toDateString()) }}" required>
                </div>
            </div>
            <div class="grid-2">
                <div class="field">
                    <label for="quantity">Cantidad *</label>
                    <input id="quantity" type="number" min="1" name="quantity" value="{{ old('quantity', $lot->quantity_received) }}" required>
                </div>
                <div class="field">
                    <label for="purchase_price">Precio de compra (USD) *</label>
                    <input id="purchase_price" type="number" min="0" step="0.01" name="purchase_price" value="{{ old('purchase_price', $lot->purchase_price) }}" required>
                </div>
            </div>
            <div class="field">
                <label for="invoice_reference">Factura / referencia</label>
                <input id="invoice_reference" type="text" name="invoice_reference" value="{{ old('invoice_reference', $lot->invoice_reference) }}">
            </div>
        @else
            <div class="meta" style="margin-bottom:1rem">
                <div class="card">Recibido<strong>{{ $lot->quantity_received }}</strong></div>
                <div class="card">Vendido<strong>{{ $soldQty }}</strong></div>
                <div class="card">Restante actual<strong>{{ $lot->quantity_remaining }}</strong></div>
            </div>
            <div class="field">
                <label for="quantity_remaining">Nueva cantidad restante *</label>
                <input id="quantity_remaining" type="number" min="0" name="quantity_remaining" value="{{ old('quantity_remaining', $lot->quantity_remaining) }}" required>
                <p class="muted" style="margin:.35rem 0 0">Si aumentas, se suma stock. Si reduces, no puede quedar bajo 0.</p>
            </div>
        @endif

        <div class="field">
            <label for="notes">Motivo / notas</label>
            <textarea id="notes" name="notes" placeholder="Ej. Se capturó mal la cantidad">{{ old('notes') }}</textarea>
        </div>

        <button class="btn" type="submit">Guardar rectificación</button>
    </form>

    @if ($unused)
        <form method="POST" action="{{ route('inventory.stock.destroy', $lot) }}" style="margin-top:1.5rem;padding-top:1rem;border-top:1px solid var(--line)" onsubmit="return confirm('¿Anular esta entrada por completo?')">
            @csrf
            @method('DELETE')
            <div class="field">
                <label for="reason">Anular entrada (solo si no se ha vendido nada)</label>
                <input id="reason" type="text" name="reason" placeholder="Motivo de anulación">
            </div>
            <button class="btn btn-danger" type="submit">Anular entrada</button>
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
