@extends('layouts.app')

@section('title', 'Ventas')

@section('content')
@php
    $currentChannel = array_key_exists((string) request('channel'), \App\Models\Sale::CHANNEL_LABELS) ? request('channel') : '';
    $pendingSync = (int) ($pendingSyncCount ?? 0);
    $hasFilters = collect(request()->only(['q', 'from', 'to', 'seller_id', 'status', 'shipping', 'shipping_carrier_id', 'tnt_delivery_type', 'store_id']))->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
@endphp

<x-page-header title="Ventas" subtitle="Precios con IVA. El total incluye el envío cobrado.">
    <x-slot:actions>
        @can('pos.sell')<a class="btn btn-secondary" href="{{ route('store.pos') }}">Punto de venta</a>@endcan
        @can('sales.create')<a class="btn btn-secondary" href="{{ route('sales.whatsapp.create') }}">Pegar WhatsApp</a>@endcan
        @can('sales.create')<a class="btn" href="{{ route('sales.sales.create') }}">Nueva venta en línea</a>@endcan
    </x-slot:actions>
</x-page-header>

<nav class="pill-tabs" aria-label="Canal">
    <a href="{{ route('sales.sales.index', request()->except(['channel', 'store_id', 'page'])) }}" class="{{ $currentChannel === '' ? 'active' : '' }}" @if ($currentChannel === '') aria-current="page" @endif>Todas</a>
    @foreach (\App\Models\Sale::CHANNEL_LABELS as $value => $label)
        <a href="{{ route('sales.sales.index', array_merge(request()->except(['channel', 'store_id', 'page']), ['channel' => $value])) }}" class="{{ $currentChannel === $value ? 'active' : '' }}" @if ($currentChannel === $value) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>

@if (($stuckCount ?? 0) > 0 && ! request()->boolean('stuck_in_transit'))
    <x-alert tone="warn">
        Hay <strong>{{ $stuckCount }}</strong> venta(s) en ruta hace 7 días o más.
        <x-slot:actions><a class="btn btn-sm btn-secondary" href="{{ route('sales.sales.index', ['stuck_in_transit' => 1]) }}">Ver atascadas</a></x-slot:actions>
    </x-alert>
@endif

@if ($pendingSync > 0 && ! request()->boolean('pending_sync'))
    <x-alert tone="info">
        Hay <strong>{{ $pendingSync }}</strong> venta(s) enviadas a Sistrack pendientes de sincronizar estado (Confirmada / En ruta).
        <x-slot:actions><a class="btn btn-sm btn-secondary" href="{{ route('sales.sales.index', ['pending_sync' => 1]) }}">Ver pendientes</a></x-slot:actions>
    </x-alert>
@endif

@if (request()->boolean('stuck_in_transit'))
    <x-alert tone="warn">
        Mostrando ventas <strong>en ruta hace 7 días o más</strong>. Puedes marcarlas como entregadas, devolución o anularlas.
        <x-slot:actions><a class="btn btn-sm btn-secondary" href="{{ route('sales.sales.index') }}">Volver al listado</a></x-slot:actions>
    </x-alert>
@endif

@if (request()->boolean('pending_sync'))
    <x-alert tone="info">
        Mostrando ventas <strong>pendientes de sincronizar</strong> con Sistrack. Usa “Sincronizar estados”; no hace falta seleccionar.
        <x-slot:actions><a class="btn btn-sm btn-secondary" href="{{ route('sales.sales.index') }}">Volver al listado</a></x-slot:actions>
    </x-alert>
@endif

<form class="card filter-card" method="GET" action="{{ route('sales.sales.index') }}" id="sales-filter-form" role="search" aria-label="Filtrar ventas">
    <div class="filters">
        <x-field label="Buscar" for="f-q" class="filter-wide">
            <input id="f-q" type="search" name="q" value="{{ request('q') }}" placeholder="Número, cliente, teléfono o vendedor">
        </x-field>
        <x-field label="Desde" for="f-from">
            <input id="f-from" type="date" name="from" value="{{ request('from') }}">
        </x-field>
        <x-field label="Hasta" for="f-to">
            <input id="f-to" type="date" name="to" value="{{ request('to') }}">
        </x-field>
        <x-field label="Vendedor" for="f-seller">
            <select id="f-seller" name="seller_id">
                <option value="">Todos</option>
                @foreach ($sellers as $seller)
                    <option value="{{ $seller->id }}" @selected((string) request('seller_id') === (string) $seller->id)>{{ $seller->code }} — {{ $seller->name }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Estado" for="f-status">
            <select id="f-status" name="status">
                <option value="">Todos</option>
                @foreach (\App\Models\Sale::STATUS_LABELS as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Envío" for="f-shipping">
            <select id="f-shipping" name="shipping">
                <option value="">Todos</option>
                <option value="with" @selected(request('shipping') === 'with')>Con envío</option>
                <option value="without" @selected(request('shipping') === 'without')>Sin envío</option>
            </select>
        </x-field>
        <x-field label="Repartidor" for="f-carrier">
            <select id="f-carrier" name="shipping_carrier_id">
                <option value="">Todos</option>
                @foreach ($shippingCarriers as $carrier)
                    <option value="{{ $carrier->id }}" @selected((string) request('shipping_carrier_id') === (string) $carrier->id)>{{ $carrier->name }}{{ $carrier->is_active ? '' : ' (inactivo)' }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Tipo de envío" for="f-tnt-type">
            <select id="f-tnt-type" name="tnt_delivery_type">
                <option value="">Todos</option>
                @foreach (\App\Support\TntAgencies::TYPE_LABELS as $value => $label)
                    <option value="{{ $value }}" @selected(request('tnt_delivery_type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        @if ($currentChannel === \App\Models\Sale::CHANNEL_STORE && $stores->count() > 1)
            <x-field label="Tienda" for="f-store">
                <select id="f-store" name="store_id">
                    <option value="">Todas</option>
                    @foreach ($stores as $store)
                        <option value="{{ $store->id }}" @selected((string) request('store_id') === (string) $store->id)>{{ $store->name }}</option>
                    @endforeach
                </select>
            </x-field>
        @endif
        @if (request()->boolean('stuck_in_transit'))
            <input type="hidden" name="stuck_in_transit" value="1">
        @endif
        @if (request()->boolean('pending_sync'))
            <input type="hidden" name="pending_sync" value="1">
        @endif
        @if ($currentChannel !== '')
            <input type="hidden" name="channel" value="{{ $currentChannel }}">
        @endif
        <div class="filters-actions">
            <button class="btn" type="submit">Filtrar</button>
            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('sales.sales.index', $currentChannel !== '' ? ['channel' => $currentChannel] : []) }}">Limpiar</a>
            @endif
            <button class="btn btn-secondary" type="button" id="export-report-btn" data-url="{{ route('sales.sales.export-report') }}">Exportar CSV</button>
        </div>
    </div>
    <p class="filter-note">El CSV usa estos filtros e incluye cliente, productos, costo (COGS) y margen real. Sin estado elegido se excluyen anuladas.</p>
</form>

<details class="card disclosure mb-4">
    <summary>
        <span>Excel T&amp;T del día <span class="muted">· importación masiva de ventas Express confirmadas</span></span>
    </summary>
    <div class="disclosure-body">
        <form class="cluster" method="GET" action="{{ route('sales.sales.export-labels') }}">
            <x-field label="Día" for="export_date" class="mb-0">
                <input id="export_date" type="date" name="date" value="{{ request('date', now()->toDateString()) }}">
            </x-field>
            <label class="check mt-4"><input type="checkbox" name="include_exported" value="1"> Incluir ya exportadas</label>
            <button class="btn btn-secondary mt-4" type="submit">Descargar Excel</button>
        </form>
        <p class="filter-note">
            Súbelo en <a href="{{ config('tnt.panel_url') }}" target="_blank" rel="noopener">xpress.facilitoerp.com</a>.
            Cada venta queda marcada como <strong>Exportada a T&amp;T</strong> para no duplicarla en el siguiente lote.
            @if (config('sistrack.enabled'))
                <strong>Sincronizar estados</strong> toma las ventas enviadas que aún no están en Entregada o Devolución.
            @endif
        </p>
    </div>
</details>

<form method="POST" action="{{ route('sales.sales.export-labels.selected') }}" id="export-selected-form">
    @csrf
    <div class="card card-flush">
        <div class="card-header">
            <div>
                <h2>Listado</h2>
                <span class="muted" id="export-selected-count" aria-live="polite">0 seleccionadas</span>
            </div>
            <div class="actions">
                <button type="button" class="btn btn-sm btn-ghost" id="select-exportable">Marcar pendientes</button>
                <button type="button" class="btn btn-sm btn-ghost" id="clear-export-selection">Limpiar</button>
                <label class="check small"><input type="checkbox" name="include_exported" value="1"> Incluir ya exportadas</label>
                <button class="btn btn-sm" type="submit" id="export-selected-btn" disabled>Exportar Excel T&amp;T</button>
                @if (config('sistrack.enabled'))
                    @php $courierLabel = courier_name(); @endphp
                    <button class="btn btn-sm btn-secondary" type="button" id="sistrack-selected-btn" disabled>Enviar a {{ $courierLabel }}</button>
                    <button
                        class="btn btn-sm btn-secondary"
                        type="button"
                        id="sistrack-sync-btn"
                        data-pending-url="{{ route('sales.sales.sync-sistrack-status.pending') }}"
                        data-pending-count="{{ $pendingSync }}"
                        @if ($pendingSync === 0) disabled @endif
                    >Sincronizar estados{{ $pendingSync > 0 ? ' ('.$pendingSync.')' : '' }}</button>
                @endif
                @if (request()->boolean('stuck_in_transit'))
                    <button class="btn btn-sm" type="submit" formaction="{{ route('sales.sales.mark-delivered') }}" id="mark-delivered-btn" disabled
                        onclick="return confirm('¿Marcar como entregadas las ventas seleccionadas?')">Marcar entregadas</button>
                    <button class="btn btn-sm btn-secondary" type="submit" formaction="{{ route('sales.sales.mark-returned') }}" id="mark-returned-btn" disabled
                        onclick="return confirm('¿Marcar como devolución las ventas seleccionadas?\n\nSe reingresa stock (producto devuelto).')">Marcar devolución</button>
                    <button class="btn btn-sm btn-danger" type="submit" formaction="{{ route('sales.sales.void-many') }}" id="void-many-btn" disabled
                        onclick="return confirm('¿Anular las ventas seleccionadas?\n\nPedido sin ciclo cerrado; se restaura stock.')">Anular</button>
                @endif
            </div>
        </div>

        <x-table>
            <thead>
                <tr>
                    <th style="width:2.5rem">
                        <input type="checkbox" id="select-all-exportable" title="Marcar todas las exportables cargadas" aria-label="Marcar todas las exportables cargadas">
                    </th>
                    <th>Número</th>
                    <th>Fecha</th>
                    <th>Cliente</th>
                    <th>Vendedor</th>
                    <th>Envío</th>
                    <th class="num" title="Productos con IVA + envío cobrado">Total cobrado</th>
                    @can('inventory.costs')
                        <th class="num" title="Total cobrado − costo de productos − costo del courier">Margen real</th>
                    @endcan
                    <th>Estado</th>
                    <th>{{ courier_name() }}</th>
                </tr>
            </thead>
            <tbody id="sales-infinite-body"
                   data-next-url="{{ $sales->hasMorePages() ? $sales->nextPageUrl().(str_contains($sales->nextPageUrl(), '?') ? '&' : '?').'infinite=1' : '' }}"
                   data-total="{{ $sales->total() }}">
                @include('sales.sales._rows', ['sales' => $sales])
            </tbody>
        </x-table>
        <div class="card-footer small muted" id="sales-infinite-status">
            Mostrando {{ $sales->count() }} de {{ $sales->total() }}
            @if ($sales->hasMorePages())
                · sigue bajando para cargar más
            @endif
        </div>
        <div id="sales-infinite-sentinel" style="height:1px"></div>
    </div>
</form>

<div id="sistrack-modal" class="modal" hidden aria-hidden="true">
    <div class="modal-backdrop"></div>
    <div class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="sistrack-modal-title">
        <h2 id="sistrack-modal-title">Progreso Sistrack</h2>
        <p class="muted" id="sistrack-modal-current">Preparando…</p>
        <div class="bar bar-accent"><span id="sistrack-modal-bar" style="width:0%"></span></div>
        <p class="strong mt-3" id="sistrack-modal-count">0 / 0 ventas</p>
        <ul id="sistrack-modal-log" class="modal-log"></ul>
        <div class="actions mt-4" style="justify-content:flex-end">
            <button type="button" class="btn btn-secondary" id="sistrack-modal-close" hidden>Cerrar</button>
        </div>
    </div>
</div>

<script>
(() => {
    const reportBtn = document.getElementById('export-report-btn');
    reportBtn?.addEventListener('click', () => {
        const filterForm = document.getElementById('sales-filter-form');
        const base = reportBtn.dataset.url;
        if (!filterForm || !base) return;

        const url = new URL(base, window.location.origin);
        new FormData(filterForm).forEach((value, key) => {
            if (String(value).trim() !== '') {
                url.searchParams.set(key, String(value));
            }
        });
        window.location.href = url.toString();
    });

    const form = document.getElementById('export-selected-form');
    const tbody = document.getElementById('sales-infinite-body');
    const statusEl = document.getElementById('sales-infinite-status');
    const sentinel = document.getElementById('sales-infinite-sentinel');
    const boxes = () => [...document.querySelectorAll('input[name="sale_ids[]"]')];
    const exportBoxes = () => [...document.querySelectorAll('[data-export-sale]')];
    const sistrackBoxes = () => [...document.querySelectorAll('[data-sistrack-sale]')];
    const stuckBoxes = () => [...document.querySelectorAll('[data-stuck-sale]')];
    const countEl = document.getElementById('export-selected-count');
    const exportBtn = document.getElementById('export-selected-btn');
    const sistrackBtn = document.getElementById('sistrack-selected-btn');
    const syncBtn = document.getElementById('sistrack-sync-btn');
    const markDeliveredBtn = document.getElementById('mark-delivered-btn');
    const markReturnedBtn = document.getElementById('mark-returned-btn');
    const voidManyBtn = document.getElementById('void-many-btn');
    const selectAll = document.getElementById('select-all-exportable');
    const csrf = form?.querySelector('input[name="_token"]')?.value || '';
    const modalTitle = document.getElementById('sistrack-modal-title');
    const modal = document.getElementById('sistrack-modal');
    const modalCurrent = document.getElementById('sistrack-modal-current');
    const modalCount = document.getElementById('sistrack-modal-count');
    const modalBar = document.getElementById('sistrack-modal-bar');
    const modalLog = document.getElementById('sistrack-modal-log');
    const modalClose = document.getElementById('sistrack-modal-close');

    let loading = false;
    let nextUrl = tbody?.dataset.nextUrl || '';
    let sending = false;

    const loadedCount = () => tbody ? tbody.querySelectorAll('tr[data-sale-row]').length : 0;
    const totalCount = () => Number(tbody?.dataset.total || 0);

    tbody?.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-sale-items-toggle]');
        if (!btn || !tbody.contains(btn)) return;

        const targetId = btn.getAttribute('data-target');
        const panel = targetId ? document.getElementById(targetId) : null;
        if (!panel) return;

        const open = panel.hasAttribute('hidden');
        if (open) {
            panel.removeAttribute('hidden');
            btn.setAttribute('aria-expanded', 'true');
            const label = btn.querySelector('[data-toggle-label]');
            if (label) label.textContent = '▾';
        } else {
            panel.setAttribute('hidden', '');
            btn.setAttribute('aria-expanded', 'false');
            const label = btn.querySelector('[data-toggle-label]');
            if (label) label.textContent = '▸';
        }
    });

    const syncStatus = () => {
        if (!statusEl) return;
        const loaded = loadedCount();
        const total = totalCount();
        if (total === 0) {
            statusEl.textContent = 'Sin ventas registradas.';
            return;
        }
        statusEl.textContent = nextUrl
            ? `Mostrando ${loaded} de ${total} · sigue bajando para cargar más`
            : `Mostrando ${loaded} de ${total}`;
    };

    const sync = () => {
        const selected = boxes().filter((el) => el.checked).length;
        const exportSelected = exportBoxes().filter((el) => el.checked).length;
        const sistrackSelected = sistrackBoxes().filter((el) => el.checked).length;
        const stuckSelected = stuckBoxes().filter((el) => el.checked).length;
        const total = boxes().length;
        if (countEl) countEl.textContent = selected + ' seleccionada' + (selected === 1 ? '' : 's');
        if (exportBtn) exportBtn.disabled = exportSelected === 0 || sending;
        if (sistrackBtn) sistrackBtn.disabled = sistrackSelected === 0 || sending;
        if (syncBtn) {
            const pending = Number(syncBtn.dataset.pendingCount || 0);
            syncBtn.disabled = pending === 0 || sending;
        }
        if (markDeliveredBtn) markDeliveredBtn.disabled = stuckSelected === 0 || sending;
        if (markReturnedBtn) markReturnedBtn.disabled = stuckSelected === 0 || sending;
        if (voidManyBtn) voidManyBtn.disabled = stuckSelected === 0 || sending;
        if (selectAll) {
            selectAll.checked = total > 0 && selected === total;
            selectAll.indeterminate = selected > 0 && selected < total;
        }
        syncStatus();
    };

    const openModal = (total, title) => {
        if (!modal) return;
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        if (modalTitle) modalTitle.textContent = title || 'Progreso Sistrack';
        if (modalLog) modalLog.innerHTML = '';
        if (modalClose) modalClose.hidden = true;
        if (modalCurrent) modalCurrent.textContent = 'Preparando…';
        if (modalCount) modalCount.textContent = `0 / ${total} ventas`;
        if (modalBar) modalBar.style.width = '0%';
    };

    const closeModal = () => {
        if (!modal) return;
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
    };

    const appendLog = (text, type) => {
        if (!modalLog) return;
        const li = document.createElement('li');
        li.className = type || '';
        li.textContent = text;
        modalLog.appendChild(li);
        modalLog.scrollTop = modalLog.scrollHeight;
    };

    const sendSelectedToSistrack = async () => {
        const selected = sistrackBoxes().filter((el) => el.checked);
        if (!selected.length || sending) return;
        if (!confirm(`¿Enviar ${selected.length} venta(s) a Sistrack?`)) return;

        sending = true;
        sync();
        openModal(selected.length, 'Enviando a Sistrack');

        let ok = 0;
        let fail = 0;

        for (let i = 0; i < selected.length; i++) {
            const el = selected[i];
            const number = el.dataset.saleNumber || el.value;
            const url = el.dataset.sendUrl;
            const step = i + 1;

            if (modalCurrent) modalCurrent.textContent = `Enviando venta ${number}`;
            if (modalCount) modalCount.textContent = `${step} / ${selected.length} ventas`;
            if (modalBar) modalBar.style.width = `${Math.round((step / selected.length) * 100)}%`;

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({}),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || data.ok === false) {
                    fail += 1;
                    appendLog(`${number}: ${data.message || 'Error al enviar'}`, 'fail');
                } else {
                    ok += 1;
                    appendLog(`${number}: enviada`, 'ok');
                    const row = el.closest('tr');
                    el.replaceWith(Object.assign(document.createElement('span'), {
                        className: 'muted',
                        title: 'Ya enviada a Sistrack',
                        textContent: '—',
                    }));
                    const badgeCell = row?.querySelector('td:last-child');
                    if (badgeCell) {
                        badgeCell.innerHTML = '<span class="badge badge-ok">Enviado a Sistrack</span>';
                    }
                }
            } catch (err) {
                fail += 1;
                appendLog(`${number}: ${err.message || 'Error de red'}`, 'fail');
            }
        }

        if (modalCurrent) {
            modalCurrent.textContent = fail
                ? `Listo: ${ok} enviada(s), ${fail} fallida(s).`
                : `Listo: ${ok} venta(s) enviada(s).`;
        }
        if (modalClose) modalClose.hidden = false;
        sending = false;
        sync();
    };

    const syncSelectedStatuses = async () => {
        if (sending) return;

        const pendingUrl = syncBtn?.dataset.pendingUrl;
        if (!pendingUrl) {
            alert('No está configurada la sincronización.');
            return;
        }

        sending = true;
        sync();
        openModal(1, 'Sincronizando estados');
        if (modalCurrent) modalCurrent.textContent = 'Buscando ventas pendientes…';

        let queue = [];
        try {
            const res = await fetch(pendingUrl, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                throw new Error(data.message || 'No se pudo obtener el listado pendiente');
            }
            queue = Array.isArray(data.sales) ? data.sales : [];
            if (syncBtn) {
                syncBtn.dataset.pendingCount = String(data.count ?? queue.length);
                syncBtn.textContent = (data.count ?? queue.length) > 0
                    ? `Sincronizar estados (${data.count ?? queue.length})`
                    : 'Sincronizar estados';
            }
        } catch (err) {
            sending = false;
            sync();
            closeModal();
            alert(err.message || 'Error al buscar pendientes');
            return;
        }

        if (!queue.length) {
            sending = false;
            sync();
            if (modalCurrent) modalCurrent.textContent = 'No hay ventas pendientes de sincronizar.';
            if (modalClose) modalClose.hidden = false;
            return;
        }

        if (!confirm(`¿Sincronizar ${queue.length} venta(s) pendientes desde Sistrack?`)) {
            sending = false;
            sync();
            closeModal();
            return;
        }

        openModal(queue.length, 'Sincronizando estados');

        let ok = 0;
        let changed = 0;
        let fail = 0;

        for (let i = 0; i < queue.length; i++) {
            const item = queue[i];
            const number = item.number || item.id;
            const url = item.sync_url;
            const step = i + 1;

            if (!url) {
                fail += 1;
                appendLog(`${number}: falta URL de sincronización`, 'fail');
                continue;
            }

            if (modalCurrent) modalCurrent.textContent = `Sincronizando venta ${number}`;
            if (modalCount) modalCount.textContent = `${step} / ${queue.length} ventas`;
            if (modalBar) modalBar.style.width = `${Math.round((step / queue.length) * 100)}%`;

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({}),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || data.ok === false) {
                    fail += 1;
                    appendLog(`${number}: ${data.message || 'Error al sincronizar'}`, 'fail');
                } else {
                    ok += 1;
                    if (data.changed) changed += 1;
                    appendLog(`${number}: ${data.message || 'OK'}`, 'ok');
                }
            } catch (err) {
                fail += 1;
                appendLog(`${number}: ${err.message || 'Error de red'}`, 'fail');
            }
        }

        if (modalCurrent) {
            modalCurrent.textContent = fail
                ? `Listo: ${ok} ok (${changed} cambiaron), ${fail} fallida(s).`
                : `Listo: ${ok} sincronizada(s), ${changed} con cambio.`;
        }
        if (modalClose) modalClose.hidden = false;
        if (syncBtn) {
            // Tras sync, lo pendiente baja; el reload al cerrar refresca el contador exacto.
            const remaining = Math.max(0, queue.length - changed);
            syncBtn.dataset.pendingCount = String(remaining);
        }
        sending = false;
        sync();
    };

    const loadMore = async () => {
        if (loading || !nextUrl || !tbody) return;
        loading = true;
        if (statusEl) statusEl.textContent = 'Cargando más ventas…';

        try {
            const res = await fetch(nextUrl, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });
            if (!res.ok) throw new Error('No se pudo cargar más ventas');
            const data = await res.json();
            tbody.querySelector('[data-empty-row]')?.remove();
            if (data.html) tbody.insertAdjacentHTML('beforeend', data.html);
            nextUrl = data.next_page_url || '';
            if (tbody) tbody.dataset.nextUrl = nextUrl;
            if (data.total != null && tbody) tbody.dataset.total = String(data.total);
            sync();
        } catch (err) {
            if (statusEl) statusEl.textContent = 'Error al cargar. Intenta de nuevo bajando el scroll.';
            console.error(err);
        } finally {
            loading = false;
        }
    };

    selectAll?.addEventListener('change', () => {
        boxes().forEach((el) => { el.checked = selectAll.checked; });
        sync();
    });
    document.getElementById('select-exportable')?.addEventListener('click', () => {
        boxes().forEach((el) => { el.checked = false; });
        exportBoxes().filter((el) => !('tntExported' in el.dataset)).forEach((el) => { el.checked = true; });
        sync();
    });
    document.getElementById('clear-export-selection')?.addEventListener('click', () => {
        boxes().forEach((el) => { el.checked = false; });
        sync();
    });
    form?.addEventListener('change', (e) => {
        if (e.target.matches('input[name="sale_ids[]"]')) sync();
    });
    form?.addEventListener('submit', (e) => {
        if (exportBoxes().filter((el) => el.checked).length === 0) {
            e.preventDefault();
            alert('Selecciona al menos una venta exportable.');
        }
    });
    sistrackBtn?.addEventListener('click', sendSelectedToSistrack);
    syncBtn?.addEventListener('click', syncSelectedStatuses);
    modalClose?.addEventListener('click', () => {
        closeModal();
        // Recargar para sincronizar badges/filtros tras envíos parciales.
        window.location.reload();
    });

    if (sentinel && 'IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting)) loadMore();
        }, { rootMargin: '240px 0px' });
        observer.observe(sentinel);
    }

    sync();
})();
</script>
@endsection
