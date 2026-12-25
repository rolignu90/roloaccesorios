# API CRM ↔ e-commerce (MVP)

API server-to-server para que una tienda aparte consulte catálogo/stock y cree ventas **contra entrega** (`cash`), **transferencia** (`transfer`) o **tarjeta** (`card`).

- Base URL: `https://tu-crm/api/ecommerce/v1`
- Auth: `Authorization: Bearer {ECOMMERCE_API_TOKEN}`
- Rate limit: 60 req/min

## Configuración (.env)

```env
ECOMMERCE_API_TOKEN=genera-un-token-largo
ECOMMERCE_SELLER_CODE=WEB
# o: ECOMMERCE_SELLER_ID=123
ECOMMERCE_CARRIER_ID=1
ECOMMERCE_DEFAULT_SHIPPING=3
```

Crea un vendedor activo con código `WEB` (o el que indiques) y prefijo de venta, por ejemplo `W-`.

## Endpoints

| Método | Ruta | Uso |
|--------|------|-----|
| GET | `/products` | Catálogo activo + stock + precio c/IVA + fotos (`images`), `family` y `variant` |
| GET | `/products/{code}` | Detalle por código |
| GET | `/combos` | Combos activos expandibles |
| GET | `/shipping-carriers` | Couriers activos |
| GET | `/settings` | Envío por defecto, courier web y métodos de pago |
| GET | `/geo` | Departamentos y municipios de El Salvador |
| POST | `/orders` | Crear venta (idempotente por `external_order_id`) |
| GET | `/orders/{external_order_id}` | Estado por id de la tienda |
| GET | `/orders/by-number/{number}` | Lookup por número CRM |

Los precios y el envío los define **solo el CRM** (incluye promo). La tienda no manda precios ni monto de envío: es `ECOMMERCE_DEFAULT_SHIPPING`, o $0 si algún producto o combo tiene envío gratis. Se rechaza el pedido si no hay stock, salvo productos bajo pedido.

Los productos con la misma `family` son variantes (colores) del mismo artículo; la tienda los muestra juntos con selector.

Al crear la venta se descuenta stock FIFO (mismo flujo que el CRM). Despacho/Sistrack sigue en la UI del CRM.

## POST `/orders`

```json
{
  "external_order_id": "SHOP-1001",
  "payment_method": "cash",
  "shipping_carrier_id": 1,
  "has_shipping": true,
  "notes": "Pedido web",
  "customer": {
    "name": "Ana Pérez",
    "phone": "77771111",
    "email": null,
    "address": "Col. Escalón",
    "department": "San Salvador",
    "municipality": "San Salvador"
  },
  "items": [
    { "product_code": "ACELE-RA-ACERBIS-A", "quantity": 2 },
    { "combo_code": "COMBO-1", "quantity": 1 }
  ]
}
```

Respuestas:
- `201` pedido nuevo
- `200` mismo `external_order_id` ya existía (idempotente)
- `401` token inválido
- `422` validación / stock / vendedor no configurado

Cliente: se busca por teléfono (últimos 8 dígitos); si no existe, se crea.

## Smoke test (curl)

```bash
export TOKEN='tu-token'
export BASE='https://ventas.roloaccesorios.com/api/ecommerce/v1'

curl -sS -H "Authorization: Bearer $TOKEN" "$BASE/products" | head
curl -sS -H "Authorization: Bearer $TOKEN" "$BASE/shipping-carriers"

curl -sS -X POST "$BASE/orders" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "external_order_id": "SMOKE-001",
    "payment_method": "cash",
    "shipping_carrier_id": 1,
    "has_shipping": true,
    "customer": {
      "name": "Smoke Test",
      "phone": "70000001",
      "address": "Test",
      "department": "San Salvador",
      "municipality": "San Salvador"
    },
    "items": [{ "product_code": "CODIGO-ACTIVO", "quantity": 1 }]
  }'

curl -sS -H "Authorization: Bearer $TOKEN" "$BASE/orders/SMOKE-001"
```

`payment_method` acepta `cash`, `transfer` y `card`, y solo si ese método está activo en Configuración → Tienda en línea. `GET /settings` devuelve `payment_methods` con los métodos activos, incluido `whatsapp` cuando la compra por WhatsApp está encendida. El cobro con tarjeta lo hace la tienda (Wompi) **antes** de crear la venta: el CRM solo registra el pedido ya pagado.

## Fuera de alcance (fase 2)

Guía Express automática, hold de stock, cuentas de cliente final.
