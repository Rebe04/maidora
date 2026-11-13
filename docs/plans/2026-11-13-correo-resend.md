# Correo de la app con Resend (2026-11-13)

**Decisión:** los emails de la app salen por **Resend Free** (100/día, 3.000/mes, 1 dominio) usando **SMTP en el puerto 2587**. DigitalOcean bloquea los puertos 25, 465 y 587 (`nc -vz smtp.gmail.com 587` da timeout), así que el SMTP de Google Workspace no sirve desde el servidor. El 2587 es un puerto alternativo que Resend ofrece justo para esto. Google Workspace queda como **buzón del cliente** para recibir y responder.

**No hace falta cambiar código:** el transporte SMTP viene con Laravel. Se descartó el mailer `resend` por API porque necesita el paquete `resend/resend-php` y `composer require` no terminó en esta máquina (más de 15 min resolviendo; ver `maidora-dev-environment` en la memoria). Si algún día se quiere la API, se instala ese paquete y se usa `MAIL_MAILER=resend` + `RESEND_KEY`.

## 0. Comprobar el puerto (1 minuto)

En Forge → servidor → **Commands** (o por SSH):

```
nc -vz -w 5 smtp.resend.com 2587
```

Debe decir **succeeded** (u "open"). Si da timeout, DigitalOcean también bloquea ese puerto. Entonces hay que instalar el paquete de la API (ver arriba) desde otra máquina o directamente en el servidor.

## 1. Resend: agregar el dominio

1. Crea la cuenta en [resend.com](https://resend.com) (plan Free).
2. **Domains → Add Domain** → `maidora.au`. **Region:** Tokyo (`ap-northeast-1`), que es la más cercana a Sydney.
3. Resend muestra 3 o 4 registros DNS. Suelen ser:

| Tipo | Nombre | Valor | Dónde |
| --- | --- | --- | --- |
| MX | `send` | `feedback-smtp.ap-northeast-1.amazonses.com` (prioridad 10) | Cloudflare |
| TXT | `send` | `v=spf1 include:amazonses.com ~all` | Cloudflare |
| TXT | `resend._domainkey` | `p=MIGf…` (la clave larga) | Cloudflare |
| TXT | `_dmarc` | Ya existe (lo creó GoDaddy): **no** agregar otro | — |

Copia los valores **exactos** de Resend, no los de esta tabla. En Cloudflare: **DNS → Add record**, con el proxy en **DNS only** (los TXT y MX no se pueden pasar por el proxy).

4. En Resend, haz clic en **Verify DNS Records**. Puede tardar unos minutos.

Estos registros van en el subdominio `send` y en `resend._domainkey`, así que **no chocan** con el correo de Google Workspace (MX en `@`).

## 2. Resend: crear la API key

**API Keys → Create API Key** → nombre `maidora-forge`, permiso **Sending access**, dominio `maidora.au`. Copia la clave (`re_…`): **solo se muestra una vez**. No la pegues en ningún chat ni archivo del repo. En SMTP se usa como contraseña.

## 3. Forge: el `.env` del sitio

Cambia o agrega estas líneas:

```
MAIL_MAILER=smtp
MAIL_HOST=smtp.resend.com
MAIL_PORT=2587
MAIL_USERNAME=resend
MAIL_PASSWORD=re_xxxxxxxxxxxxxxxxx
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="hello@maidora.au"
MAIL_FROM_NAME="Maidora Cleaning Services"
```

Después haz **Deploy**: el `artisan optimize` del script vuelve a cachear la configuración y `$RESTART_QUEUES()` hace que el worker tome el mailer nuevo.

- `MAIL_FROM_ADDRESS` puede ser cualquier dirección `@maidora.au`: Resend no necesita que exista el buzón. Las respuestas de los clientes van a la dirección de **Business details → Contact → Email** (el reply-to), así que conviene poner ahí el correo real de Workspace.
- En **Admin → Business details → Notifications** y **Online booking → Send booking emails to**, pon las direcciones reales del cliente.

## 4. Probar

En Forge → **Commands**, en la carpeta del sitio:

```
php artisan tinker --execute="Mail::raw('Prueba de Maidora', fn (\$m) => \$m->to('TU_EMAIL')->subject('Maidora: prueba de correo'));"
```

- Debe llegar en segundos. Si no llega, revisa **Resend → Emails** (ahí se ve si lo recibió y por qué falló) y `storage/logs/laravel.log`.
- Después prueba un email real de la app, por ejemplo una nota desde `/crew` o un presupuesto desde la home, para confirmar que el **worker** de la cola está corriendo: esos emails van por cola, el de tinker no.

## 5. Google Workspace (el buzón del cliente)

Como el DNS ahora está en Cloudflare, GoDaddy no puede configurarlo solo. Cuando el cliente active Workspace, agrega en Cloudflare (todo en **DNS only**):

- **MX** `@` → `smtp.google.com`, prioridad 1.
- **TXT** `@` → el código de verificación que da Google (`google-site-verification=…`).
- **TXT** `@` → `v=spf1 include:_spf.google.com ~all` (SPF del dominio raíz; el de Resend va aparte, en `send`).
- **DKIM:** en la consola de Workspace (**Apps → Gmail → Authenticate email**) genera la clave y agrega el TXT `google._domainkey`.

## Límites a vigilar

100 emails/día alcanzan para el volumen actual: cada reserva genera de 3 a 5 emails (solicitud, confirmación, recordatorio, gracias, avisos a la oficina), más el resumen diario de las 7 am. Si un día se supera el límite, Resend rechaza los envíos hasta el día siguiente: se ve en **Resend → Emails** y en el log. El plan pago (Pro) sube a 50.000/mes.
