# Traspaso del proyecto (16 dic 2026)

Para la IA que sigue con el CRM de ROLO Accesorios. Lee esto completo antes de tocar algo. Después lee `docs/CRM.md` (el dominio) y `docs/UI.md` (cómo se arman las pantallas).

## 1. Reglas que no se negocian

- **Secretos**: no imprimas ni copies tokens, contraseñas ni el contenido de ningún `.env` (local ni de producción). No los pegues en el chat ni en archivos del repo.
- **Git**: no hagas commit ni push salvo que el usuario lo pida en ese momento. Nunca `--no-verify`, `--amend` ni `push --force`. No uses `git stash`, `reset` ni `checkout` sobre archivos con cambios.
- **Producción** (`https://ventas.roloaccesorios.com`, `root@67.205.150.61`, app en `/var/www/ventas.roloaccesorios.com`, llave `~/.ssh/id_ed25519_rolo_ventas`):
  - Consultar por SSH para diagnosticar está bien.
  - No crees ventas, no cambies estados, no muevas stock y no borres datos salvo que el usuario lo pida en ese turno.
  - Estados de venta y stock pasan por `SaleService` y `FifoInventoryService`, nunca por un `UPDATE` directo.
  - La carpeta no es un clon de git. Un deploy es copiar los archivos tocados con `scp`. Nunca subas `.env`, `vendor`, `node_modules` ni `.git`. Después: `php artisan view:clear && php artisan route:clear` (y `config:clear` si tocaste `config/`).
  - No dejes scripts PHP en el servidor.
- **WhatsApp**: si el usuario pega pedidos, sigue `.cursor/skills/whatsapp-sales-import/SKILL.md`. API `POST /api/agent/v1/whatsapp-orders` con el Bearer de `~/.config/rolo/agent_token` (no lo imprimas). No mandes esas ventas a Sistrack.
- **Al terminar cada cambio** di qué quedó solo en local, qué subiste a producción y qué falta en GitHub.

## 2. Ambiente local

El repo está en iCloud: `~/Library/Mobile Documents/com~apple~CloudDocs/Desktop/Projects/rolo-inventory-sales`.

**Problema**: iCloud descarga bajo demanda (`vendor/` tiene ~60% de archivos solo en la nube). Sail monta esa carpeta y PHP falla con `Resource deadlock avoided`. Por eso la app **no** se corre con `sail up` del repo. Se corre desde una copia local:

| Qué | Dónde |
|---|---|
| Repo (aquí se edita) | carpeta de iCloud de arriba |
| Copia que corre (con su `vendor/`) | `~/rolo-run` |
| MySQL | contenedor `rolo-inventory-sales-mysql-1` del compose del repo, publicado en `127.0.0.1:3308`, base `rolo_inventory_sales` |
| Usuario local para entrar | `~/.config/rolo/local_login` (`user=` / `password=`; solo local, no lo imprimas) |
| App | `http://127.0.0.1:8888` |

Scripts en `scripts/local/` (configuración en `env.sh`):

- `setup-run-copy.sh` — solo si `~/rolo-run` no existe: crea la copia, `composer install`, levanta MySQL.
- `serve.sh` — sincroniza y sirve en :8888 (deja la terminal ocupada).
- `sync.sh` — copia `app/ resources/ routes/ config/ database/ public/css …` del repo a `~/rolo-run` y limpia vistas. **Corre esto después de cada edición** antes de mirar la página.
- `check-pages.sh /ruta1 /ruta2 …` — entra con el usuario local y pide cada página: estado HTTP, título, errores y cuántos `style=` quedan.
- `check-hooks.py [ruta de vista]` — compara cada vista contra `HEAD` y avisa si se perdió un `id`, `name`, `data-*`, `route()`, `@can`, `@csrf`, selector de JS, etc. Sin argumentos revisa todas las vistas cambiadas. Contra `HEAD` hoy da 1 aviso conocido y correcto: `layouts/app.blade.php` "MISSING data-open" (era un selector del CSS en línea que se movió a `crm.css`; el JS lo sigue poniendo).

Para comandos `artisan` contra la base local: `cd ~/rolo-run && DB_HOST=127.0.0.1 DB_PORT=3308 php artisan …`.

Si MySQL no está arriba: `cd <repo> && ./vendor/bin/sail up -d mysql` (solo levanta el contenedor de la base, que no lee el repo).

**Base local = copia de producción del 16 dic 2026** (5,359 ventas, 4,504 clientes, 141 productos). Tiene datos personales reales: no la exportes ni la subas a ningún lado. Respaldo de la base de prueba anterior: no se conservó fuera de la carpeta temporal de la sesión. Si necesitas refrescarla, pide permiso al usuario; el método fue `mysqldump --single-transaction` por SSH leyendo las credenciales del `.env` del servidor sin mostrarlas, excluyendo `sessions`, `cache` y `cache_locks`, e importando en el contenedor. Después hay que volver a crear el usuario local: `php artisan users:create-admin <usuario> --password=<la de local_login>` y poner `must_change_password = false`.

## 3. Estado del trabajo

### Git
- `main` local va **2 commits adelante** de `origin/main` (`cffa52f` teléfonos T&T, `6043a83` WhatsApp/control/T&T/decisiones). GitHub no los tiene.
- Encima hay cambios **sin commit**: duplicar envíos en logística (anteriores a esta sesión) + todo lo de abajo. Nada de esto está en GitHub.

### Hecho en esta sesión

**Subido a producción el 16 dic 2026** (todo lo de abajo: rediseño, los 2 arreglos e IA). 164 archivos por `tar`, verificados por `md5sum`. Migración `2026_12_16_100000` corrida. `AGENT_MCP_TOKEN` generado en el `.env` del servidor. Respaldo de los 123 archivos reemplazados: `/root/backup-pre-ai-20261216.tgz` en el servidor. Las notas "Producción todavía tiene el bug" de abajo ya no aplican. Sigue sin commit ni push a GitHub.

1. **Rediseño visual completo** (116 vistas).
   - CSS nuevo en `public/css/crm.css` (CSS plano, sin build). El layout `resources/views/layouts/app.blade.php` ya no tiene estilos en línea y lo carga con `?v=filemtime`.
   - 9 componentes Blade en `resources/views/components/`: `page-header`, `kpi`, `money`, `badge`, `alert`, `table`, `empty`, `bar`, `field`. Nuevo parcial `consignments/_status.blade.php`.
   - Guía: `docs/UI.md`. Síguela para cualquier pantalla nueva.
   - `money()` (`app/Support/helpers.php`) ya no agrega " USD" y pone el signo antes: `-$12.00`. En JS: `window.crmMoney(n)` (definido en el layout).
   - `Sale::statusBadgeClass()`: confirmada = azul (`badge-info`), en ruta = ámbar, entregada = verde, devolución = rojo, anulada = gris.
   - Etiquetas: "Ganancia" pasó a "Margen real"; los "Total" dicen qué incluyen ("Total cobrado" = productos c/IVA + envío) con `title=` de definición.
   - `style=` en línea: de 1,394 a ~51 (los que quedan son `display:none` que el JS alterna o valores únicos).
   - Verificado: `check-hooks.py` 0 problemas en 128 vistas, `view:cache` compila, 45 páginas responden 200 con datos de producción. No se probó enviar formularios.
2. **Bug en Nueva venta** (`resources/views/sales/sales/create.blade.php`): dos llamadas a `bindProductPriceHandlers`, función borrada en `daaba9e`, cortaban el script. Sin la protección de doble envío y sin el arranque de los campos de envío. Se quitaron las llamadas y se conserva el monto de envío escrito a mano al volver de un error de validación. **Producción todavía tiene el bug.**
3. **Bandeja WhatsApp** (`app/Models/WhatsAppCloudMessage.php`): faltaba `protected $table = 'whatsapp_cloud_messages';` (Laravel buscaba `whats_app_cloud_messages`). En producción la bandeja da 500 y el webhook no podría guardar mensajes. **Producción todavía tiene el bug.**
4. `scripts/local/*`, `docs/UI.md` y este archivo son nuevos.
5. **IA conectada al CRM** (16 dic, solo local): conector MCP `/api/mcp` + Asistente IA `/asistente`, 13 herramientas con confirmación en dos pasos y bitácora `agent_actions`. Migración nueva `2026_12_16_100000_create_agent_actions_table` (corrida en local, no en producción). Permiso nuevo `assistant.use`. Variables nuevas `AGENT_MCP_TOKEN`, `AGENT_CONFIRMATION_TTL`, `AI_*`. Ver `docs/AI.md`. Para subirlo: además de los archivos, `php artisan migrate --force` y `config:clear`.

### Para subir todo esto a producción (cuando el usuario lo pida)

Copiar con `scp` a la misma ruta relativa:
- `public/css/crm.css`
- `resources/views/components/` (carpeta completa, es nueva)
- `resources/views/layouts/app.blade.php`
- todas las vistas modificadas: `git status --short resources/views` las lista (incluye `consignments/_status.blade.php`, nuevo)
- `app/Support/helpers.php`, `app/Models/Sale.php`, `app/Models/WhatsAppCloudMessage.php`
- **Cuidado**: `routes/web.php` y los archivos de logística ya tenían cambios de "duplicar envíos". El 15 dic esos archivos coincidían con producción; confirma con `md5sum` antes de pisar algo.

Después en el servidor: `php artisan view:clear && php artisan route:clear`. Revisa `storage/logs/laravel.log` y abre Ventas, Nueva venta, Decisiones y Contabilidad. Comparar `md5sum` local vs servidor antes y después ayuda a saber qué cambió.

## 4. Pendientes (en orden sugerido)

### Bugs de datos encontrados en la auditoría (no tocados)
1. **Precio que se mueve un centavo al editar una venta.** `SaleService` guarda `unit_price_without_vat` redondeado a 2 decimales ($17.95 → 15.88) y al recalcular hace ×1.13 → $17.94. Pasa en `recalculateTotals`, `updateDiscounts` y `updateItem`. Arreglo: guardar en `sale_items` el precio con IVA que se escribió y derivar el sin IVA.
2. **Logística paga de menos al cliente.** `markReturned`/`void` ponen `payable_to_client = 0`; si luego pasa a entregado (la sync del courier lo hace) `markDelivered` no lo recalcula (`LogisticsShipmentService.php` ~165) y la liquidación suma 0.
3. **La venta no guarda su dirección de entrega.** Sistrack/T&T leen los datos actuales del cliente y los imports de WhatsApp/web los sobrescriben: una venta vieja pendiente sale a la dirección nueva. Arreglo: copiar destinatario, teléfono, dirección, depto y municipio a `sales` al crear.
4. **Editar una venta vieja recalcula costo/comisión del carrier y el envío gratis con las tarifas de hoy** (`recalculateTotals` ~658-679).
5. **Movimientos por lote no cuadran con `quantity_remaining`** cuando una entrada cubre ventas on demand (`FifoInventoryService` ~52-71 y ~516-526).

Para cada uno: muestra el plan al usuario antes de tocar dinero o stock, escribe tests, y no corras correcciones sobre datos de producción sin permiso.

### Datos repetidos (limpieza)
- El total de la venta se calcula en 4 lugares (3 en `SaleService` + el JS de `create.blade.php`). El envío default `3` aparece literal en 4 sitios.
- `SistrackSyncService` y `LogisticsSistrackSyncService` son casi copias (~700 líneas cada uno) con las mismas 9 columnas en `sales` y `logistics_shipments`.
- Precios masivos escribe la promo vieja en los 3 canales y borra las promos por canal (`ProductController` ~205-224).
- Columnas sin uso: `sellers.commission_percent`, `cash_sessions.opened_by/closed_by` (texto), `sistrack_order_id` (= `number`).

### Diseño (restos)
- La pantalla de login (`resources/views/auth/`) no se migró: tiene su propio estilo y animación de entrada.
- Códigos crudos sin etiqueta: `sistrack_shipping_status`, `document_type`, `payment_method`, `item_type`, `reason` de caja. Falta un mapa `*_LABELS` en cada modelo.
- `inventory/stock/create` y `edit`: el JS pone colores hex con `style.color`.
- Los `display:none` iniciales que el JS alterna siguen en línea (el JS los muestra con `style.display = ''`).
- Algunas pantallas muestran el `session('success')` dos veces (el suyo y el del layout): settlements, combos/edit.

## 5. Cómo trabajar una pantalla

1. Lee la vista y `docs/UI.md`.
2. Edita en el repo (iCloud).
3. `scripts/local/check-hooks.py <vista>` → debe dar 0 problemas.
4. `scripts/local/check-pages.sh /ruta` → `ok 200`.
5. Mira la página en `http://127.0.0.1:8888` en 1440px y en 375px.
6. Reporta local / producción / GitHub.
