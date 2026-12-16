@extends('layouts.app')

@section('title', 'Impresión directa en caja')

@section('content')
@php
    $posUrl = route('store.pos');
    $shortcut = '"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe" --kiosk-printing --user-data-dir="C:\EdgeCaja" '.$posUrl;
@endphp
@push('head')
<style>
    /* Page-scoped: copyable shortcut command. */
    .help-code { display: flex; gap: var(--s-2); align-items: stretch; margin: var(--s-2) 0; }
    .help-code code { flex: 1; display: block; padding: .6rem .75rem; background: var(--ink); color: #f4f4f4; border-radius: var(--radius); font-size: .85rem; word-break: break-all; }
    .help-code-out { white-space: pre-wrap; }
    .help-steps ol, .help-steps ul { margin: var(--s-1) 0 0; padding-left: 1.3rem; line-height: 1.55; }
</style>
@endpush

<x-page-header title="Impresión directa en caja (Windows + Microsoft Edge)" subtitle="Configura el equipo de caja una sola vez para que el ticket se imprima sin el diálogo de impresión y la gaveta se abra sola." :back="$posUrl" back-label="Punto de venta" />

<div class="help-steps stack">
    <section class="card">
        <h2 class="h3">1. Impresora de tickets como predeterminada</h2>
        <ol>
            <li>Abre <strong>Configuración → Bluetooth y dispositivos → Impresoras y escáneres</strong>.</li>
            <li>Desactiva <strong>«Permitir que Windows administre mi impresora predeterminada»</strong>.</li>
            <li>Entra a la impresora <strong>POS-80</strong> y pulsa <strong>«Establecer como predeterminada»</strong>.</li>
            <li>En <strong>Preferencias de impresión</strong> de la POS-80: papel de 80 mm, márgenes mínimos y <strong>Cash Drawer: After Printing</strong> activo.</li>
        </ol>
    </section>

    <section class="card">
        <h2 class="h3">2. Acceso directo «Caja» de Edge</h2>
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
        <p class="muted small mt-2 mb-0"><code>--user-data-dir</code> crea un perfil de Edge solo para la caja: el Edge normal de ese equipo sigue mostrando el diálogo de impresión.</p>
    </section>

    <section class="card">
        <h2 class="h3">3. Abrir la caja desde el acceso directo</h2>
        <ol>
            <li>Cierra todas las ventanas de Edge.</li>
            <li>Abre el acceso directo <strong>Caja</strong> e inicia sesión (solo la primera vez).</li>
            <li>Haz una venta de prueba: el ticket debe salir sin diálogo y la gaveta abrirse. <strong>Abrir gaveta (F9)</strong> también debe funcionar sin diálogo.</li>
        </ol>
    </section>

    <section class="card">
        <h2 class="h3">4. Agente de caja: ticket y gaveta directo (recomendado)</h2>
        <p class="m-0">Con el agente, el ticket se imprime sin diálogo desde cualquier Edge (no hace falta el acceso directo «Caja»), la gaveta se abre al cobrar y <strong>Abrir gaveta (F9)</strong> la abre sin imprimir nada. Sin el agente se usa el diálogo de impresión. Si ya lo habías instalado, vuelve a ejecutar el instalador para actualizarlo.</p>
        <ol>
            <li>Descarga <a href="{{ asset('downloads/instalar-agente-caja.cmd') }}" download><strong>instalar-agente-caja.cmd</strong></a> en el equipo de caja.</li>
            <li>Ábrelo con doble clic. Si Windows muestra «Windows protegió su PC», pulsa <strong>Más información → Ejecutar de todas formas</strong>.</li>
            <li>Al final debe decir <strong>«Agente listo. Impresora: …»</strong> con el nombre de la POS-80. Pulsa una tecla para cerrar.</li>
            <li>En la caja pulsa <strong>Abrir gaveta (F9)</strong>. Si Edge pregunta por acceso a dispositivos de la red local, pulsa <strong>Permitir</strong>.</li>
        </ol>
        <p class="muted small mt-2 mb-0">El agente arranca solo al iniciar Windows y usa la impresora predeterminada (paso 1). Para quitarlo, borra «Rolo agente de caja» de la carpeta de inicio (<code>shell:startup</code>).</p>
    </section>

    <section class="card">
        <h2 class="h3">Probar el agente en este equipo</h2>
        <div class="cluster">
            <button class="btn btn-secondary" type="button" data-agent-test="status">Probar conexión</button>
            <button class="btn btn-secondary" type="button" data-agent-test="drawer">Probar gaveta</button>
        </div>
        <pre id="agent-test-result" class="help-code-out mono small mt-3 mb-0" hidden></pre>
    </section>

    <section class="card">
        <h2 class="h3">Si sigue apareciendo el diálogo</h2>
        <ul>
            <li>Asegúrate de abrir Edge desde el acceso directo <strong>Caja</strong>, no desde la barra de tareas.</li>
            <li>En ese Edge ve a <code>edge://settings/system</code> y desactiva <strong>«Startup boost»</strong> y <strong>«Seguir ejecutando extensiones y aplicaciones en segundo plano cuando Microsoft Edge esté cerrado»</strong>. Luego cierra Edge y vuelve a abrir el acceso directo.</li>
            <li>Si la gaveta no abre con el agente instalado, revisa que el cable de la gaveta esté conectado a la impresora POS-80 (no a la computadora) y que la POS-80 sea la impresora predeterminada.</li>
            <li>Si el ticket sale con márgenes o cortado, ajusta papel y márgenes en las preferencias de la POS-80 (paso 1): sin diálogo, Edge usa lo que tenga el driver.</li>
        </ul>
    </section>

    <section class="card">
        <h2 class="h3">Ten en cuenta</h2>
        <ul>
            <li>En la ventana <strong>Caja</strong> todo se imprime en la impresora predeterminada (tickets, gaveta, corte de caja).</li>
            <li>No imprimas etiquetas de código de barras desde esa ventana: saldrían en la impresora de tickets. Usa el Edge normal.</li>
        </ul>
    </section>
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
