@extends('layouts.app')

@section('title', 'Entrada de stock')

@section('content')
@php
    $productMap = $products->mapWithKeys(function ($product) {
        return [
            $product->id => $product->productSuppliers->map(fn ($row) => [
                'id' => $row->supplier_id,
                'name' => $row->supplier?->code.' — '.$row->supplier?->name,
                'purchase_price' => (string) $row->purchase_price,
                'is_preferred' => $row->is_preferred,
            ])->values(),
        ];
    });
    $pendingOnDemand = $pendingOnDemand ?? [];
    $scanMap = [];
    foreach ($products as $product) {
        $scanMap[strtoupper((string) $product->code)] = ['product_id' => $product->id, 'supplier_id' => null, 'barcode' => false];
        foreach ($product->barcodes as $barcode) {
            $scanMap[$barcode->code] = ['product_id' => $product->id, 'supplier_id' => $barcode->supplier_id, 'barcode' => true];
        }
    }
@endphp

<div class="topbar">
    <div>
        <h1>Entrada de stock (FIFO)</h1>
        <p class="muted">Elige producto y proveedor; el precio de compra se precarga según el proveedor (USD). Si hay on demand pendiente, esta entrada lo cubre primero.</p>
    </div>
    <div class="actions">
        <a class="btn btn-secondary" href="{{ route('inventory.stock.index') }}">Ver entradas</a>
        <a class="btn btn-secondary" href="{{ route('inventory.on-demand.index') }}">On demand</a>
        <a class="btn btn-secondary" href="{{ route('inventory.products.index') }}">Productos</a>
    </div>
</div>

<div id="on-demand-hint" class="flash" style="background:#eff6ff;color:#1e40af;border-color:#bfdbfe;margin-bottom:1rem;display:none"></div>

<div class="card">
    <form method="POST" action="{{ route('inventory.stock.store') }}">
        @csrf
        <div class="field" style="padding:.85rem 1rem;border:1px dashed var(--line);border-radius:8px;background:#fafafa">
            <label for="barcode">Código de barras del proveedor (opcional)</label>
            <input id="barcode" type="text" name="barcode" value="{{ old('barcode') }}" autocomplete="off" autofocus
                   placeholder="Escanea el código de la caja / producto">
            <div id="scan-status" class="muted" style="margin-top:.4rem;font-size:.88rem">
                Si el proveedor trae código de barras, escanéalo: se elige el producto solo. Si es nuevo, elige el producto y queda guardado para vender con el lector en el POS.
            </div>
        </div>
        <div class="grid-2">
            <div class="field">
                <label for="product_id">Producto *</label>
                <select id="product_id" name="product_id" required>
                    <option value="">— Selecciona —</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected(old('product_id', request('product_id')) == $product->id)>
                            {{ $product->code }} — {{ $product->name }}
                            @if (($pendingOnDemand[(string) $product->id] ?? 0) > 0)
                                · {{ $pendingOnDemand[(string) $product->id] }} on demand
                            @endif
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="supplier_id">Proveedor de esta compra *</label>
                <select id="supplier_id" name="supplier_id" required>
                    <option value="">— Selecciona producto primero —</option>
                </select>
            </div>
        </div>
        <div class="grid-3">
            <div class="field">
                <label for="quantity">Cantidad *</label>
                <input id="quantity" type="number" min="1" name="quantity" value="{{ old('quantity') }}" required>
            </div>
            <div class="field">
                <label for="purchase_price">Precio de compra (USD) *</label>
                <input id="purchase_price" type="number" min="0" step="0.01" name="purchase_price" value="{{ old('purchase_price') }}" required>
            </div>
            <div class="field">
                <label for="received_at">Fecha de recepción *</label>
                <input id="received_at" type="date" name="received_at" value="{{ old('received_at', now()->toDateString()) }}" required>
            </div>
        </div>
        <div class="grid-2">
            <div class="field">
                <label for="lot_number">Número de lote (opcional)</label>
                <input id="lot_number" type="text" name="lot_number" value="{{ old('lot_number') }}" placeholder="Se genera automático si lo dejas vacío">
            </div>
            <div class="field">
                <label for="invoice_reference">Factura / referencia</label>
                <input id="invoice_reference" type="text" name="invoice_reference" value="{{ old('invoice_reference') }}">
            </div>
        </div>
        <div class="field">
            <label for="notes">Notas</label>
            <textarea id="notes" name="notes">{{ old('notes') }}</textarea>
        </div>
        <button class="btn" type="submit">Registrar entrada</button>
    </form>
</div>

<script>
(() => {
    const productSuppliers = @json($productMap);
    const pendingOnDemand = @json($pendingOnDemand);
    const productSelect = document.getElementById('product_id');
    const supplierSelect = document.getElementById('supplier_id');
    const purchasePrice = document.getElementById('purchase_price');
    const quantityInput = document.getElementById('quantity');
    const hint = document.getElementById('on-demand-hint');
    const oldSupplier = @json(old('supplier_id'));

    const updateHint = () => {
        const pending = Number(pendingOnDemand[String(productSelect.value)] || 0);
        const qty = Number(quantityInput?.value || 0);
        if (!hint) return;
        if (pending <= 0 || !productSelect.value) {
            hint.style.display = 'none';
            return;
        }
        const cover = qty > 0 ? Math.min(pending, qty) : pending;
        hint.style.display = '';
        hint.textContent = qty > 0
            ? `Esta entrada cubrirá ${cover} de ${pending} unidad(es) on demand pendientes. El resto (${Math.max(0, qty - cover)}) queda en stock.`
            : `Hay ${pending} unidad(es) on demand pendientes. Esta entrada las cubrirá primero (COGS real) y el sobrante queda en stock.`;
    };

    const fillSuppliers = () => {
        const productId = productSelect.value;
        const rows = productSuppliers[productId] || [];

        window.destroySearchableSelect?.(supplierSelect);
        supplierSelect.innerHTML = '';

        if (!productId) {
            supplierSelect.innerHTML = '<option value="">— Selecciona producto primero —</option>';
            window.initSearchableSelects?.(supplierSelect);
            updateHint();
            return;
        }

        if (!rows.length) {
            supplierSelect.innerHTML = '<option value="">Este producto no tiene proveedores</option>';
            window.initSearchableSelects?.(supplierSelect);
            updateHint();
            return;
        }

        supplierSelect.innerHTML = '<option value="">— Selecciona —</option>';
        rows.forEach((row) => {
            const option = document.createElement('option');
            option.value = row.id;
            option.textContent = row.name + (row.is_preferred ? ' (preferido)' : '');
            option.dataset.price = row.purchase_price;
            if (String(oldSupplier) === String(row.id) || (!oldSupplier && row.is_preferred)) {
                option.selected = true;
            }
            supplierSelect.appendChild(option);
        });

        window.initSearchableSelects?.(supplierSelect);
        applyPrice();
        updateHint();
    };

    const applyPrice = () => {
        const selected = supplierSelect.selectedOptions[0];
        if (selected?.dataset?.price && !purchasePrice.dataset.touched) {
            purchasePrice.value = selected.dataset.price;
        }
    };

    purchasePrice.addEventListener('input', () => {
        purchasePrice.dataset.touched = '1';
    });

    productSelect.addEventListener('change', () => {
        purchasePrice.dataset.touched = '';
        fillSuppliers();
    });
    supplierSelect.addEventListener('change', () => {
        purchasePrice.dataset.touched = '';
        applyPrice();
    });
    quantityInput?.addEventListener('input', updateHint);

    fillSuppliers();

    const scanMap = @json($scanMap);
    const barcodeInput = document.getElementById('barcode');
    const scanStatus = document.getElementById('scan-status');
    const productLabel = (id) => productSelect.querySelector(`option[value="${id}"]`)?.textContent.trim().replace(/\s+/g, ' ') || '';
    const setStatus = (html, tone) => {
        scanStatus.innerHTML = html;
        scanStatus.style.color = tone === 'warn' ? '#92400e' : (tone === 'ok' ? '#166534' : '');
        scanStatus.classList.toggle('muted', !tone);
    };
    const setSelect = (select, value) => {
        if (select.tomselect) {
            select.tomselect.setValue(String(value), true);
        } else {
            select.value = String(value);
        }
    };
    let lastCode = '';

    const handleScan = (raw) => {
        const code = raw.trim().toUpperCase().replace(/'/g, '-');
        if (!code) return;
        barcodeInput.value = code;
        const hit = scanMap[code];

        if (hit && code === lastCode && String(productSelect.value) === String(hit.product_id)) {
            quantityInput.value = String(Number(quantityInput.value || 0) + 1);
            updateHint();
            setStatus(`✓ ${productLabel(hit.product_id)} · cantidad ${quantityInput.value}`, 'ok');
            return;
        }
        lastCode = code;

        if (!hit) {
            setStatus(`Código nuevo <strong>${code}</strong>: elige el producto abajo. Al registrar la entrada queda vinculado y el POS lo reconocerá.`, 'warn');
            productSelect.tomselect ? productSelect.tomselect.focus() : productSelect.focus();
            return;
        }

        if (String(productSelect.value) !== String(hit.product_id)) {
            setSelect(productSelect, hit.product_id);
            purchasePrice.dataset.touched = '';
            fillSuppliers();
        }
        if (hit.supplier_id && supplierSelect.querySelector(`option[value="${hit.supplier_id}"]`)) {
            setSelect(supplierSelect, hit.supplier_id);
            purchasePrice.dataset.touched = '';
            applyPrice();
        }
        if (!hit.barcode) barcodeInput.value = '';
        quantityInput.value = quantityInput.value || '1';
        updateHint();
        setStatus(`✓ ${productLabel(hit.product_id)} — escribe la cantidad entrante (o vuelve a escanear para sumar 1).`, 'ok');
        quantityInput.focus();
        quantityInput.select();
    };

    barcodeInput.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        handleScan(barcodeInput.value);
    });

    // Scanners type like a very fast keyboard ending in Enter: catch scans while another field has focus.
    const scan = { buffer: '', last: 0, fast: true, field: null, fieldValue: '' };
    document.addEventListener('keydown', (e) => {
        if (e.target === barcodeInput || e.ctrlKey || e.metaKey || e.altKey) return;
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
        if (scan.field) {
            scan.field.value = scan.fieldValue;
            scan.field.dispatchEvent(new Event('input', { bubbles: true }));
        }
        handleScan(code);
    }, true);
})();
</script>
@endsection
