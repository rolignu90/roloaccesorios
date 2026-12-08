@extends('layouts.app')

@section('title', 'Impresión directa en caja')

@section('content')
@php
    $posUrl = route('store.pos');
    $shortcut = '"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe" --kiosk-printing --user-data-dir="C:\EdgeCaja" '.$posUrl;
@endphp
<style>
    .help-steps { display: grid; gap: 1rem; }
    .help-steps h2 { margin: 0 0 .4rem; font-size: 1.05rem; }
    .help-steps ol, .help-steps ul { margin: .3rem 0 0; padding-left: 1.3rem; line-height: 1.55; }
    .help-code { display: flex; gap: .5rem; align-items: stretch; margin: .5rem 0; }
    .help-code code { flex: 1; display: block; padding: .6rem .75rem; background: #0f172a; color: #e2e8f0; border-radius: .5rem; font-size: .85rem; word-break: break-all; }
</style>

<div class="topbar">
    <div>
        <h1>Impresión directa en caja (Windows + Microsoft Edge)</h1>
        <p class="muted">Configura el equipo de caja una sola vez para que el ticket se imprima sin el diálogo de impresión y la gaveta se abra sola.</p>
    </div>
    <a class="btn btn-secondary" href="{{ $posUrl }}">← Punto de venta</a>
</div>

<div class="help-steps">
    <div class="card" style="margin:0">
        <h2>1. Impresora de tickets como predeterminada</h2>
        <ol>
            <li>Abre <strong>Configuración → Bluetooth y dispositivos → Impresoras y escáneres</strong>.</li>
            <li>Desactiva <strong>«Permitir que Windows administre mi impresora predeterminada»</strong>.</li>
            <li>Entra a la impresora <strong>POS-80</strong> y pulsa <strong>«Establecer como predeterminada»</strong>.</li>
            <li>En <strong>Preferencias de impresión</strong> de la POS-80: papel de 80 mm, márgenes mínimos y <strong>Cash Drawer: After Printing</strong> activo.</li>
        </ol>
    </div>

    <div class="card" style="margin:0">
        <h2>2. Acceso directo «Caja» de Edge</h2>
        <ol>
            <li>Clic derecho en el escritorio → <strong>Nuevo → Acceso directo</strong>.</li>
            <li>Pega esto como ubicación:
                <div class="help-code">
                    <code id="edge-shortcut">{{ $shortcut }}</code>
                    <button class="btn btn-secondary" type="button" id="copy-shortcut">Copiar</button>
                </div>
            </li>
            <li>Ponle de nombre <strong>Caja</strong>.</li>
            <li>Si Edge está instalado en otra carpeta, revisa la ruta de <code>msedge.exe</code> (clic derecho en el acceso de Edge → Propiedades → Destino).</li>
        </ol>
        <p class="muted" style="margin:.5rem 0 0"><code>--user-data-dir</code> crea un perfil de Edge solo para la caja: el Edge normal de ese equipo sigue mostrando el diálogo de impresión.</p>
    </div>

    <div class="card" style="margin:0">
        <h2>3. Abrir la caja desde el acceso directo</h2>
        <ol>
            <li>Cierra todas las ventanas de Edge.</li>
            <li>Abre el acceso directo <strong>Caja</strong> e inicia sesión (solo la primera vez).</li>
            <li>Haz una venta de prueba: el ticket debe salir sin diálogo y la gaveta abrirse. <strong>Abrir gaveta (F9)</strong> también debe funcionar sin diálogo.</li>
        </ol>
    </div>

    <div class="card" style="margin:0">
        <h2>4. Agente de caja: ticket y gaveta directo (recomendado)</h2>
        <p style="margin:0">Con el agente, el ticket se imprime sin diálogo desde cualquier Edge (no hace falta el acceso directo «Caja»), la gaveta se abre al cobrar y <strong>Abrir gaveta (F9)</strong> la abre sin imprimir nada. Sin el agente se usa el diálogo de impresión. Si ya lo habías instalado, vuelve a ejecutar el instalador para actualizarlo.</p>
        <ol>
            <li>Descarga <a href="{{ asset('downloads/instalar-agente-caja.cmd') }}" download><strong>instalar-agente-caja.cmd</strong></a> en el equipo de caja.</li>
            <li>Ábrelo con doble clic. Si Windows muestra «Windows protegió su PC», pulsa <strong>Más información → Ejecutar de todas formas</strong>.</li>
            <li>Al final debe decir <strong>«Agente listo. Impresora: …»</strong> con el nombre de la POS-80. Pulsa una tecla para cerrar.</li>
            <li>En la caja pulsa <strong>Abrir gaveta (F9)</strong>. Si Edge pregunta por acceso a dispositivos de la red local, pulsa <strong>Permitir</strong>.</li>
        </ol>
        <p class="muted" style="margin:.5rem 0 0">El agente arranca solo al iniciar Windows y usa la impresora predeterminada (paso 1). Para quitarlo, borra «Rolo agente de caja» de la carpeta de inicio (<code>shell:startup</code>).</p>
    </div>

    <div class="card" style="margin:0">
        <h2>Probar el agente en este equipo</h2>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap">
            <button class="btn btn-secondary" type="button" data-agent-test="status">Probar conexión</button>
            <button class="btn btn-secondary" type="button" data-agent-test="drawer">Probar gaveta</button>
        </div>
        <pre id="agent-test-result" style="margin:.6rem 0 0;white-space:pre-wrap;font-size:.85rem" hidden></pre>
    </div>

    <div class="card" style="margin:0">
        <h2>Si sigue apareciendo el diálogo</h2>
        <ul>
            <li>Asegúrate de abrir Edge desde el acceso directo <strong>Caja</strong>, no desde la barra de tareas.</li>
            <li>En ese Edge ve a <code>edge://settings/system</code> y desactiva <strong>«Startup boost»</strong> y <strong>«Seguir ejecutando extensiones y aplicaciones en segundo plano cuando Microsoft Edge esté cerrado»</strong>. Luego cierra Edge y vuelve a abrir el acceso directo.</li>
            <li>Si la gaveta no abre con el agente instalado, revisa que el cable de la gaveta esté conectado a la impresora POS-80 (no a la computadora) y que la POS-80 sea la impresora predeterminada.</li>
            <li>Si el ticket sale con márgenes o cortado, ajusta papel y márgenes en las preferencias de la POS-80 (paso 1): sin diálogo, Edge usa lo que tenga el driver.</li>
        </ul>
    </div>

    <div class="card" style="margin:0">
        <h2>Ten en cuenta</h2>
        <ul>
            <li>En la ventana <strong>Caja</strong> todo se imprime en la impresora predeterminada (tickets, gaveta, corte de caja).</li>
            <li>No imprimas etiquetas de código de barras desde esa ventana: saldrían en la impresora de tickets. Usa el Edge normal.</li>
        </ul>
    </div>
</div>

<script>
    (() => {
        const agentUrl = @json(rtrim(config('services.pos_agent.url'), '/'));
        const out = document.getElementById('agent-test-result');
        document.querySelectorAll('[data-agent-test]').forEach((button) => {
            button.addEventListener('click', () => {
                const action = button.dataset.agentTest;
                out.hidden = false;
                out.textContent = 'Probando…';
                fetch(agentUrl + '/' + action, { method: action === 'status' ? 'GET' : 'POST' })
                    .then((r) => r.text().then((body) => { out.textContent = 'HTTP ' + r.status + '\n' + body; }))
                    .catch((err) => {
                        out.textContent = 'No se pudo conectar con el agente en ' + agentUrl + ' (' + err.message + ').\n'
                            + 'Revisa que el agente esté corriendo y que Edge tenga permitido el acceso a la red local para este sitio (icono a la izquierda de la dirección → Permisos).';
                    });
            });
        });
    })();

    document.getElementById('copy-shortcut').addEventListener('click', (e) => {
        navigator.clipboard.writeText(document.getElementById('edge-shortcut').textContent)
            .then(() => { e.target.textContent = 'Copiado ✓'; setTimeout(() => { e.target.textContent = 'Copiar'; }, 1500); });
    });
</script>
@endsection
