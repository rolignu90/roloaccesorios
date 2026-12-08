# API agente WhatsApp (Cursor ↔ CRM)

Importa pedidos de WhatsApp con el mismo `SaleService` del CRM (FIFO, IVA, envío). No envía a Sistrack.

- Base: `https://ventas.roloaccesorios.com/api/agent/v1`
- Auth: `Authorization: Bearer {AGENT_API_TOKEN}`
- Rate limit: 60 req/min

## Endpoints

| Método | Ruta | Uso |
|---|---|---|
| GET | `/ping` | Salud |
| GET | `/aliases` | Catálogo de alias |
| POST | `/resolve` | `{ "query": "kit protaper negro" }` |
| POST | `/parse` | `{ "text": "...", "seller": "samantha" }` |
| GET | `/whatsapp-inbox` | Bandeja Cloud API (`phone`, `since`, `limit`) |
| POST | `/whatsapp-orders` | Crear ventas |

## POST `/whatsapp-orders`

```json
{
  "seller": "samantha",
  "orders": [
    {
      "customer": {
        "name": "Carlos Sibirian",
        "phone": "69968523",
        "department": "La Libertad",
        "municipality": "San Juan Opico",
        "address": "Canton sitio grande…"
      },
      "items": [
        { "query": "kit protaper negro", "quantity": 1 }
      ],
      "notes": "Pedido WhatsApp"
    }
  ]
}
```

Campos opcionales por pedido: `walk_in`, `authorize_return`, `authorize_duplicate`, `match_total`, `match_prices`, `target_total`, `has_shipping`, `external_order_id`, `items.*.code`, `items.*.combo_code`, `items.*.unit_price_with_vat`.

Respuesta `201` si hubo al menos una venta nueva. Cada resultado: `created` | `skipped` | `hold` | `failed`.

Consumidor final: `walk_in: true` o nombre “Consumidor final”. Sin envío, precios ganados, no hay hold por devolución.
