<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Etiquetas de código de barras</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Oswald:wght@600&family=Space+Grotesk:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        @page { size: {{ $size['page_width'] }}mm {{ $size['height'] }}mm; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; color: #141414; background: #f1f0ed; }
        /* Screen-only setup panel: ROLO CRM look (crm.css is not loaded so print sizing stays exact). */
        .setup, .preview-title { font-family: "Space Grotesk", "Segoe UI", system-ui, sans-serif; }
        .setup { max-width: 960px; margin: 1.5rem auto; background: #fff; border: 1px solid #e2e0da; border-radius: 10px; padding: 1.25rem 1.5rem; box-shadow: 0 1px 2px rgba(20,20,20,.05); }
        .setup h1 { margin: 0 0 .25rem; font-family: "Oswald", Impact, sans-serif; font-weight: 600; font-size: 1.6rem; letter-spacing: .01em; text-transform: uppercase; }
        .muted { color: #64625c; font-size: .88rem; }
        .m-0 { margin: 0; }
        .mt-2 { margin-top: .6rem; }
        .toolbar { display: flex; flex-wrap: wrap; gap: .6rem; align-items: end; margin: 1rem 0; }
        .toolbar label { display: block; font-size: .72rem; text-transform: uppercase; letter-spacing: .05em; font-weight: 600; color: #64625c; margin-bottom: .25rem; }
        select, input[type=number] { min-height: 2.35rem; padding: .45rem .6rem; border: 1px solid #cbc8c0; border-radius: 8px; font: inherit; font-size: .9rem; background: #fff; color: #141414; }
        select:focus, input:focus { outline: none; border-color: #141414; box-shadow: 0 0 0 3px rgba(232,93,4,.25); }
        input[type=number] { width: 5.5rem; text-align: right; font-variant-numeric: tabular-nums; }
        .btn { display: inline-flex; align-items: center; min-height: 2.35rem; padding: .5rem 1rem; border-radius: 8px; border: 1px solid #141414; background: #141414; color: #fff; font: inherit; font-weight: 600; font-size: .9rem; cursor: pointer; text-decoration: none; transition: background-color .15s ease, border-color .15s ease; }
        .btn:hover { background: #33322f; }
        .btn:disabled { opacity: .45; cursor: not-allowed; }
        .btn-secondary { background: #fff; color: #141414; border-color: #cbc8c0; }
        .btn-secondary:hover { background: #f8f7f4; border-color: #141414; }
        table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        th, td { text-align: left; padding: .5rem .6rem; border-bottom: 1px solid #e2e0da; }
        th { font-size: .72rem; text-transform: uppercase; letter-spacing: .05em; color: #64625c; font-weight: 600; background: #f8f7f4; }
        th.num, td.num { text-align: right; width: 7rem; }
        code { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: .85rem; }
        .warn { background: #fdf0dc; color: #8a4a00; border: 1px solid #f3d3a2; padding: .6rem .8rem; border-radius: 8px; margin-top: .8rem; font-size: .88rem; }
        .preview-title { max-width: 960px; margin: 0 auto .5rem; font-size: .72rem; text-transform: uppercase; letter-spacing: .08em; font-weight: 600; color: #64625c; }
        .sheet { max-width: 960px; margin: 0 auto 2rem; display: flex; flex-wrap: wrap; gap: 8px; }

        .row {
            width: {{ $size['page_width'] }}mm; height: {{ $size['height'] }}mm;
            display: flex; gap: {{ $size['gap'] }}mm; background: #fff;
            outline: 1px solid #94a3b8;
        }
        .label {
            width: {{ $size['width'] }}mm; height: {{ $size['height'] }}mm; flex: none;
            padding: 1.5mm 2mm; background: #fff; overflow: hidden;
            display: flex; flex-direction: column; align-items: stretch; justify-content: space-between;
            outline: 1px dashed #cbd5e1;
        }
        .label .name {
            font-size: {{ $size['height'] >= 30 ? '9pt' : '7.5pt' }}; font-weight: 600; line-height: 1.15; text-align: center;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
        }
        .label .bars { flex: 1; min-height: 0; margin: 1mm 0 .5mm; }
        .label .bars svg { width: 100%; height: 100%; display: block; }
        .label .invalid { font-size: 7pt; text-align: center; color: #64625c; }
        .label .code { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 8pt; letter-spacing: .5px; text-align: center; line-height: 1; }

        @media print {
            body { background: #fff; }
            .setup, .preview-title { display: none; }
            .sheet { display: block; max-width: none; margin: 0; }
            .row, .label { outline: 0; }
            .row { page-break-after: always; break-after: page; overflow: hidden; }
            .row:last-child { page-break-after: auto; break-after: auto; }
        }
    </style>
</head>
<body>
<div class="setup">
    <h1>Etiquetas de código de barras</h1>
    <p class="muted m-0">Code 128 con el código del producto. El lector del punto de venta lo reconoce al escanear.</p>

    <form method="GET" action="{{ route('inventory.products.labels') }}">
        <div class="toolbar">
            <div>
                <label for="size">Tamaño de etiqueta</label>
                <select id="size" name="size">
                    @foreach ($sizes as $key => $option)
                        <option value="{{ $key }}" @selected($key === $sizeKey)>{{ $option['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-secondary" type="submit">Actualizar vista</button>
            @if ($zpl)
                <button class="btn" type="button" id="print-direct" disabled>Imprimir directo {{ $total }} {{ $total === 1 ? 'etiqueta' : 'etiquetas' }}</button>
                <button class="btn btn-secondary" type="button" onclick="window.print()">Imprimir con diálogo</button>
            @else
                <button class="btn" type="button" onclick="window.print()" @disabled($total === 0)>Imprimir {{ $total }} {{ $total === 1 ? 'etiqueta' : 'etiquetas' }}</button>
            @endif
            <a class="btn btn-secondary" href="{{ route('inventory.products.index') }}">Volver a productos</a>
        </div>
        @if ($zpl)
            <p class="muted m-0" id="agent-status" role="status">Buscando el agente de impresión…</p>
        @endif

        @if ($products->isEmpty())
            <p class="muted">No hay productos seleccionados. En el listado de productos marca los que quieras y pulsa «Imprimir etiquetas».</p>
        @else
            <table>
                <thead><tr><th>Código</th><th>Producto</th><th class="num">Copias</th></tr></thead>
                <tbody>
                    @foreach ($products as $product)
                        <tr>
                            <td><code>{{ $product->code }}</code></td>
                            <td>{{ $product->name }}</td>
                            <td class="num"><input type="number" aria-label="Copias de {{ $product->code }}" name="items[{{ $product->id }}]" min="0" max="500" value="{{ $quantities->get($product->id, 1) }}"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="muted mt-2 m-0">Cambia las copias y pulsa «Actualizar vista». Pon 0 para quitar un producto.</p>
        @endif

        @if ($truncated)
            <div class="warn">Se muestran solo las primeras {{ $maxLabels }} etiquetas. Imprime en varias tandas.</div>
        @endif
        <div class="warn">
            @if ($zpl)
                «Imprimir directo» envía las etiquetas a la impresora de etiquetas sin abrir el diálogo (requiere el agente de impresión en esta computadora).
                Si usas el diálogo:
            @endif
            En el diálogo de impresión elige la impresora de etiquetas, tamaño de papel
            <strong>{{ $size['page_width'] }} × {{ $size['height'] }} mm</strong>, márgenes «Ninguno» y escala 100%.
            @if ($size['columns'] > 1)
                Se imprimen {{ $size['columns'] }} etiquetas por fila ({{ count($rows) }} {{ count($rows) === 1 ? 'fila' : 'filas' }}).
            @endif
        </div>
    </form>
</div>

@if ($total > 0)
    <div class="preview-title">Vista previa</div>
    <div class="sheet">
        @php
            $svgs = $products->mapWithKeys(fn ($p) => [
                $p->id => \App\Support\Code128::supports($p->code) ? \App\Support\Code128::svg($p->code) : null,
            ]);
        @endphp
        @foreach ($rows as $row)
            <div class="row">
                @foreach ($row as $product)
                    <div class="label">
                        <div class="name">{{ $product->name }}</div>
                        <div class="bars">
                            @if ($svgs[$product->id])
                                {!! $svgs[$product->id] !!}
                            @else
                                <div class="invalid">Código con caracteres no válidos</div>
                            @endif
                        </div>
                        <div class="code">{{ $product->code }}</div>
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>
@endif

@if ($zpl)
    <script>
        (() => {
            const agentUrl = @json(rtrim($printAgentUrl, '/'));
            const zpl = @json($zpl);
            const button = document.getElementById('print-direct');
            const status = document.getElementById('agent-status');
            const setStatus = (text, color) => { status.textContent = text; status.style.color = color || ''; };

            fetch(agentUrl + '/status')
                .then(r => r.ok ? r.json() : Promise.reject())
                .then(info => {
                    button.disabled = false;
                    setStatus('Agente de impresión listo · impresora ' + info.printer + '.', '#0f766e');
                })
                .catch(() => setStatus('Agente de impresión no encontrado en esta computadora. Usa «Imprimir con diálogo».', '#b45309'));

            button.addEventListener('click', () => {
                button.disabled = true;
                setStatus('Enviando a la impresora…');
                fetch(agentUrl + '/print', { method: 'POST', headers: { 'Content-Type': 'text/plain' }, body: zpl })
                    .then(r => r.json().then(data => r.ok ? data : Promise.reject(data)))
                    .then(() => setStatus('Enviado a la impresora ✓', '#0f766e'))
                    .catch(err => setStatus('No se pudo imprimir: ' + ((err && err.error) || 'agente sin respuesta') + '.', '#b91c1c'))
                    .finally(() => { button.disabled = false; });
            });
        })();
    </script>
@endif
</body>
</html>
