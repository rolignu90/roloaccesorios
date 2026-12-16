# Guía de UI del CRM

Cómo se ven y se arman las pantallas. Todo el CSS vive en `public/css/crm.css` (CSS plano, sin build: un deploy es copiar el archivo). El layout es `resources/views/layouts/app.blade.php`. Los componentes Blade están en `resources/views/components/`.

Dirección visual: back-office denso con la identidad ROLO. Negro, naranja de señal (`--signal`) solo como acento, superficies blancas sobre fondo cálido, Oswald para títulos y cifras KPI, Space Grotesk para todo lo demás. Las cifras usan números tabulares.

## Reglas

1. **Sin `style=` en línea** salvo un valor que de verdad es único (un `width` calculado, un `grid-template-columns` muy específico). Primero busca una clase en `crm.css`.
2. **Dinero**: `<x-money :value="…" />` dentro de `<td class="num">`. En texto suelto, `money()`. Ya no lleva "USD": todo el CRM es USD. Negativo = `-$12.00` en rojo. En JS usa `crmMoney(n)`.
3. **Columnas numéricas** (dinero, cantidades, %) con `class="num"` en el `th` y el `td`: van a la derecha con números tabulares.
4. **Qué incluye un monto**: nunca un encabezado solo "Total" o "Monto". Usa:
   - `Total cobrado` (productos con IVA + envío cobrado) — es `sales.total`.
   - `Productos c/IVA`, `Productos s/IVA`.
   - `Margen real` (total cobrado − COGS − costo del courier), `Margen bruto s/IVA`, `Margen bruto c/IVA`. "Ganancia" no se usa.
   - Pon la definición en `title="…"` del `th`.
5. **Estados** con `<x-badge tone="…">Texto</x-badge>`. Tonos: `info` (abierto / pendiente), `warn` (en curso / atención), `ok` (cerrado bien), `danger` (devolución, error, sin stock), `neutral` (anulado, inactivo), `accent`, `dark`. El texto dice el estado; el color solo lo refuerza. Si el modelo tiene `statusBadgeClass()`, úsalo con `<span class="badge {{ $m->statusBadgeClass() }}">`.
6. **Códigos crudos** (`sistrack_shipping_status`, `document_type`, `payment_method`…) se muestran con su etiqueta si existe un mapa `*_LABELS`; si no existe, se deja el valor pero en `cell-sub` y no como dato principal.
7. **Fechas**: `d/m/Y` y `d/m/Y H:i`. En tablas, la hora va abajo en `cell-sub`. No uses `d/m` sin año.
8. **Formularios**: cada control con `<label for>` visible (`<x-field label="…" for="…">`). Placeholder es ejemplo, no etiqueta. Selects de pocas opciones (≤ 5) llevan `data-no-search` para no convertirse en buscador Tom Select.
9. **Tablas**: siempre `<x-table>` (envuelve en scroll horizontal). Estado vacío con `<x-empty :colspan="N" title="…">texto</x-empty>`. Totales en `<tfoot>`. Listas largas con paginación.
10. **Movimiento**: transiciones de 120–180 ms solo en color/fondo/borde. Nada de animaciones al cargar la página.
11. No cambies `id`, `name`, `data-*`, `action`, rutas, `@csrf`, `@can` ni nada que lea JavaScript. El rediseño es visual.

## Estructura de una pantalla

```blade
@section('content')
<x-page-header title="Ventas" subtitle="Precios con IVA. El total incluye el envío cobrado." :back="route('…')">
    <x-slot:actions>
        <a class="btn btn-secondary" href="…">Secundaria</a>
        <a class="btn" href="…">Acción principal</a>
    </x-slot:actions>
</x-page-header>

<nav class="pill-tabs" aria-label="Canal">…<a class="active" aria-current="page">Todas</a>…</nav>

<x-alert tone="warn">Mensaje. <x-slot:actions><a class="btn btn-sm btn-secondary" href="…">Ver</a></x-slot:actions></x-alert>

<div class="kpis">
    <x-kpi label="Ventas c/IVA" :value="money($total)" hint="12 ventas" />
    <x-kpi label="Margen real" :value="money($m)" tone="ok" />
</div>

<form class="card filter-card" method="GET" role="search" aria-label="Filtrar …">
    <div class="filters">
        <x-field label="Buscar" for="f-q" class="filter-wide"><input id="f-q" type="search" name="q"></x-field>
        <x-field label="Desde" for="f-from"><input id="f-from" type="date" name="from"></x-field>
        <div class="filters-actions"><button class="btn">Filtrar</button><a class="btn btn-ghost" href="…">Limpiar</a></div>
    </div>
</form>

<div class="card card-flush">
    <div class="card-header"><h2>Listado</h2><div class="actions">…</div></div>
    <x-table>
        <thead><tr><th>Número</th><th class="num" title="…">Total cobrado</th></tr></thead>
        <tbody>
            @forelse ($rows as $r)
                <tr><td><span class="cell-title">…</span><span class="cell-sub">…</span></td><td class="num"><x-money :value="$r->total" /></td></tr>
            @empty
                <x-empty :colspan="2" title="Sin ventas">Prueba con otros filtros.</x-empty>
            @endforelse
        </tbody>
        <tfoot><tr><td>Total</td><td class="num"><x-money :value="$sum" /></td></tr></tfoot>
    </x-table>
    <div class="card-footer">{{ $rows->links() }}</div>
</div>
@endsection
```

Herramientas secundarias (exportes, importes, acciones masivas poco usadas) van plegadas en `<details class="card disclosure">` con `<summary>` y `<div class="disclosure-body">`.

## Componentes

| Componente | Props | Uso |
|---|---|---|
| `x-page-header` | `title`, `subtitle`, `back`, `backLabel`; slot `actions` | Encabezado de página |
| `x-kpi` | `label`, `value`, `hint`, `tone` (`ok/warn/danger`), `href`, `accent` | Tarjeta de cifra, dentro de `.kpis` |
| `x-money` | `value`, `muted` | Monto con signo y color de negativo |
| `x-badge` | `tone`, `plain` | Píldora de estado |
| `x-alert` | `tone` (`info/ok/warn/danger/neutral`); slot `actions` | Aviso en la página |
| `x-table` | atributos van al `<table>` (`class="table-compact"`) | Tabla con scroll |
| `x-empty` | `title`, `colspan` | Estado vacío (fila si hay `colspan`) |
| `x-bar` | `value`, `max`, `tone`, `label` | Barra de progreso |
| `x-field` | `label`, `for`, `hint`, `error`, `required` | Campo con etiqueta y error |

## Clases

- Contenedores: `card`, `card-flush` (sin padding, para tablas), `card-header`, `card-body`, `card-footer`, `panel`, `details.disclosure`.
- Rejillas: `grid-2`, `grid-3`, `grid-4`, `grid-auto`, `grid-main-side` (contenido + columna de 340px), `stack`, `stack-sm`, `cluster`, `between`, `sticky-side`, `span-2`, `span-all`.
- Datos: `kpis`, `dl` / `dl-stack` (pares etiqueta-valor), `summary` + `summary-total` (resumen de montos), `cell-title`, `cell-sub`, `eyebrow`, `code-tag`.
- Tablas: `num`, `table-compact`, `actions-cell`, `row-muted`, `row-strong`, `total-row`, `row-detail` + `detail-grid` + `detail-box`.
- Botones: `btn`, `btn-secondary`, `btn-ghost`, `btn-danger`, `btn-danger-outline`, `btn-sm`, `btn-link`, `toggle-chip`. Menú: `details.action-menu` + `action-menu-panel`.
- Formularios: `filters`, `filter-wide`, `filters-actions`, `filter-card`, `filter-note`, `field`, `field-hint`, `field-error`, `check`, `form-section`, `form-section-title`, `form-actions`.
- Texto: `muted`, `faint`, `small`, `text-xs`, `strong`, `fw-700`, `mono`, `tabular`, `nowrap`, `truncate`, `text-right`, `text-center`, `text-ok`, `text-warn`, `text-danger`, `text-info`, `text-accent`.
- Espacio: `mt-0..6`, `mb-0..6`, `m-0`, `p-0`, `w-full`, `w-auto`, `hidden`, `divider`.
- Modal: `modal` > `modal-backdrop` + `modal-panel` (`modal-panel-lg`), `modal-log`.

Las clases viejas (`topbar`, `meta`, `search`, `badge-off`, `flash`, `errors`) siguen funcionando para pantallas que no se han migrado.
