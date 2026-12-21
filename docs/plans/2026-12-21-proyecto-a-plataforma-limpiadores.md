# Proyecto A — Plataforma de limpiadores (marketplace)

**Fecha:** 2026-12-21. **Origen:** respuestas del cliente al cuestionario «Maidora Cleaner Platform — Questions for the Owner» (Claude Doc, https://claude.ai/artifact/JnW6AE1u24Z6ht2HaaLGk4) y decisiones de Esteban del 2026-12-09.
**Estado:** borrador para aprobación. Nada implementado.

## 0. Resumen

Maidora deja de ser una empresa de limpieza con equipos propios. Pasa a ser una plataforma: la oficina (o la web) recibe el pedido y le pone precio, el trabajo se ofrece a todos los limpiadores y el primero que lo acepta se lo queda. El limpiador acuerda el día y la hora con el cliente, cobra en efectivo y paga a Maidora AUD 25 por visita con crédito prepago.

**Decisión técnica:** se evoluciona el código actual; no se reescribe. Se reutiliza más de la mitad: web pública y CMS, clientes y direcciones, reservas y series, motor de precio por hora (Fase 7H), portal `/crew`, bandejas, emails y roles.

**Forma de trabajo:** rama `proyecto-a` y un interruptor `marketplace.enabled`, igual que `bookings.enabled`. La web actual se puede publicar antes; no depende de este proyecto.

**Estimación:** 41–55 días de desarrollo en 5 fases (§5).

## 1. Decisiones del cliente

| # | Tema | Decisión | Impacto |
|---|---|---|---|
| 1.1 | Precio | Lo pone la oficina con las tarifas por hora actuales | Se reutiliza el motor de Fase 7H |
| — | Precio visible | El limpiador ve el total que paga el cliente; el fee es siempre AUD 25 | Sin cálculo de comisión variable |
| — | Destinatarios | Todos los limpiadores ven todos los trabajos, sin filtro por zona | Una sola cola de ofertas |
| 2.1 | Nadie acepta | El trabajo sigue publicado y la oficina recibe una alerta | Tarea programada de alerta |
| 2.2 | Asignación directa | La oficina **puede** dar un trabajo directo a un limpiador | Excepción a la oferta abierta |
| 2.3 | Limpiador pedido | El cliente puede pedir uno; le llega primero y, si no lo acepta, a todos | Ventana de exclusividad |
| — | Calendario | Sin bloqueo de choques: cada limpiador maneja su agenda | No se usa el motor de disponibilidad |
| 2.4 | Contacto | 24 h para contactar al cliente tras aceptar; si no, vuelve a todos | Tarea programada de vencimiento |
| 2.5 | Fecha | El limpiador carga la fecha acordada; antes se ve «date pending» | `starts_at` admite nulo |
| 3.1 | Recurrentes | Se acepta la serie completa | La oferta es de la serie |
| 3.2 | Frecuencias | Semanal, quincenal y cada 4 semanas | Ya soportado |
| 3.3 | Limpiador que se va | Sus visitas se ofrecen a todos, o la oficina reasigna a mano | Las dos acciones |
| 4.1 | Cancelación del cliente | Gratis hasta **48 h** antes | Cambia el defecto (hoy 24 h) y los términos |
| 4.2 | Cancelación tardía | Cargo, con tarjeta guardada al reservar | **Stripe para clientes** |
| 4.3 | Cancelación del limpiador | Permitida hasta un plazo; vuelve a ofrecerse | §2 |
| 4.4 | Cancelaciones repetidas | Aviso por cada una; suspensión de ofertas tras N avisos | §2 |
| 4.5 | Cliente ausente | Sin trabajo, sin fee | Estado «sin acceso» que no cobra |
| 5.1 | Fee | AUD 25 con GST incluido | — |
| 5.2 | Fee en recurrentes | En cada visita | — |
| 5.3 | Cuándo se cobra | Al completar, con confirmación del cliente | Confirmación por SMS o email |
| 5.4 | Cómo paga el limpiador | Crédito prepago con tarjeta; sin crédito no acepta | **Stripe para limpiadores** |
| 5.5 | Deuda | Sin saldo no recibe ofertas | — |
| 5.6 | Comisión de tarjeta | La absorbe Maidora | La recarga acredita el importe completo |
| 5.7 | Recibo al cliente | Lo emite el limpiador con su ABN | El sistema genera el recibo con los datos del limpiador |
| 6.1 | Alta de limpiadores | Se registra él mismo, entrevista y aprobación del admin | Registro público nuevo |
| 6.2 | Documentos | ABN, police check, seguro de responsabilidad civil, ID, derecho a trabajar, licencia y auto | Carga con vencimientos |
| 6.3 | Vencimientos | Sin documento vigente no recibe ofertas; avisos 30 días antes | Tarea programada |
| 6.4 | Acuerdo | Se acepta en la app antes del primer trabajo | Texto pendiente del abogado |
| 6.5 | Perfil visible | Nombre completo y foto | — |
| 6.6 | Calificaciones | Las ve la oficina y el limpiador ve las suyas | — |
| 7.1 | Chat | Abre al aceptar; cierra al terminar un trabajo único; sigue abierto mientras la serie esté activa | — |
| 7.2 | Chats | La oficina puede leer todos | — |
| 7.3 | Datos de contacto en el chat | **No** se bloquean | Riesgo §8 |
| 7.4 | Otros canales | Oficina ↔ limpiador, oficina ↔ cliente, anuncios a todos | Cuatro tipos de conversación |
| 8.1 | Cómo se reserva | Teléfono, reserva online y pedido de cotización | El asistente `/book` se adapta (§5 A4) |
| 8.2 | Cuenta del cliente | Ver limpiezas, cancelar, pedir cambio de fecha, chatear, calificar, editar datos | Portal del cliente |
| 8.3 | Con quién contrata | Con un **limpiador independiente**, a través de Maidora | Textos y términos nuevos |
| 8.4 | Quejas | Las resuelve el limpiador con el cliente | La oficina solo media si la llaman |
| 9.1 | Aviso de ofertas | Notificación push **y** SMS | Proveedor SMS, costo por mensaje |
| 9.2 | Recordatorio al cliente | SMS 24 h antes | — |
| 9.3 | Alertas a la oficina | Todas: aceptación, sin aceptar, cancelación, documento por vencer, deuda | — |

## 2. Valores por defecto (configurables en el admin)

| Ajuste | Defecto | Origen |
|---|---|---|
| Alerta a la oficina si nadie acepta | 4 h después de publicar | Sin respuesta en 2.1 |
| Exclusividad del limpiador pedido | 12 h, o hasta que lo rechace | Propuesta |
| Plazo para contactar al cliente | 24 h | 2.4 |
| Plazo para que el limpiador cancele | Hasta 24 h antes de la visita | Sin respuesta en 4.3 |
| Avisos antes de suspender | 3 avisos en 90 días → 7 días sin ofertas | Sin respuesta en 4.4 |
| Confirmación automática | 24 h después de «terminado», si el cliente no reclama | Propuesta para 5.3 |
| Reserva de crédito | AUD 25 al aceptar cada visita; se cobran al confirmar y se liberan si se cancela | 5.3 + 5.4 |
| Series y crédito | Solo se reserva la próxima visita, no toda la serie | Propuesta |
| Recarga mínima | AUD 50 | Propuesta |
| Cargo por cancelación tardía | AUD 50 para Maidora, solo cuando la oficina lo confirma | Términos actuales; **pendiente del cliente** |
| Cargo por visita fallida | No se cobra; se registra «sin acceso» | 4.5; **pendiente del cliente** |
| SMS de ofertas | A todos al publicar (respuesta 9.1) | Se puede pasar a «solo si nadie respondió en X h» |
| Recordatorio al cliente | SMS 24 h antes | 9.2 |
| Aviso de vencimiento de documentos | 30 días antes, y otro a los 7 días | 6.3 |

## 3. Puntos abiertos

**Del cliente (no bloquean el desarrollo):**
1. Monto del cargo por cancelación tardía y quién se lo queda (4.2).
2. Si al cliente ausente se le cobra un cargo por visita fallida (4.5). Sus términos actuales dicen AUD 50.
3. Si acepta el costo de un SMS a todos los limpiadores por cada trabajo (9.1), o prefiere SMS solo cuando nadie respondió.

**Del abogado o el contador (bloquean el lanzamiento, no el desarrollo):**
- Texto del acuerdo con los limpiadores, con la cláusula de no captar clientes (6.4).
- Términos y condiciones nuevos: limpiador independiente, cancelación de 48 h y cargos (8.3, 4.1, 4.2).
- GST sobre el fee y recibos con el ABN del limpiador (5.1, 5.7).
- Riesgo de «sham contracting» ante Fair Work.

## 4. Modelo de datos

**Reservas.** Se reutilizan `bookings` y `booking_series`.
- Nuevo `cleaner_id` (usuario) en reservas y series. Reemplaza a `crew_id`, que queda para el historial. Hoy cada limpiador ya es un «team» de una persona.
- `starts_at` y `ends_at` pasan a admitir nulo («date pending»). Se agregan `preferred_date` y `preferred_window` (lo que pidió el cliente) y `requested_cleaner_id`.
- Estados nuevos de `BookingStatus`: `offered` (publicado), `accepted` (sin fecha), `scheduled` (fecha cargada), `done` (el limpiador marcó terminado), `completed` (confirmado), `no_access`, y los actuales `cancelled` y `declined`.
- Aceptar es atómico: `UPDATE … SET cleaner_id = ? WHERE id = ? AND cleaner_id IS NULL AND status = 'offered'`. Si cambia una fila, el limpiador ganó; si cambia cero, otro llegó primero.
- `booking_events` (ya existe) registra cada paso: publicado, aceptado, devuelto por falta de contacto, fecha cargada, cancelado.

**Ofertas.** Tabla `job_offers`: reserva o serie, `audience` (todos o un limpiador), `exclusive_until`, `published_at`, `alerted_at`. Las series se ofrecen como una unidad.

**Limpiadores.**
- `cleaner_profiles`: usuario, nombre completo, teléfono, dirección, ABN, foto, estado (`applied`, `interview`, `approved`, `suspended`, `inactive`) y `suspended_until`.
- `cleaner_documents`: tipo, archivo en disco **privado**, número, `expires_at`, estado (pendiente, aprobado, rechazado) y quién lo revisó.
- `agreements` (versiones del texto) y `agreement_acceptances` (usuario, versión, IP y fecha).
- `cleaner_strikes`: motivo, reserva y fecha.

**Dinero.**
- `cleaner_ledger`: movimientos en centavos (`topup`, `hold`, `release`, `fee`, `refund`, `adjustment`), con referencia a Stripe o a la reserva. El saldo es la suma; el disponible es el saldo menos las reservas de crédito activas.
- En `customers`: `stripe_customer_id` y `default_payment_method`, para el cargo por cancelación tardía.
- `receipts`: número, reserva, limpiador con nombre y ABN, cliente, importe y GST según la respuesta del contador. Se genera en PDF y se envía al cliente.

**Comunicación.**
- `conversations` (tipo: `job`, `office_cleaner`, `office_client`, `announcement`), `conversation_participants` y `messages` (con leído y adjunto opcional).
- `ratings`: reserva, estrellas, comentario y si el limpiador ya lo vio.
- `push_subscriptions` para Web Push.

**Clientes.** Rol nuevo `client` en `users`, vinculado a `customers`. Acceso por enlace mágico enviado al email; la contraseña es opcional.

## 5. Fases

### A0 — Preparación (1–2 días)
- Rama, interruptor `marketplace.enabled` y ajustes de §2 en `settings`.
- Migración `crew_id` → `cleaner_id` en reservas y series, con su historial.
- Elección de proveedor SMS (Twilio o uno australiano) y alta de cuentas en Stripe (lo hace el cliente).

### A1 — Núcleo del marketplace (14–18 días)
- **Oficina:** crear un trabajo desde una llamada, una cotización o una reserva web, con precio del motor 7H; publicarlo, asignarlo directo o enviarlo primero al limpiador pedido; reasignar y retirar.
- **Bandeja «Cleaning Requests»:** publicados, aceptados sin fecha, programados, por confirmar y sin aceptar, con alertas.
- **Portal del limpiador:**
  - Ofertas con datos ocultos (servicio, horas, suburbio, fecha preferida y precio) y botón Aceptar.
  - Al aceptar se muestran los datos del cliente.
  - «Mis trabajos» y calendario propio para cargar la fecha acordada.
  - Marcar terminado o «sin acceso», y cancelar dentro del plazo.
- **Series:** se acepta la serie; las visitas se generan con la frecuencia y el limpiador ajusta cada fecha. Si el limpiador deja la serie o se da de baja, la serie vuelve a publicarse o la oficina la reasigna.
- **Tareas programadas:** alerta sin aceptar, vencimiento de las 24 h de contacto (vuelve a publicarse), fin de la exclusividad y confirmación automática.
- **Alta de limpiadores:** registro público, carga de documentos, estado «entrevista», aprobación del admin, aceptación del acuerdo, bloqueo por documento vencido con avisos a 30 y 7 días, y avisos con suspensión automática.
- **Panel del limpiador:** ganancias del mes (lo cobrado a clientes), trabajos pendientes y clientes.
- **Cancelación del cliente** con el plazo de 48 h, en la página de gestión que ya existe.
- **Criterio de aceptación:** dos limpiadores que aceptan el mismo trabajo a la vez terminan con un solo ganador (prueba concurrente). Un trabajo sin contacto a las 24 h vuelve a publicarse solo.

### A2 — Dinero (9–12 días)
- **Stripe para limpiadores:** recarga con Stripe Checkout, webhook que acredita, movimientos visibles en «Billings» y aviso de saldo bajo.
- **Reserva de crédito:** se aparta al aceptar, se cobra al confirmar y se libera si se cancela o queda «sin acceso». Sin disponible suficiente no hay botón Aceptar.
- **Stripe para clientes:** guardar la tarjeta (SetupIntent) al reservar online o desde un enlace que la oficina envía por SMS o email. La oficina cobra el cargo por cancelación tardía con un botón y confirmación.
- **Confirmación del cliente** por SMS o email con un enlace firmado: «¿Se hizo la limpieza?» Sí, o «tengo un problema», que alerta a la oficina.
- **Recibo** en PDF con el nombre y el ABN del limpiador, enviado al cliente al confirmar.
- **Admin:** saldos de todos los limpiadores, ajustes manuales con motivo y exportación CSV mensual para el contador.
- **Criterio de aceptación:** el saldo del limpiador siempre cuadra con Stripe más los movimientos. Ningún webhook repetido acredita dos veces.

### A3 — Comunicación (10–13 días)
- **Laravel Reverb** (websockets) y, si falla, consulta periódica.
- **Chat del trabajo** entre limpiador y cliente: abre al aceptar y cierra según 7.1.
- **Chats de oficina** con limpiadores y con clientes, y **anuncios** a todos los limpiadores.
- La oficina ve todos los chats en solo lectura y puede intervenir.
- **PWA instalable** con Web Push para ofertas, mensajes y cambios. En iPhone exige iOS 16.4 o posterior y la app instalada en la pantalla de inicio.
- **SMS:** ofertas a todos los limpiadores, recordatorio al cliente 24 h antes, enlaces de confirmación y de tarjeta. Registro de envíos y costo estimado en el admin.
- **Alertas a la oficina** de 9.3, por email y en el panel.

### A4 — Clientes, calificaciones y web (7–10 días)
- **Portal del cliente:**
  - Ver próximas limpiezas y cancelar con la regla de 48 h.
  - Pedir un cambio de fecha, que el limpiador confirma.
  - Chatear, calificar, y editar dirección, accesos y mascotas.
- **Calificaciones:** el cliente califica después de confirmar. La oficina ve todas; el limpiador ve las suyas.
- **Perfil del limpiador** visible para el cliente: nombre completo y foto.
- **Asistente `/book`:** pide una fecha y una franja preferidas en lugar de horarios con disponibilidad, guarda la tarjeta y publica el trabajo.
- **Cotizaciones:** botón «convertir en trabajo».
- **Web:** textos para el modelo de limpiador independiente, términos nuevos (texto del abogado), página «Work with Maidora» con el registro de limpiadores, y el formulario Careers reemplazado o redirigido.

### Total

| Fase | Días |
|---|---|
| A0 Preparación | 1–2 |
| A1 Núcleo | 14–18 |
| A2 Dinero | 9–12 |
| A3 Comunicación | 10–13 |
| A4 Clientes y web | 7–10 |
| **Total** | **41–55** |

Las fases A1 y A2 juntas ya permiten operar, con avisos por email y sin chat. A3 y A4 se pueden lanzar después.

## 6. Qué se reutiliza, qué cambia y qué se retira

| Pieza actual | Destino |
|---|---|
| Web pública, CMS, blog, SEO | Se queda; cambian textos y términos |
| Motor de precio por hora (7H) | Se queda; lo usa la oficina al crear trabajos |
| Clientes, direcciones, notas | Se quedan |
| Reservas, series, `booking_events`, emails, `.ics` | Se quedan, con estados y campos nuevos |
| Página firmada de gestión de reserva | Se queda hasta que exista el portal del cliente |
| Portal `/crew` | Se amplía: ofertas, calendario, Billings, documentos |
| Bandeja de postulaciones | Pasa a ser el embudo de alta de limpiadores |
| Equipos (`crews`), horarios (`crew_hours`), motor de disponibilidad, franjas del asistente | Se retiran del flujo; quedan en la base de datos para el historial |
| Calendario del admin | Se queda; muestra los trabajos por limpiador y los «date pending» aparte |

## 7. Costos mensuales nuevos para el cliente
- **Stripe:** comisión por cada recarga de los limpiadores y por cada cargo a clientes; Maidora la absorbe (5.6).
- **SMS:** por mensaje. El mayor volumen son las ofertas: limpiadores activos × trabajos publicados. Ejemplo: 30 limpiadores y 10 trabajos al día suman unos 300 SMS diarios.
- **Servidor:** Reverb y más tareas programadas. Probablemente haga falta subir el droplet de 2 GB a 4 GB.
- **Almacenamiento de documentos:** cabe en el servidor al principio; más adelante, DigitalOcean Spaces.
- **Mantenimiento:** el plan Essential o Care de la propuesta de hosting se revisa, porque el sistema es más grande.

## 8. Riesgos
- **Que se salten la plataforma.** Sin bloqueo de contactos en el chat (7.3) y con fee en cada visita de los recurrentes (5.2), al limpiador le conviene arreglar por fuera. La única protección es el acuerdo (6.4). Queda advertido por escrito al cliente.
- **Costo de los SMS** si crece la cantidad de limpiadores (§7).
- **Aspectos legales:** limpiadores como contratistas, responsabilidad ante el consumidor y GST. Hace falta el texto del abogado antes de lanzar.
- **Push en iPhone:** solo funciona con la PWA instalada. Por eso existe el SMS como respaldo.
- **Cambios de alcance:** el cliente cambia de idea con frecuencia. Cada fase se cierra con una aprobación escrita, y los cambios posteriores se cotizan aparte.

## 9. Despliegue (Forge)
- Daemons: cola (ya existe), SSR (ya existe) y **Reverb** (nuevo), con proxy de websockets en nginx.
- Scheduler: alertas de ofertas, vencimiento de contacto, exclusividad, confirmación automática, documentos por vencer, recordatorios SMS y avisos de saldo bajo.
- Variables de entorno: claves y webhook secret de Stripe, credenciales del proveedor SMS, claves VAPID para Web Push y configuración de Reverb.
- Webhook de Stripe apuntando a `/stripe/webhook`, con verificación de firma.

## 10. Próximos pasos
1. Esteban aprueba este plan y define el precio por fase.
2. Se envían al cliente los 3 puntos abiertos de §3 y se pide el texto del abogado.
3. Arranca A0 y A1 en la rama `proyecto-a`.
