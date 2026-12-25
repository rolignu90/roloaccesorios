# IA conectada al CRM

Dos formas de usar IA con el CRM sin depender de Cursor Desktop. Las dos usan las mismas herramientas (`app/Agent/`) y las mismas reglas.

1. **Conector MCP** (`POST /api/mcp`): Claude (web, escritorio, móvil), ChatGPT, Cursor o cualquier cliente MCP habla directo con el CRM.
2. **Asistente IA** dentro del CRM (menú Asistente → Asistente IA, ruta `/asistente`): chat que usa la API de Grok (o cualquier API compatible con OpenAI) con la sesión del usuario.

## Qué puede hacer

| Herramienta | Escribe | Permiso (asistente) |
|---|---|---|
| `search_products`, `get_product`, `list_suppliers`, `stock_report` | no | `inventory.view` |
| `create_product` (opcional stock inicial) | sí | `inventory.manage` (+ `stock.manage` para stock inicial) |
| `update_product` (precio, mayoreo, nombre, activo, on demand, envío gratis, proveedor/costo) | sí | `inventory.manage` |
| `receive_stock` (entrada FIFO) | sí | `stock.manage` |
| `parse_whatsapp_orders` | no | `sales.create` |
| `import_whatsapp_orders` (mismo servicio que `/api/agent/v1/whatsapp-orders`) | sí | `sales.create` |
| `find_sales` | no | `sales.view_all`, o `sales.create` (solo su vendedor) |
| `mark_sales_delivered`, `mark_sales_returned` | sí | `sales.edit` |
| `sales_summary` (totales, COGS, margen real, por vendedor/día/producto) | no | `accounting.view` |

No hay herramienta para borrar ni anular. Eso se hace en la web.

Costos de proveedor solo se muestran a quien tiene `inventory.costs` (por MCP se muestran siempre).

## Confirmación en dos pasos

Las herramientas que escriben **no guardan nada** al llamarlas. Validan, arman un resumen (con avisos: stock insuficiente, municipio no reconocido, teléfono con ventas recientes…) y guardan una fila `pending` en `agent_actions` con un token que vence a los `AGENT_CONFIRMATION_TTL` minutos (30 por defecto).

- **MCP**: la IA muestra el resumen y, cuando el usuario dice que sí, llama `confirm_action` con el token (o `cancel_action`).
- **Asistente**: la IA no puede confirmar. El usuario ve una tarjeta con **Confirmar / Cancelar**.

Al confirmar se reclama la fila de forma atómica (`pending → running`), así que un token no corre dos veces. Todo queda en `agent_actions`: canal, usuario, herramienta, argumentos, resumen, estado, resultado o error, hora.

Las reglas de negocio son las del CRM: `FifoInventoryService`, `SaleService`, `WhatsAppOrderImportService`. Las ventas importadas no se mandan a Sistrack.

## Conector MCP

Variables en el `.env` del servidor:

```
AGENT_MCP_TOKEN=<token largo aleatorio, p. ej. openssl rand -hex 32>
```

Hay dos formas de entrar:

- **OAuth (Claude, ChatGPT):** la URL es `https://ventas.roloaccesorios.com/api/mcp`, sin token. Al tocar *Conectar*, la app abre el login del CRM; el usuario entra y autoriza. Las herramientas respetan los permisos de ese usuario (necesita `assistant.use` o ser admin). Access token de 24 h, refresh de 90 días con rotación. Cada usuario ve y revoca sus conexiones en **Asistente IA → Apps conectadas**. Sin credenciales, `/api/mcp` responde 401 con `WWW-Authenticate: Bearer resource_metadata=…` para que el cliente descubra `/.well-known/oauth-protected-resource/api/mcp` y `/.well-known/oauth-authorization-server` (registro dinámico en `/oauth/register`, PKCE S256 obligatorio).
- **Token fijo (Cursor, scripts, conectores "sin inicio de sesión"):** `AGENT_MCP_TOKEN` en `Authorization: Bearer <token>` o en la ruta `/api/mcp/<token>`. Ojo: Claude fija el tipo de autenticación al crear el conector; uno creado "sin inicio de sesión" rechaza un 401, y uno con OAuth necesita la URL sin token. Actúa como administrador (no hay usuario), así que solo debe tenerlo el dueño. Cambiarlo revoca a esos clientes al instante (`php artisan config:clear` si hay caché de config). Si queda vacío, solo funciona OAuth.

Protocolo: MCP Streamable HTTP sin sesión, respuestas JSON (`initialize`, `tools/list`, `tools/call`, `ping`). Las instrucciones de negocio (Express por defecto, lote corto de Fatima, precio de catálogo…) van en `initialize.instructions` y vienen de `App\Agent\AgentInstructions`.

### Claude (claude.ai / app de escritorio / móvil)
Configuración → Conectores → Agregar conector personalizado → URL `https://ventas.roloaccesorios.com/api/mcp` (sin token, OAuth vacío) → *Conectar* → login del CRM → *Autorizar*. Queda disponible en la app del teléfono también.

### ChatGPT
Configuración → Conectores (modo desarrollador) → Crear → URL `https://ventas.roloaccesorios.com/api/mcp`, autenticación: OAuth.

### Cursor (cualquier máquina)
`~/.cursor/mcp.json`:

```json
{
  "mcpServers": {
    "rolo-crm": {
      "url": "https://ventas.roloaccesorios.com/api/mcp",
      "headers": { "Authorization": "Bearer <token>" }
    }
  }
}
```

### Probar con curl

```bash
curl -s https://ventas.roloaccesorios.com/api/mcp \
  -H "Authorization: Bearer $AGENT_MCP_TOKEN" -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

## Asistente IA en el CRM

Variables:

```
AI_BASE_URL=https://api.x.ai/v1     # xAI. OpenAI: https://api.openai.com/v1. OpenRouter: https://openrouter.ai/api/v1
AI_API_KEY=<clave del proveedor>
AI_MODEL=<modelo con soporte de tools, el nombre exacto que da el proveedor>
AI_TIMEOUT=90
```

Sin `AI_API_KEY` o `AI_MODEL` la pantalla muestra un aviso y no deja escribir.

Permiso nuevo `assistant.use` (grupo "Asistente IA" en Roles). El asistente solo ofrece las herramientas que los otros permisos del usuario permiten; un vendedor con `sales.create` solo ve y sube ventas de su vendedor.

Detalles:
- La conversación se guarda por usuario en `assistant_conversations` (últimos 40 mensajes). "Conversación nueva" la borra y cancela las acciones pendientes.
- Hasta 6 rondas de herramientas por mensaje (`config/agent.php`).
- El costo de la API lo paga la cuenta del proveedor de IA.

## Código

- `config/agent.php`
- `app/Agent/AgentToolbox.php` (registro, permisos, validación, preparar/confirmar/cancelar), `Tool.php`, `ToolContext.php`, `AgentInstructions.php`
- `app/Agent/Tools/*` una clase por herramienta
- `app/Agent/Assistant/ChatClient.php`, `AssistantService.php`
- `app/Http/Controllers/Api/Agent/McpController.php`, `app/Http/Controllers/AssistantController.php`
- `resources/views/assistant/index.blade.php`, estilos `.chat*` en `public/css/crm.css`
- Tablas `agent_actions`, `assistant_conversations` (migración `2026_12_16_100000`)
- Tests: `tests/Feature/AgentMcpTest.php`, `tests/Feature/AssistantTest.php`

Para agregar una herramienta: clase en `app/Agent/Tools` que extienda `Tool` (nombre, descripción, `inputSchema`, `rules`, `permission`, `run`; si escribe, `mutates() = true` y `preview()`), y agregarla a `AgentToolbox::TOOLS`.
