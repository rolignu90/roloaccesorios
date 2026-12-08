# WhatsApp Business Cloud API (oficial)

Recibe chats 1 a 1 del número de negocio en el CRM **sin scrapear WhatsApp Web**.  
No envía mensajes, no crea ventas solas y no manda a T&T.

- Webhook: `https://ventas.roloaccesorios.com/api/whatsapp/webhook`
- Bandeja: `/sales/whatsapp/inbox`
- Agente: `GET /api/agent/v1/whatsapp-inbox`

## Qué sí y qué no

| | |
|---|---|
| Sí | Mensajes **1 a 1** al número de WhatsApp Business (Osvaldo, Samantha, etc. escribiendo al negocio) |
| Sí | El celular sigue funcionando con **coexistencia** (app WhatsApp Business) |
| No | Grupos de la app Business (`Ventas express O` si es grupo). Meta no los copia a la API en coexistencia |
| No | Extensiones, Baileys, WhatsApp Web no oficial |

Si el lote del día vive en un **grupo**, hay que pasar esos pedidos a un chat 1 a 1 con el número de negocio, o seguir pegando el chat.

## Configurar Meta (una vez)

1. El número debe estar en **WhatsApp Business** (app de negocio), no en WhatsApp personal.
2. [Meta for Developers](https://developers.facebook.com/apps/) → crear app tipo Business → producto **WhatsApp**.
3. En **WhatsApp → Configuration** copia:
   - App secret
   - Phone number ID
   - WhatsApp Business Account ID
   - Token de acceso permanente (System User)
4. En **WhatsApp → Configuration → Webhook**:
   - Callback URL: `https://ventas.roloaccesorios.com/api/whatsapp/webhook`
   - Verify token: el de `WHATSAPP_CLOUD_VERIFY_TOKEN`
   - Suscribir el campo `messages` (y `smb_message_echoes` si aparece, para coexistencia).
5. Enlazar el número con **coexistencia** (Embedded Signup / “Onboard WhatsApp Business app users”) para no sacarlo del teléfono.
6. Pegar secretos en `.env` de producción (nunca en git ni en el chat):

```env
WHATSAPP_CLOUD_VERIFY_TOKEN=
WHATSAPP_CLOUD_APP_SECRET=
WHATSAPP_CLOUD_ACCESS_TOKEN=
WHATSAPP_CLOUD_PHONE_NUMBER_ID=
WHATSAPP_CLOUD_WABA_ID=
```

7. `php artisan config:clear`

El token de acceso **no hace falta para recibir** texto. Sirve después para bajar fotos. No se usa para escribirle a clientes.

## Uso diario

1. El vendedor escribe al número de ROLO.
2. El mensaje aparece en **Bandeja**.
3. Abres el chat, eliges vendedor, **Revisar pedido** (mismo preview de siempre).
4. Cursor puede listar con `GET /api/agent/v1/whatsapp-inbox?since=2026-11-24` y crear ventas con `POST /whatsapp-orders` como hoy.

## Ban

Conectar la Cloud API oficial no banea el número. Spam, plantillas mal usadas o escribir a gente que no te escribió sí puede restringir la cuenta. Esta integración **solo recibe**.
