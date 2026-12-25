# CRM ROLO Accesorios

Guía del sistema para otra IA. El producto vive en `https://ventas.roloaccesorios.com`. El código es Laravel. La base es MySQL `rolo_inventory_sales`. Moneda USD. Zona `America/El_Salvador`. IVA 13% (`SALES_VAT_RATE`, default `0.13`).

Producción no es un checkout de git. Los archivos se copian a `/var/www/ventas.roloaccesorios.com` en `root@67.205.150.61` (llave `~/.ssh/id_ed25519_rolo_ventas`). No commitear ni pushear salvo que el usuario lo pida. No imprimir tokens.

## Qué hace

Inventario FIFO, ventas en línea (WhatsApp / CRM), punto de venta de tienda, consignación, envíos propios (Sistrack y T&T) y envíos de logística para otras empresas. Contabilidad de margen, gastos, liquidación de vendedores y cuentas por pagar a proveedores.

Hay tres canales de venta (`Sale::CHANNEL_*`):

| Canal | Constante | Origen |
|---|---|---|
| En línea | `crm` | Ventas del CRM y pedidos de WhatsApp |
| Tienda | `store` | Punto de venta |
| Web | `ecommerce` | API `ecommerce/v1` |

## Menú y permisos

El menú está en `app/Support/Navigation.php`. Un ítem con varias pestañas muestra la barra de tabs. Cada tab exige uno de sus permisos. El rol admin no se revisa permiso por permiso.

| Sección | Ítem | Pestañas |
|---|---|---|
| Inicio | Inicio | Dashboard |
| Tienda | Punto de venta | POS |
| Tienda | Caja | Caja |
| Ventas | Ventas | Ventas, Control, WhatsApp |
| Ventas | Clientes | Clientes |
| Ventas | Vendedores | Vendedores, Comisiones, Liquidaciones |
| Inventario | Productos | Productos, Combos, Precios masivos, Promociones, Envío gratis |
| Inventario | Stock | Decisiones, Entradas, Vendidos, Movimientos, On demand |
| Inventario | Proveedores | Proveedores, Cuentas por pagar |
| Operaciones | Consignación | Dashboard, Entregas, Liquidar, Por mes |
| Operaciones | Logística | Envíos, Empresas, Liquidar |
| Contabilidad | Resumen | Resumen, Resultado y márgenes, Por período, Por vendedor |
| Contabilidad | Estados de cuenta | Estados de cuenta |
| Contabilidad | Gastos | Gastos |
| Configuración | Usuarios | Usuarios, Roles |
| Configuración | Tiendas | Tiendas |
| Configuración | Empresas de envío | Empresas de envío |

Catálogo de permisos: `app/Support/Permissions.php`. Roles por defecto: Administrador, Encargado de tienda, Cajero / vendedor de tienda, Vendedor en línea (solo sus ventas), Bodega, Contador, Logística / despacho.

Liquidaciones de vendedor están en **Ventas → Vendedores → Liquidaciones** (`sales.seller-settlements`, permiso `sellers.manage`). No están dentro de la pestaña Ventas, y no son lo mismo que Consignación → Liquidar.

Quien solo tiene `pos.sell` entra al punto de venta. El resto entra a la primera pantalla que pueda ver.

## Dinero

Helpers en `app/Support/helpers.php`:

- `price_without_vat(con IVA)` divide entre `1.13` y redondea a 2 decimales. `$6.99` se guarda como `6.19`.
- `price_with_vat` hace el camino inverso. El precio de venta en pantalla es con IVA.

El precio de venta vive en `products.sale_price_without_vat`. El de compra no es columna del producto: está en el pivote `product_suppliers.purchase_price` (USD, como se captura). `Product::syncSuppliers` reemplaza las filas del pivote. La primera, o la marcada, es la preferida.

Envío cobrado al cliente, default `$3` (`SALES_DEFAULT_SHIPPING`). Envío gratis (`products.free_shipping` o combo) sigue siendo Express con monto `0`. `has_shipping: false` solo si es retiro.

Margen (`Sale`):

- Bruto sin IVA: `gross_margin` = base gravada − COGS. Solo producto.
- Bruto con IVA: productos con IVA − COGS. No incluye el envío cobrado.
- Costo del carrier: `carrier_shipping_cost + carrier_commission_amount`.
- **Margen real con IVA** (`realMarginWithVat`): `total − cogs_total − costo del carrier`. Es el que se usa al hablar de “margen real” y en liquidaciones de vendedores externos.

## Inventario

Servicio: `FifoInventoryService`.

Una entrada (`inventory.stock`) crea un `InventoryLot`: cantidad recibida y restante, costo, proveedor, fecha. El proveedor tiene que estar ligado al producto. Al vender se consumen lotes en orden y queda `SaleLotAllocation`. El costo de la venta (`cogs_total`) sale de esos lotes.

Devolver una venta (`SaleService::markReturned`) repone el stock por esas asignaciones. No cambiar el estado a mano en la base.

`on_demand` permite vender sin stock. La entrada posterior cubre primero esas ventas abiertas y les pone COGS real; lo que sobra queda en el lote.

`config/whatsapp.php` → `restock_on_sale` repone solo al vender por WhatsApp si no hay stock: kits Protaper `KIT-PRO-N/R/A`, manecillas roja y azul, `ASTRO-PEQUE`, `PORT-PRO-R-GRIS`.

Decisiones de stock (`ProductDecisionService`, Inventario → Stock → Decisiones) resume ventas, tránsito y sugerencia de compra. El tránsito de una venta es el estado `in_transit`, no un almacén aparte.

Códigos de barras: `ProductBarcode`, se pueden ligar en la entrada de stock.

## Ventas

Modelo `Sale`. Número con el prefijo del vendedor y la fecha. Servicios: `SaleService`.

Estados y rango (`STATUS_RANK`):

| Estado | Rango | Etiqueta |
|---|---|---|
| `confirmed` | 1 | Confirmada |
| `in_transit` | 2 | En ruta |
| `delivered` | 3 | Entregada |
| `returned` | 3 | Devolución |
| `voided` | 99 | Anulada |

`canProgressToStatus` deja subir de rango y también pasar entre entregada y devolución. Anulada no vuelve. Marcar entregada solo cambia el estado. Marcar devolución además repone FIFO.

Pagos: `cash`, `card`, `transfer`, `credit`, `other`. En tienda solo efectivo, tarjeta y transferencia.

Control de ventas (`SalesControlService`): cola operativa de lo que falta cerrar (en ruta, confirmadas).

Al crear una venta en línea con envío se puede mandar a la paquetería. No hacerlo desde un import de WhatsApp salvo que el usuario lo pida.

### Sistrack y T&T

- Sistrack (Express El Salvador): `SistrackClient`, `SistrackSyncService`. Config `config/sistrack.php`. Base `SISTRACK_BASE_URL` (default `https://expresselsalvador.sistrack.net`). Credenciales en env, no en el repo. `sender_id` default `67306`.
- T&T / Facilito: `TntClient`, `TntOrderExportService`, `TntAgencies`, `PhoneNumbers`. Config `config/tnt.php`. Carriers cuyo código está en `TNT_CARRIER_CODES` (default `EXP-SV`). Tipo puerta a puerta. Agencia origen default `606` (Hub Ilopango). Plantilla Excel en `resources/templates/tnt/`. Catálogo de municipios en `resources/data/tnt_catalog.json` y departamentos en `resources/data/el_salvador_departamentos.json`.
- Comando `sistrack:sync-statuses` y `BackfillTntTrackingCommand` para rastreo.

El estado del courier (`sistrack_shipping_status`, guía `courier_tracking_code`) es independiente del estado de la venta. Se puede marcar entregada o devuelta en el CRM aunque T&T siga en bodega o en ruta, si el usuario lo pide. Igual hay que usar `SaleService`, no un update crudo.

## WhatsApp

Dos caminos. El que se usa al pegar chats es el API del agente. El otro es el webhook de la Cloud API, todavía por conectar (tokens vacíos en `.env.example`).

### Pegar pedidos

UI: Ventas → WhatsApp (`sales.whatsapp.create`). Parser: `WhatsAppOrderParser`. Import: `WhatsAppOrderImportService`.

API, Bearer `AGENT_API_TOKEN` (archivo local `~/.config/rolo/agent_token`, no imprimirlo):

| Método | Ruta |
|---|---|
| GET | `/api/agent/v1/ping` |
| GET | `/api/agent/v1/aliases` |
| POST | `/api/agent/v1/resolve` |
| POST | `/api/agent/v1/parse` |
| GET | `/api/agent/v1/whatsapp-inbox` |
| POST | `/api/agent/v1/whatsapp-orders` |

Contrato corto: `docs/whatsapp-agent-api.md`. Skill de operación: `.cursor/skills/whatsapp-sales-import/SKILL.md`.

Vendedores en `config/whatsapp.php`: Marve `1`, Fátima `2`, Samantha `3`, Osvaldo `9`. También `m`, `f`, `s`, `o`.

Reglas que no se negocian al importar:

- Si no dicen método de envío, es Express: `has_shipping: true`, carrier id `1`. El CRM suma `$3` salvo producto o combo con envío gratis. Envío gratis no es “sin envío”.
- Pedro Méndez es carrier id `2` y siempre cobra `$3`.
- El Gordito es carrier id `3`, `$3`.
- Lote corto de Fátima (`$19`): ese monto ya incluye los `$3`. Producto = total − 3. Osvaldo, Samantha y los chats con “+ $3 envío”: el precio pegado es solo producto.
- Precio de catálogo, no el monto corto. Enchufe `PROY-CR-002` = `$5.99`. Slider `SLD-VAR-01` = precio de catálogo (hoy cierra en `$17` con IVA). `2 proyect $12` son 2 unidades a `$5.99`.
- Igualar el chat solo con `match_total` / `target_total` (total de productos con IVA, sin envío) o `match_prices` + `unit_price_with_vat`. Promo “2 intercom por $30” es `match_total` `30` sobre 2 × `INTER-Y13-PRO`.
- Intercom `INTER-Y13-PRO` tiene `pair: true`: “N par” = N×2 unidades. “2 x … (par)” no duplica otra vez: la cantidad es 2.
- Slider no es par. Color solo en notas. “Par $17.95” es 1 unidad a precio de catálogo, y se avisa si el chat no cuadra.
- Duplicado: mismo teléfono y productos parecidos dentro de `duplicate_days` (2), o el mismo `external_order_id`. Si la API responde `skipped`, no reenviar con `authorize_duplicate` hasta que el usuario lo pida.
- `hold` por una devolución previa: mostrar la devolución y esperar. Reenviar con `authorize_return: true` solo si autorizan.
- Sin stock y sin `on_demand` y sin `restock_on_sale`: el ítem se omite. No inventar color de combo racing.
- Geo tiene que coincidir con `resources/data/el_salvador_departamentos.json`. Correcciones ya vistas: Pasquina → Pasaquina, Sensunte → Sensuntepeque, Acacaopera → Cacaopera, Santa Rosa de Lima es La Unión.
- Teléfono a 8 dígitos. Varios números en el mismo campo se guardan juntos. Buscar ventas por teléfono, no por nombre.
- No mandar esas ventas a Sistrack desde el import. No dejar scripts PHP en el servidor.

### Cloud API

Webhook público `GET/POST /api/whatsapp/webhook` (`WhatsAppCloudWebhookController`). Guarda `WhatsAppCloudMessage`. Bandeja en `sales.whatsapp.inbox`: de ahí se importa una conversación a venta. Recibe mensajes. No contesta el chat desde el CRM.

Env (vacíos hasta que se conecte Meta): `WHATSAPP_CLOUD_VERIFY_TOKEN`, `WHATSAPP_CLOUD_APP_SECRET`, `WHATSAPP_CLOUD_ACCESS_TOKEN`, `WHATSAPP_CLOUD_PHONE_NUMBER_ID`, `WHATSAPP_CLOUD_WABA_ID`. La idea es coexistencia: el mismo número de WhatsApp Business sigue en el teléfono y también llega al CRM. Detalle: `docs/whatsapp-cloud-api.md`.

## Vendedores, consignación, liquidaciones

`Seller`: `external` o `internal`. Puede tener salario, comisión (`percent` o `per_sale`) y un `customer_id` ligado.

`SellerSettlementService::preview`:

- Externo: margen real con IVA de las ventas del período − costo de devoluciones (COGS + envío/COD de esas devoluciones) + comisión.
- Interno: salario del período + comisión.
- El abono a consignación es `auto`, `none` o un monto. En automático recorre FIFO las consignaciones abiertas del vendedor y las del cliente ligado.

Eso es Ventas → Vendedores → Liquidaciones. Ahí se ve lo vendido y se puede usar esa ganancia como abono.

Consignación (`Consignment`, `ConsignmentService`) es otra cosa. Parte `seller` o `customer` (uno de los dos ids). Estados `open`, `partial`, `settled`, `voided`. Consignación → Liquidar paga saldos abiertos de consignación y no usa la ganancia de las ventas.

Mover consignaciones de un cliente al vendedor ligado es un update de `party_type`, `seller_id` y `customer_id`. No tocar otras personas con el mismo nombre.

## Tienda

`Store`, `StoreService`, `CashSession`, `CashMovement`. El cajero elige tienda, abre caja, vende a consumidor final o a un cliente, y cierra. Descuentos y cambio de precio piden `pos.discount` y `pos.price_override`. El ticket es `store.sales.ticket`.

## Logística (envíos de terceros)

No son ventas. Modelo `LogisticsShipment`, número `ENV-`. Empresas `LogisticsClient`. Liquidación aparte: `LogisticsSettlement` (permiso `logistics.settlements`).

`LogisticsShipmentService` crea, edita, marca entregada o devuelta, anula y manda a Sistrack (`LogisticsSistrackSyncService`).

Duplicar: `GET logistics/shipments/{shipment}/duplicate` (`logistics.shipments.duplicate`, permiso `logistics.create`). `duplicateDraft` copia empresa, destinatario, dirección, producto y COD. Pone `shipped_at` en ahora. No copia número, estado, guía, rastreo ni ids de Sistrack. El formulario abre como alta, con “Enviar a T&T al guardar” activo, así que guardar crea una orden nueva. Botón en el show y enlace en el índice.

`$editing` es verdadero solo si el modelo ya existe en la base. Un duplicado sin guardar no debe bloquear el carrier.

## Contabilidad

- `AccountingOverviewService`: resumen.
- `CostReportService`: márgenes, períodos, vendedor. Quien no tiene `inventory.costs` no debe ver costos.
- `Expense`, `ExpenseCategory`, `ExpenseConcept`.
- `SupplierPaymentService`: pagos a proveedores contra lotes (`amount_paid` del lote). Cuentas por pagar en Inventario → Proveedores.

## API de la tienda web

Prefijo `/api/ecommerce/v1`, middleware `ecommerce.api`, token `ECOMMERCE_API_TOKEN`. Ver `docs/ecommerce-api.md`.

- GET productos (con fotos, familia y variante), combos, carriers, `settings` y `geo`.
- POST órdenes (`cash`, `transfer` o `card`) y GET por número o `external_order_id`. El cobro con tarjeta lo confirma la tienda antes de crear la venta.
- En Configuración → Tienda en línea se activan o apagan Comprar por WhatsApp, contra entrega, transferencia y tarjeta.
- Vendedor de esas órdenes: `ECOMMERCE_SELLER_CODE` default `WEB`. Courier: `ECOMMERCE_CARRIER_ID` default 1.
- Siempre exige stock salvo productos bajo pedido. El envío lo decide el CRM (`ECOMMERCE_DEFAULT_SHIPPING`, $0 si algún producto tiene envío gratis).
- Fotos por producto en `product_images` (disco `public`, WebP de hasta 1600 px), se suben desde la ficha del producto.

`EcommerceOrderService` crea la venta por el mismo `SaleService`.

## IA conectada (MCP y Asistente)

Conector MCP en `POST /api/mcp` (token `AGENT_MCP_TOKEN`) para Claude, ChatGPT o Cursor, y chat en `/asistente` (permiso `assistant.use`, API `AI_*`). Mismas herramientas en `app/Agent/`: buscar/crear/editar productos, entradas de stock, importar pedidos de WhatsApp, buscar ventas, marcar entregadas/devueltas y resumen de ventas. Todo lo que escribe pide confirmación y queda en `agent_actions`. Sin borrar ni anular. Ver `docs/AI.md`.

## Configuración que importa

| Env / config | Uso |
|---|---|
| `APP_URL` | En producción `https://ventas.roloaccesorios.com` |
| `SALES_VAT_RATE` | 0.13 |
| `SALES_DEFAULT_SHIPPING` | 3 |
| `AGENT_API_TOKEN` | API de importación WhatsApp |
| `ECOMMERCE_API_TOKEN` | API de la tienda web |
| `WHATSAPP_DEFAULT_CARRIER_ID` | 1 Express |
| `WHATSAPP_CLOUD_*` | Cloud API, aún sin conectar |
| `SISTRACK_*` | Express / Sistrack |
| `TNT_CARRIER_CODES`, `TNT_DELIVERY_TYPE`, `TNT_ORIGIN_AGENCY_ID` | T&T |
| `config/pin.php` | PIN de acciones sensibles |

`.env` no se commitea. `.env.example` solo tiene placeholders.

## Comandos

- `CreateAdminUserCommand`
- sincronizar estados Sistrack
- rellenar guías T&T

Después de copiar vistas o rutas a producción: `php artisan view:clear && php artisan route:clear`.

## Al cambiar algo

- Estados de venta y stock pasan por `SaleService` y `FifoInventoryService`.
- Precios de WhatsApp siguen la skill. No duplicar un lote ya creado. No cambiar el vendedor de una venta existente salvo que lo pidan.
- Reportar qué ventas se subieron y cuáles no, con número y total.
- Un nombre repetido (Juan, Carlos, Doris) se distingue por teléfono.
- No inventar municipio: tiene que existir en el JSON de departamentos.
