# Fase 7 — Reservas (bookings) · Plan de desarrollo e implementación

> **Para agentes:** ejecutar tarea por tarea (inline o con `superpowers:subagent-driven-development`), con un subagente revisor al final de cada tarea, como en las fases 1–5.

**Fecha:** 2026-10-22 · **Estado:** alcance acordado el 2026-10-23 (ver «Alcance acordado» abajo); las decisiones restantes están en el cuestionario al cliente
**Roadmap:** `docs/plans/2026-10-20-maidora-v2-plan.md` §9 (Fase 7)
**Stack:** Laravel 12 + Inertia 2 (SSR) + React 19 + Tailwind v4 + Motion + dnd-kit · MySQL · colas y scheduler

**Objetivo:**
- **Para el cliente:** reserva en línea una limpieza con disponibilidad real.
- **Para el dueño:** gestiona desde el panel, también en el celular, el calendario, los equipos, los clientes y las visitas recurrentes.
- **Desde las cotizaciones:** una cotización ganada se convierte en reserva con un clic.

**Arquitectura en una línea:** un motor de disponibilidad en PHP calcula las franjas libres a partir del horario de cada equipo, sus ausencias, las reservas existentes y la duración estimada de cada trabajo. Sobre él se construyen el asistente público, el calendario del admin y la gestión del cliente por enlace firmado.

**Entrega por subfases:**

| Subfase | Contenido | Días |
|---|---|---|
| 7A | Fundamentos: datos, configuración y motor de disponibilidad | 4–5 |
| 7B | Admin: reservas, calendario, clientes, recurrencias | 6–8 |
| 7C | Público: asistente de reserva, emails, gestión por el cliente | 5–6 |
| 7D | Automatización: recordatorios, resumen diario y agradecimiento | 1–2 |
| 7F | Portal de limpiadores | 3–4 |
| 7G | Auditoría y cierre | 2 |
| **Total del alcance acordado** | | **21–27** |
| ~~7E~~ | ~~Pagos con Stripe~~ (fuera de alcance) | — |

Las estimaciones son días hábiles de desarrollo, como en el roadmap. No incluyen la espera de respuestas o contenido del cliente.

**Alcance acordado (2026-10-23).** Se construye la versión base (asistente público, bandeja de reservas, configuración, emails, cotización → reserva, recordatorio) más estas cinco funciones:
1. equipos con horarios y duración real de cada trabajo (R3-A);
2. calendario de arrastrar;
3. recurrencias automáticas (R6);
4. que el cliente reprograme o cancele solo con el enlace firmado (R5-A);
5. portal de limpiadores (R9-B, subfase 7F).

**Queda fuera:** pagos online (R2-A, se omite 7E y las tareas 13–14), SMS (R8: solo email, se omite la tarea 12) y cualquier calendario externo (R12: ni feed iCal ni sincronización con Google; se omite esa parte de la tarea 11). Todo eso se puede cotizar más adelante como mejora.

**Siguen pendientes con el cliente** (cuestionario «Maidora Online Booking Questions», en inglés, sin precios): R1 (cómo se confirma), R4 (franja o hora exacta), R7 (plazo de cancelación), R10 (precio estimado o cerrado), R11 (servicios reservables), las frecuencias de las recurrencias, la organización del equipo y los datos operativos.

**Interruptor `bookings.enabled`:** la fase se desarrolla antes del despliegue, como pidió el cliente. Con el interruptor apagado:
- el sitio público no cambia (las rutas `/book*` responden 404 y no aparece ningún CTA de reserva);
- el admin sí muestra la sección, para que el dueño cargue equipos y horarios antes de abrir las reservas.

Así la Fase 6 se puede desplegar en cualquier momento sin exponer algo a medio terminar.

---

## 1. Decisiones de producto (a confirmar con el cliente)

El plan está escrito con la recomendación de cada fila. La columna "Si cambia" dice qué se mueve.

| # | Decisión | Opciones | Recomendación | Si cambia |
|---|---|---|---|---|
| R1 | Modo de reserva | A) **Solicitud con disponibilidad real:** el cliente elige día y franja; queda *Pending* reteniendo el hueco y el dueño confirma · B) Confirmación instantánea · C) Solo el admin agenda (sin reserva pública) | **A**, con el ajuste `auto_confirm` para pasar a B sin desarrollo | C elimina 7C y parte de 7D (−6 días) |
| R2 | Pagos | A) Sin pago online (transferencia o factura) · B) Tarjeta guardada con Stripe y cobro después de la limpieza · C) Depósito al reservar · D) Pago total adelantado | **A** para lanzar; **B** como 7E | C/D ≈ 7E con otro paso; el cobro adelantado complica reembolsos y precio final |
| R3 | Unidad de capacidad | A) **Equipos** (crews) con horario y duración estimada por trabajo · B) Cupos fijos por franja · C) Limpiador individual | **A**: los trabajos duran 2–8 h según el servicio y la casa, y los cupos fijos no lo reflejan | B simplifica el motor (−1 día) pero permite sobrecargas |
| R4 | Qué elige el cliente | A) **Franja de llegada** (ej. 8–10 am) · B) Hora exacta | **A**: estándar del rubro, absorbe el tráfico y los retrasos | B: solo cambia la presentación |
| R5 | Cuenta del cliente | A) **Sin contraseña:** enlace mágico firmado en cada email · B) Portal con login | **A**: menos fricción y nada que recordar | B: +3–4 días (registro, login, recuperación) |
| R6 | Recurrencia | Semanal, quincenal y mensual (cada 4 semanas), mismo equipo y franja | **Sí, en el núcleo:** es el negocio principal (regular cleaning) | — |
| R7 | Cancelación | Gratis hasta X horas antes; después, solo por teléfono (o con cargo si hay R2-B) | **48 h**, editable; reprogramar con las mismas reglas | Solo cambia el valor por defecto |
| R8 | Recordatorios | Email (incluido) · SMS (ClickSend, empresa australiana; el negocio paga cada mensaje) | **Email** en el núcleo; **SMS** opcional en 7D | SMS: +1 día y costo mensual variable |
| R9 | Limpiadores | A) Sin acceso: el dueño imprime o comparte la hoja del día · B) Rol *Cleaner* con "My jobs" en el celular | **A** ahora; **B** en 7F | — |
| R10 | Precio al reservar | A) **"Estimated price"** del estimador; el dueño confirma el final · B) Precio cerrado | **A**, coherente con D2 ("desde $X") | B exige precios completos y extras sin ambigüedad |
| R11 | Servicios reservables | Interruptor por servicio (`is_bookable`) | **Sí:** p. ej. *End of lease* puede seguir solo con cotización | — |
| R12 | Calendario externo | A) **Feed iCal de solo lectura** (Google o Apple Calendar del dueño) · B) Sincronización bidireccional con Google | **A** | B: +3–4 días, OAuth y verificación de Google |

**Datos operativos que debe dar el cliente** (se cargan en el admin, no bloquean el desarrollo):
- **Equipos:** cuántos hay y quiénes los forman.
- **Horarios:** días y horas de trabajo de cada equipo; feriados.
- **Franjas de llegada:** por ejemplo 8–10, 10–12 y 12–2.
- **Duración de cada servicio:** base, por dormitorio y por baño adicional, y por extra.
- **Margen de traslado** entre trabajos.
- **Plazos de reserva:** anticipación mínima y hasta cuántos días adelante se puede reservar.
- **Textos legales:** política de cancelación y términos.
- **Opinión en Google:** enlace a la ficha para pedir reseñas (opcional).

---

## 2. Flujos

### 2.1 El cliente reserva (`/book`)
Asistente de 5 pasos, pensado primero para el celular. Guarda el borrador en `sessionStorage` y se puede volver atrás sin perder datos.

1. **Dónde y qué.**
   - Suburbio, con el comprobador E9 existente. Si no se atiende: "We don't clean there yet" y enlaces a cotización y contacto.
   - Servicio reservable y frecuencia, si el servicio la pide.
2. **La casa.**
   - Dormitorios, baños y extras publicados.
   - Precio estimado y duración en vivo (spring de E10).
3. **Cuándo.**
   - Calendario mensual con los días disponibles y, al elegir día, sus franjas libres.
   - Si no hay huecos en el mes: "Request a quote instead".
4. **Tus datos.**
   - Nombre, email, teléfono y dirección completa.
   - Instrucciones de acceso: llaves, alarma, estacionamiento.
   - Mascotas y notas.
5. **Revisión.**
   - Resumen, política de cancelación y aceptación de los términos.
   - Antispam: honeypot, Turnstile (llega en la Fase 6) y límites de envío.
   - Botón "Request booking", o "Book now" con `auto_confirm`.

**Resultado:**
- la reserva queda *Pending* (o *Confirmed*) y retiene el hueco;
- el cliente recibe el email con el enlace "Manage your booking";
- el equipo recibe el aviso con el enlace al admin.

**Entradas al asistente** (solo si `bookings.enabled` y el servicio es reservable):
- "Book online" en el header, junto a "Get a Quote";
- la página de cada servicio reservable;
- "Book this clean" en el estimador de `/prices`, que precarga servicio, habitaciones y frecuencia;
- el CTA final de la home.

La precarga usa la query string, con el mismo patrón que `withQuoteService`.

### 2.2 El dueño confirma
- **Dónde:** bandeja "Bookings", pestaña *Pending*. Badge en la navegación y tarjeta en el dashboard.
- **Confirm:** puede ajustar el equipo, la hora interna y el precio final, y envía el email de confirmación con el `.ics` adjunto.
- **Decline:** con un motivo opcional y un email amable, que sugiere otra fecha o una cotización.

### 2.3 El cliente gestiona su reserva
- **Enlace:** firmado, `/bookings/{reference}/manage`. Es válido hasta 7 días después de la visita.
- **Qué ve:** estado, detalles y precio estimado o final.
- **Qué puede hacer antes del límite de cancelación:**
  - reprogramar, con el mismo motor y excluyendo su propia reserva;
  - cancelar, con motivo opcional;
  - en una serie, "Skip this visit".
- **Después del límite:** las acciones se deshabilitan y aparece "Call us on …".
- **Terminar una serie completa:** es un pedido que llega al dueño, no un botón directo.

### 2.4 Cotización → reserva
En la ficha de una cotización, el botón "Create booking" abre el formulario de reserva del admin precargado:
- **cliente:** se crea o se reutiliza por email;
- **servicio, habitaciones y frecuencia:** de la cotización;
- **precio:** `estimated_value`.

Al guardar, la cotización pasa a *Won* y queda enlazada (`quote_requests.booking_id`).

### 2.5 El día del trabajo
- **A las 7:00:** el dueño recibe el resumen "Today's jobs", con el enlace a la hoja del día por equipo, imprimible.
- **Después de la visita:** marca *Completed* o *No-show*.
- **Al completar:**
  - email opcional de agradecimiento con el enlace de reseña;
  - en 7E, el cobro.

### 2.6 Recurrencias
- **Al crear una serie:** se fija frecuencia, día, franja, equipo, habitaciones, extras y precio.
- **Generación:** un comando nocturno genera las visitas hasta N semanas adelante (por defecto 8).
- **Conflictos** (feriado o ausencia del equipo): la visita se crea igual, marcada *Needs attention*, para que el dueño decida. Nunca se salta en silencio.
- **Editar "solo esta visita":** cambia esa reserva.
- **Editar "esta y las siguientes":** actualiza la serie y regenera las visitas futuras que no se modificaron a mano.

---

## 3. Modelo de datos

Convenciones:
- dinero en centavos (`unsignedInteger`);
- fechas y horas en la zona de la app (`Australia/Adelaide`), como el resto del proyecto;
- enums con `label()` implementando `HasLabel`;
- textos del visitante nunca como HTML.

| Tabla | Campos |
|---|---|
| `customers` | `name`, `email` (único, guardado en minúsculas), `phone`, `last_booked_at`, timestamps · `HasNotes` |
| `addresses` | `customer_id` (cascade), `line1`, `line2`, `suburb`, `postcode`, `state` (`SA`), `access_instructions` (**cast `encrypted`**), `parking`, `pets`, timestamps |
| `crews` | `name`, `color` (de una paleta fija de tokens), `members` (texto opcional), `is_active`, `sort_order` |
| `crew_hours` | `crew_id` (cascade), `weekday` (1–7 ISO), `starts_at`, `ends_at` (time); único (`crew_id`, `weekday`); sin fila = no trabaja ese día |
| `time_off` | `crew_id` (nullable = todo el negocio, p. ej. feriados), `starts_at`, `ends_at` (datetime), `reason` |
| `booking_series` | `customer_id`, `address_id`, `service_id` (`nullOnDelete`), `service_title` (copia), `frequency` (`weekly`/`fortnightly`/`monthly`), `weekday`, `window_key`, `crew_id` (nullable), `bedrooms`, `bathrooms`, `extras` (json, copia), `price` (centavos), `duration_minutes`, `starts_on`, `ends_on` (nullable), `status` (`active`/`paused`/`ended`), `generated_until` |
| `bookings` | `reference` (único, p. ej. `MD-7K3Q9`), `customer_id`, `address_id`, `series_id` (nullable), `service_id` (`nullOnDelete`) + `service_title` (copia), `bedrooms`, `bathrooms`, `frequency`, `extras` (json: `[{id, name, price, minutes}]`), `window_key`, `window_label` (copia), `starts_at`, `ends_at` (la hora interna planificada), `crew_id` (nullable), `status`, `price_estimate`, `price_final` (nullable), `duration_minutes`, `customer_notes`, `source` (`online`/`admin`/`quote`/`series`), `needs_attention` (bool) + `attention_reason`, `confirmed_at`, `completed_at`, `cancelled_at`, `cancelled_by` (`customer`/`team`), `cancel_reason`, `reminder_sent_at`, `source_url`, `utm` (json), timestamps · índices (`crew_id`, `starts_at`) y (`status`, `starts_at`) · `HasNotes` |
| `booking_events` | `booking_id` (cascade), `user_id` (nullable = cliente o sistema), `type` (`created`, `confirmed`, `rescheduled`, `email_sent`…), `data` (json), `created_at`. Es el historial visible en la ficha y sirve ante reclamos |
| `services` | + `is_bookable` (bool, false), `duration_base` (min), `duration_per_bedroom` (min), `duration_per_bathroom` (min) |
| `price_extras` | + `duration_minutes` (0) |
| `quote_requests` | + `booking_id` (nullable, FK `nullOnDelete`) |

**Notas:**
- **Servicio por FK con copia del título.** Así se evita el problema conocido del slug huérfano de las cotizaciones.
- **Extras como copia en json.** No hay reportes por extra que justifiquen una tabla (YAGNI).
- **Estados (`BookingStatus`):** *Pending* → *Confirmed* → *Completed*, y además *Declined*, *Cancelled* y *NoShow*.
  - Retienen hueco solo *Pending* y *Confirmed* (`BookingStatus::holdsSlot()`).
  - Las transiciones válidas se definen en `BookingStatus::canTransitionTo()`.
- **Morph map:** se agregan los alias `booking` y `customer`, para las notas.
- **Datos del formulario público:** nunca editan un `customer` existente, aunque coincida el email, porque permitiría cambiar datos ajenos. La dirección se reutiliza solo si coincide exactamente (normalizada) con una del mismo cliente; si no, se crea una nueva.

**Configuración** (`Settings::bookings()`, prefijo `bookings.`, con valores por defecto):

| Clave | Defecto |
|---|---|
| `enabled` | `false` |
| `auto_confirm` | `false` |
| `windows` | `[{key: 'morning', label: '8–10 am', start: '08:00', end: '10:00'}, {key: 'midday', label: '10 am–12 pm', start: '10:00', end: '12:00'}, {key: 'afternoon', label: '12–2 pm', start: '12:00', end: '14:00'}]` |
| `lead_hours` (anticipación mínima) | `24` |
| `horizon_days` (cuánto adelante) | `60` |
| `buffer_minutes` (traslado) | `30` |
| `cancel_cutoff_hours` | `48` |
| `reminder_hours` | `48` |
| `series_weeks_ahead` | `8` |
| `recipients` | `[]` (vacío → `business.notification_email`, como en `forms.*`) |
| `terms` (texto de cancelación y términos) | texto base editable |
| `review_url` | `null` |
| `sms_enabled` (7D opcional) | `false` |

---

## 4. Motor de disponibilidad

Clases en `app/Bookings/` (dominio propio, separado de `app/Content`):

- **`BookingQuote::for(Service $service, string $bedrooms, string $bathrooms, string $frequency, array $extraIds): BookingQuote`**
  - Precio estimado en centavos: `PriceEstimator::estimate()` × 100 + extras.
  - Duración en minutos: `duration_base` + (dormitorios − 1) × `duration_per_bedroom` + (baños − 1) × `duration_per_bathroom` + minutos de los extras, redondeada hacia arriba a 15.
  - Es la única fórmula. La usan el asistente, el admin y la validación del servidor.
- **`Availability::days(CarbonImmutable $from, CarbonImmutable $to, int $minutes, ?int $ignoreBookingId = null): array`**
  - Devuelve `['2026-11-03' => ['morning' => true, 'midday' => false, …], …]`.
  - Para cada día, desde `now + lead_hours` hasta `today + horizon_days`, y para cada equipo activo que trabaja ese día:
    1. Intervalo laboral, según `crew_hours`.
    2. Menos las ausencias: las del equipo y las de todo el negocio.
    3. Menos las reservas que retienen hueco, cada una ocupando [`starts_at`, `ends_at` + `buffer_minutes`).
    4. Una franja está libre si existe un inicio `t` en [`window.start`, `window.end`], en pasos de 15 min, tal que [`t`, `t` + duración) cabe entero en un hueco libre.
  - Público: solo booleanos. Nunca expone equipos ni horas internas.
- **`Availability::slot(CarbonImmutable $date, string $windowKey, int $minutes, ?int $ignoreBookingId = null): ?Slot`**
  - Devuelve el equipo y el inicio concretos.
  - Criterio: el inicio más temprano; a igualdad, el equipo con menos minutos reservados ese día; luego `sort_order`.
- **`BookingPlacer::place(BookingDraft $draft): Booking`**
  - Dentro de `Cache::lock("bookings:day:{$date}", 10)->block(5)` y de `DB::transaction()`: recalcula `slot()`, crea la reserva y registra el evento `created`.
  - Si ya no hay hueco, lanza `SlotTaken`. El controlador responde 422 con "That time was just taken — please choose another".
  - `reschedule()` sigue el mismo camino, ignorando la propia reserva.
- **El admin puede forzar** al crear o mover: fuera de horario o con solapamiento. Un diálogo avisa del conflicto concreto ("Overlaps with Smith, 10:00–13:00") y la reserva queda registrada en `booking_events` como `override`.

**Horario de verano:** las fechas se construyen con `CarbonImmutable::parse("$date $time", config('app.timezone'))`. Adelaide cambia de hora el primer domingo de octubre y el primer domingo de abril. Hay tests específicos para esos días.

**Bloqueo:** producción necesita un `CACHE_STORE` con locks (`database` o `redis`). Se agrega a los requisitos de deploy.

---

## 5. Admin

Nuevo grupo en la navegación **"Bookings"**:

| Entrada | Quién | Badge |
|---|---|---|
| Calendar | equipo | — |
| Bookings | equipo | *Pending* |
| Customers | equipo | — |
| Crews & hours | owner | — |
| Booking settings | owner | — |

**Calendario** (propio, con CSS grid + dnd-kit).

Las vistas por recurso de FullCalendar son de pago, y un calendario propio mantiene la línea gráfica:
- **Day:** una columna por equipo, línea de "ahora", tarjetas con el color del equipo y aviso *Needs attention*.
- **Week:** días en columnas, con las reservas coloreadas por equipo. Filtro por equipo.
- **Month:** cantidad de trabajos por día y acceso al día.
- **En el celular:** agenda por día (lista), vista por defecto en pantallas de menos de 768 px.
- **Arrastrar para mover** (escritorio): `PATCH` con verificación de conflicto. Si lo hay, diálogo "Move anyway?". La alternativa con teclado es el formulario de edición.

**Bookings (lista):**
- pestañas *Pending* / *Upcoming* / *Needs attention* / *Past* / *Cancelled*, con contadores;
- búsqueda por nombre, email, referencia o suburbio;
- filtro por equipo y por servicio;
- exportar CSV (`App\Support\Csv`).

**Ficha de una reserva:**
- **Encabezado:** referencia, estado y acciones según la transición: Confirm, Decline, Complete, No-show y Cancel.
- **Cliente:** reusa `ContactActions` (llamar, SMS, email, copiar).
- **Dirección:** con enlace a Google Maps. Instrucciones de acceso visibles solo aquí y en la hoja del día.
- **Trabajo:** servicio, habitaciones, extras, duración, precio estimado y precio final editable.
- **Agenda:** reprogramar y asignar equipo.
- **Serie:** enlace y acciones "solo esta / esta y las siguientes".
- **Notas** (`NotesPanel`) e **historial** (`booking_events`).

**Crear reserva** (admin):
- buscar o crear el cliente y elegir o crear su dirección;
- servicio, habitaciones y extras, con precio y duración calculados;
- día y franja con disponibilidad visible, o una hora exacta forzada;
- equipo;
- interruptor "Repeat" (serie);
- interruptor "Email the customer".

**Customers:**
- lista con búsqueda;
- ficha con contacto, direcciones, series activas, historial de reservas, valor acumulado (suma de `price_final` completadas) y notas.

**Crews & hours:**
- equipos (nombre, color, integrantes, activo y orden);
- grilla semanal de horarios por equipo;
- ausencias y feriados, con la opción "todo el negocio".

**Booking settings:** las claves de §3, con vista previa de las franjas.

**Hoja del día:** `/admin/bookings/run-sheet?date=&crew=`, con estilos de impresión. Muestra orden, franja, dirección, acceso, mascotas, notas y checklist del servicio.

**Integraciones con lo existente:**
- **Dashboard:** tarjetas "Today's jobs", "Pending requests" y "Booked this week (value)".
- **Prop compartida `inbox`:** suma `pendingBookings`.
- **Paleta de comandos:** "New booking", "Calendar" y "Customers".
- **Ficha de cotización:** botón "Create booking".

**Permisos:**
- el equipo (`access-admin`) gestiona reservas y clientes;
- borrar requiere `delete-content` (owner);
- equipos, horarios y configuración requieren `manage-settings` (owner).

---

## 6. Sitio público

- **`/book`:**
  - página editable desde Pages (`App\Content\BookPage`, siguiendo `PageSchema`): título, introducción, textos de éxito y términos visibles;
  - formulario en `resources/js/pages/book.tsx` + `components/site/booking/`;
  - código dividido: no suma al JS inicial de las demás páginas (presupuesto §8.6).
- **Calendario del asistente:**
  - grilla mensual accesible (`role="grid"`, flechas, Inicio/Fin y RePág/AvPág);
  - días sin hueco deshabilitados, con `aria-disabled` y su motivo;
  - franjas como botones de radio.
- **Precio y duración en vivo:** se anuncian con `aria-live="polite"`.
- **Movimiento:** transiciones entre pasos con `motion.tsx`; con `prefers-reduced-motion`, fundido.
- **`/bookings/{reference}/manage`:**
  - URL firmada, `noindex`;
  - muestra el estado, reprogramar, cancelar y "Skip this visit".
- **Analítica (Fase 6):** eventos `booking_started`, `booking_step` y `booking_submitted`.
- **SEO:**
  - `/book` es indexable, con su meta;
  - si el servicio es reservable, el JSON-LD de servicio suma `potentialAction` → `ReserveAction`.

---

## 7. Emails y automatización

Todos usan `x-mail.layout` / `x-mail.rows` con versión de texto, van en cola y tienen `$deleteWhenMissingModels = true`.

**Al cliente:**

| Mailable | Cuándo |
|---|---|
| `BookingRequested` | Al pedir con `auto_confirm` apagado |
| `BookingConfirmed` | Al confirmar o con `auto_confirm`. Lleva adjunto `.ics` |
| `BookingDeclined` | Al rechazar |
| `BookingRescheduled` | Al reprogramar, quien sea. Lleva adjunto `.ics` actualizado |
| `BookingCancelled` | Al cancelar, quien sea |
| `BookingReminder` | `reminder_hours` antes |
| `BookingThanks` | Al completar, si hay `review_url` |

Todos llevan el enlace "Manage your booking".

**Al equipo:** `NewBookingRequest`, `BookingChangedByCustomer` (reprogramación o cancelación) y `DailyJobsDigest`. Destinatarios: `bookings.recipients`, con fallback.

**Antiabuso** (igual que las confirmaciones de la Fase 5):
- solo se repiten campos estructurados;
- el saludo pasa por `QuoteReceivedConfirmation::firstName()`;
- límite por dirección con `ConfirmationLimiter`;
- además, como mucho 3 reservas *Pending* por email y 5 por IP al día.

**Desacople:** el admin y el sitio disparan eventos de dominio (`App\Events\Bookings\BookingConfirmed`, etc.) y los listeners envían los emails. Así cada tarea se prueba por separado.

**`.ics`:** generador propio `App\Bookings\Ics` (RFC 5545, horas en UTC con `Z`, `UID` = referencia@dominio, `SEQUENCE` que sube en cada cambio, `METHOD:REQUEST` o `CANCEL`). Sin dependencias.

**Scheduler** (`routes/console.php`):

| Comando | Frecuencia | Qué hace |
|---|---|---|
| `bookings:send-reminders` | cada hora | Confirmadas que empiezan dentro de `reminder_hours` y sin `reminder_sent_at` → email (y SMS). Es idempotente |
| `bookings:generate-series` | diario 02:00 | Visitas hasta `series_weeks_ahead`, con marcado de conflictos |
| `bookings:daily-digest` | diario 07:00 | "Today's jobs" al equipo, con la hoja del día |

**Feed iCal:** fuera del alcance acordado (R12). El `.ics` adjunto a los emails del cliente sí se mantiene.

**SMS** (fuera del alcance acordado; referencia para una mejora futura):
- canal propio sobre la API HTTP de ClickSend;
- teléfono normalizado a E.164 (+61);
- remitente "Maidora" y contenido factual (recordatorio);
- si falla, queda registrado en `booking_events` y el email sale igual;
- credenciales en `.env`.

---

## 8. Pagos (7E; fuera del alcance acordado el 2026-10-23, queda como referencia para una mejora futura)

- **Al reservar:** Stripe Payment Element con `SetupIntent`. Guarda la tarjeta en un `Customer` de Stripe sin cobrar.
- **Datos que se guardan:** solo `stripe_customer_id`, `payment_method_id`, marca y últimos 4 (en `customers`). Alcance PCI SAQ A.
- **Al completar:** `PaymentIntent` *off-session* por `price_final` (o `price_estimate`).
  - Si pide autenticación (`requires_action`), el cliente recibe un enlace para pagar.
  - Tabla `payments`: `booking_id`, `stripe_payment_intent_id`, `amount`, `status`, `failure_reason` y `refunded_amount`.
- **Cargo por cancelación tardía:** monto en la configuración. Solo con tarjeta guardada y con la política aceptada en el paso 5.
- **Reembolsos:** desde la ficha (total o parcial).
- **Webhooks:**
  - `payment_intent.succeeded`, `payment_intent.payment_failed` y `charge.refunded`;
  - firma verificada; ruta excluida de CSRF;
  - idempotencia por id de evento.
- **SDK:** `stripe/stripe-php` directo. Cashier está orientado a suscripciones y no aporta aquí.
- **Moneda:** AUD.
- **Comisiones:** las cobra Stripe al negocio, según su tarifa para Australia.

---

## 9. Portal de limpiadores (7F; incluido en el alcance acordado, R9-B)

- **Rol:** `UserRole::Cleaner`, con un gate `access-crew` y el pivote `crew_user`. No entra a `/admin`.
- **Ruta:** `/crew`, pensada para el celular:
  - trabajos de hoy y próximos de sus equipos;
  - dirección con Maps;
  - instrucciones de acceso solo el día del trabajo;
  - checklist del servicio (de `services.highlights` y el alcance);
  - botones "Start" y "Complete", que registran la hora en `booking_events`;
  - nota al dueño.
- **Sin acceso a:** precios, otros clientes ni datos fuera de sus trabajos.

---

## 10. Seguridad y privacidad

- **Instrucciones de acceso** (códigos de alarma, cajas de llaves):
  - cifradas en la base de datos (cast `encrypted`, depende de `APP_KEY`: hay que respaldarla);
  - visibles solo en la ficha, la hoja del día y el portal de limpiadores;
  - nunca en emails, CSV ni el feed iCal.
- **Rutas públicas:**
  - `availability` limitada a 60/min por IP; envío a 5/min por IP;
  - la gestión del cliente solo con URL firmada;
  - la referencia no se puede enumerar.
- **Datos personales:**
  - el owner puede borrar un cliente o anonimizarlo (conserva las reservas sin datos personales, para la contabilidad);
  - el cliente debe actualizar la Privacy Policy: datos de reserva, direcciones y, si aplican, ClickSend y Stripe como encargados. Entregamos el texto base, no asesoría legal.
- **CSV:** con el mismo helper y la protección contra inyección de fórmulas.

---

## 11. Restricciones globales

Las mismas de las fases 3–5:
- línea gráfica del admin (tokens, `font-display`, píldoras, `motion`);
- textos del admin y del sitio en inglés (D6);
- tests, tsc, ESLint, Prettier y Pint verdes;
- `build:ssr`;
- revisión a 375/768/1440;
- un subagente revisor por tarea, con las correcciones re-verificadas.

Además:
- **Interruptor:** con `bookings.enabled = false` el sitio público queda idéntico al actual (test explícito).
- **Una sola fuente de verdad** para precio y duración (`BookingQuote`) y para disponibilidad (`Availability`). El frontend nunca calcula; solo muestra.
- **Nada se reserva sin pasar por `BookingPlacer`,** y el servidor siempre revalida, aunque el frontend ya mostró la franja libre.
- **Sin dependencias pesadas nuevas:** ni FullCalendar ni librerías de fechas en el frontend (se usa `Intl`). `stripe/stripe-php` y `@stripe/stripe-js` solo en 7E.
- **Pruebas de fechas** con `Carbon::setTestNow()`. Cubren los dos cambios de horario de Adelaide.

---

## 12. Tareas

### 7A — Fundamentos

#### Tarea 1 — Datos y modelos
- **Migraciones:**
  - tablas nuevas: `customers`, `addresses`, `crews`, `crew_hours`, `time_off`, `booking_series`, `bookings` y `booking_events`;
  - columnas nuevas en `services`, `price_extras`, `quote_requests` y `users`.
- **Enums:** `BookingStatus` (con `holdsSlot()` y `canTransitionTo()`), `BookingFrequency` y `BookingSource`.
- **Modelos y factories:** `Customer`, `Address`, `Crew`, `CrewHour`, `TimeOff`, `BookingSeries`, `Booking` y `BookingEvent`.
- **Morph map:** se suman `booking` y `customer`.
- **Generador de `reference`:** alfabeto sin caracteres ambiguos y reintento ante colisión.
- **Tests:**
  - casts (incluido `access_instructions` cifrado en la base de datos);
  - relaciones y cascadas;
  - transiciones de estado válidas e inválidas;
  - unicidad de la referencia;
  - borrar una reserva borra sus notas y eventos.

#### Tarea 2 — Configuración, equipos y duraciones
- **Configuración:** `Settings::bookings()` con los valores por defecto de §3.
- **Admin de configuración:** `Admin\BookingSettingsController` y `admin/bookings/settings.tsx` (owner). El editor de franjas valida inicio < fin, sin solapes y entre 2 y 6 franjas.
- **Equipos:** `Admin\CrewController` + `TimeOffController` y `admin/crews/index.tsx`, con equipos, la grilla semanal y las ausencias.
- **Servicios y extras:**
  - editor de servicios: `is_bookable` y las tres duraciones (obligatorias si es reservable);
  - editor de extras: `duration_minutes`.
- **Tests:**
  - solo el owner;
  - validación de franjas y horarios (fin > inicio);
  - un servicio reservable sin duraciones se rechaza;
  - ausencia de todo el negocio (`crew_id` null).

#### Tarea 3 — Motor de disponibilidad
- **Clases:** `app/Bookings/BookingQuote.php`, `Availability.php`, `Slot.php`, `BookingDraft.php`, `BookingPlacer.php` y `SlotTaken.php`.
- **Tests** (`tests/Unit/Bookings/AvailabilityTest.php`, por tabla de casos):
  - **Horario y ausencias:**
    - fuera de horario;
    - ausencia parcial y de día completo;
    - feriado del negocio.
  - **Choques con otras reservas:**
    - con margen de traslado;
    - una cancelada no bloquea; una *Pending* sí.
  - **Límites del trabajo y de la franja:**
    - un trabajo que no cabe antes del fin de la jornada;
    - límites exactos de la franja (inicio = `window.end` vale);
    - anticipación mínima y horizonte.
  - **Varios equipos:** se elige el inicio más temprano, y luego el equipo menos cargado.
  - **Reprogramación:** ignora la propia reserva.
  - **Horario de verano:** el primer domingo de octubre y el de abril.
  - **Doble reserva:** dos `place()` seguidos sobre la última franja libre → el segundo lanza `SlotTaken`.
  - **Fórmula de `BookingQuote`:** coincide con `PriceEstimator` y redondea la duración a 15 min.

### 7B — Admin

#### Tarea 4 — Reservas y clientes: backend
- **Reservas** (`Admin\BookingController`):
  - `index`: pestañas, filtros y búsqueda con LIKE escapado (`!`);
  - `show`, `create` y `store`, con override y evento `override`;
  - `update`: estado, reprogramación, equipo y precio final;
  - `destroy` (owner) y `export`.
- **Clientes** (`Admin\CustomerController`): `index`, `show`, `update`, y `destroy` / `anonymize` (owner).
- **Cotización → reserva:** `Admin\QuoteBookingController@store`. Pasa la cotización a *Won* y la enlaza.
- **Eventos de dominio:** en `app/Events/Bookings/`, más el registro en `booking_events` de cada cambio.
- **Navegación:** `inbox.pendingBookings` en la prop compartida.
- **Tests:**
  - permisos: invitado, sin rol, editor, owner;
  - transiciones inválidas → 422;
  - reprogramar con conflicto sin override → 422, con override → OK y registrado;
  - la conversión desde una cotización;
  - CSV sin instrucciones de acceso;
  - anonimizar.

#### Tarea 5 — Recurrencias
- **Generación:** `App\Bookings\SeriesGenerator` y el comando `bookings:generate-series`.
- **Acciones sobre la serie:**
  - crear desde el admin o desde una reserva online recurrente;
  - pausar, reanudar y terminar;
  - editar "solo esta" o "esta y las siguientes".
- **Conflictos:** la visita se crea marcada `needs_attention` con su motivo.
- **Tests:**
  - semanal, quincenal y mensual (cada 4 semanas);
  - `generated_until` se respeta (idempotente);
  - un feriado marca *Needs attention*;
  - "esta y las siguientes" no pisa las visitas editadas a mano;
  - terminar la serie cancela las futuras *Pending*/*Confirmed* y avisa.

#### Tarea 6 — Calendario (frontend)
- **Componentes** (`resources/js/components/admin/bookings/calendar/`): `day-view.tsx`, `week-view.tsx`, `month-view.tsx`, `agenda.tsx` y `booking-card.tsx`.
- **Arrastre** con dnd-kit (Mouse/Touch, `DragOverlay`): el movimiento es optimista y se revierte ante cualquier fallo, como el tablero de la Fase 5. Diálogo de conflicto.
- **Página:** `admin/bookings/calendar.tsx`. Recuerda la vista y el equipo filtrado en la sesión.
- **Revisión** en el navegador a 375/768/1440, con datos de muestra de 3 equipos y una semana cargada.

#### Tarea 7 — Fichas, formularios y navegación (frontend)
- **Páginas:**
  - `admin/bookings/{index,show,create}.tsx`;
  - `admin/customers/{index,show}.tsx`;
  - la hoja del día imprimible.
- **Integraciones:**
  - el botón "Create booking" en la ficha de cotización;
  - las tarjetas del dashboard;
  - el grupo "Bookings" con su badge y la paleta de comandos.
- **Revisión:** en el celular, el flujo de confirmar un *Pending*, asignar equipo, ajustar precio y completar.

### 7C — Público

#### Tarea 8 — Emails, `.ics` y listeners
- **Mailables:** los de §7, con sus vistas HTML y de texto.
- **`.ics`:** `App\Bookings\Ics`.
- **Listeners:** uno por evento de dominio.
- **Límites:** reutiliza `ConfirmationLimiter`.
- **Tests:**
  - cada evento encola el email correcto;
  - el HTML escapa el texto del cliente;
  - el contenido del `.ics` (UID, SEQUENCE, horas en UTC, CANCEL);
  - el límite;
  - un modelo borrado no rompe el job.

#### Tarea 9 — Asistente público
- **Rutas:**
  - `GET /book`, `GET /book/availability` y `POST /book`;
  - middleware `bookings.enabled`: 404 si está apagado.
- **Validación** (`StoreBookingRequest`):
  - honeypot, throttle y Turnstile cuando esté configurado;
  - suburbio atendido y servicio reservable;
  - extras publicados y franja válida;
  - día dentro del horizonte;
  - términos aceptados.
- **Página editable:** `App\Content\BookPage` y su entrada en Pages.
- **Componentes React:**
  - `pages/book.tsx`;
  - `components/site/booking/`: `wizard.tsx`, `step-where.tsx`, `step-home.tsx`, `step-when.tsx`, `step-details.tsx`, `step-review.tsx`, `calendar-picker.tsx` y `summary.tsx`.
- **Precarga:** `withBookingPrefill()` en `quote-events.ts`.
- **CTAs:** en el header, los servicios, el estimador y el CTA final, solo si `enabled` y el servicio es reservable.
- **Tests:**
  - interruptor apagado → 404 y sin CTAs en el HTML;
  - validaciones;
  - `SlotTaken` → 422 con el mensaje;
  - *Pending* vs `auto_confirm`;
  - un cliente existente no se modifica;
  - reutilización de la dirección;
  - límites de *Pending* por email e IP;
  - la disponibilidad pública no expone equipos.
- **Revisión:** en el navegador, reserva completa a 375 px y con teclado solamente.

#### Tarea 10 — Gestión por el cliente
- **Rutas:** `bookings/{reference}/manage` (firmada), `reschedule` (POST) y `cancel` (POST), con la vista React `pages/booking-manage.tsx`.
- **Reglas:**
  - límite de cancelación;
  - "Skip this visit" en series;
  - las acciones disparan los eventos y, por ellos, los emails.
- **Tests:**
  - firma inválida o vencida → 403;
  - antes y después del límite;
  - reprogramar a una franja ocupada → 422;
  - saltar una visita de una serie no afecta a las demás.

### 7D — Automatización

#### Tarea 11 — Recordatorios, resumen y feed iCal
- **Comandos:** `bookings:send-reminders` y `bookings:daily-digest`, programados en `routes/console.php`.
- **Agradecimiento:** `BookingThanks` al completar, si hay `review_url`.
- ~~**Feed iCal**~~: fuera del alcance acordado (R12). No se agrega `users.calendar_token`.
- **Tests:**
  - un recordatorio se envía una sola vez;
  - no se envía para canceladas;
  - zona horaria correcta;
  - el contenido del resumen.

#### Tarea 12 — SMS (fuera del alcance acordado; referencia para una mejora futura)
- **Envío:** canal `App\Notifications\Channels\ClickSendChannel` (HTTP), normalización de teléfonos AU y `sms_enabled` en la configuración.
- **Tests:** con `Http::fake()`, formato E.164, que un fallo quede registrado y el email salga igual.

### 7E — Pagos (fuera del alcance acordado; referencia para una mejora futura)

#### Tarea 13 — Tarjeta guardada
- `SetupIntent` en el paso 5.
- Stripe Customer y datos de la tarjeta en `customers`.
- Configuración `bookings.payments_enabled`.
- **Tests:** con un cliente de Stripe simulado, que solo se guarden ids, marca y últimos 4.

#### Tarea 14 — Cobros, reembolsos y webhooks
- Cobro al completar, flujo de pago fallido, reembolsos desde la ficha y cargo por cancelación tardía.
- Webhooks con firma e idempotencia; tabla `payments`.
- **Tests:** éxito, `requires_action`, fallo, reembolso parcial, webhook duplicado y firma inválida.

### 7F — Portal de limpiadores (incluido, R9-B)

#### Tarea 15 — "My jobs"
- `UserRole::Cleaner`, `crew_user`, gate `access-crew` y rutas `/crew`.
- Vistas de hoy y próximos, "Start" y "Complete", nota al dueño.
- Invitación de limpiadores desde Users.
- **Tests:**
  - un limpiador solo ve los trabajos de sus equipos;
  - instrucciones de acceso solo el día del trabajo;
  - sin acceso a `/admin` ni a precios.

### 7G — Cierre

#### Tarea 16 — Auditoría y cierre
- **Recorrido completo en el navegador:**
  1. Reserva pública en el celular.
  2. El dueño confirma desde el celular.
  3. El cliente reprograma con el enlace.
  4. Llega el recordatorio.
  5. El dueño completa la reserva.
  6. Llega el agradecimiento.
- **Además:**
  - una serie quincenal con un feriado;
  - conversión desde una cotización.
- **Accesibilidad:** teclado en el calendario del asistente, en las franjas y en el calendario del admin. Lighthouse en `/book`.
- **Rendimiento:** el asistente en un chunk propio; el JS inicial de las demás páginas no cambia.
- **Cierre técnico:** `build:ssr` y revisor final de toda la fase.
- **Documentación:**
  - sección "Bookings" del manual del admin (se une al de la Fase 6);
  - notas de Privacy Policy para el cliente;
  - §Estado de este plan, el roadmap y la memoria.

**Criterio de aceptación de la fase:**
- un cliente reserva en línea desde el celular, en menos de 2 minutos, una franja realmente libre;
- el dueño la confirma, la reprograma y la completa desde el celular;
- el cliente recibe confirmación, recordatorio y puede gestionar su reserva sin llamar;
- es imposible reservar dos veces el mismo hueco.

---

## 13. Impacto en el despliegue (Fase 6)

Además de lo ya previsto (`APP_URL`, `APP_TIMEZONE=Australia/Adelaide`, worker de colas, cron del scheduler, proveedor de email con SPF/DKIM):
- **Locks:** `CACHE_STORE=database` (o `redis`) para el bloqueo de `BookingPlacer`.
- **`APP_KEY`:** respaldada fuera del servidor. Sin ella, las instrucciones de acceso cifradas no se pueden leer.
- **Scheduler:** suma tres comandos (§7). El cron ya existente los cubre.
- **7E:** claves de Stripe y endpoint de webhook registrado en Stripe.
- **SMS:** credenciales de ClickSend.
- **Servidor:** el droplet de 2 GB alcanza para el volumen esperado; no cambia la propuesta de hosting.
- **Interruptor:** `bookings.enabled` se enciende recién cuando el dueño cargó equipos, horarios y duraciones y probó una reserva.

---

## 14. Riesgos y mitigaciones

| Riesgo | Mitigación |
|---|---|
| Doble reserva del mismo hueco | Lock por día + transacción + revalidación en el servidor; test explícito |
| Duraciones mal estimadas → atrasos | Duraciones editables por servicio y extra; precio y hora internos ajustables al confirmar (R1-A); margen de traslado |
| Solicitudes falsas que retienen huecos | Turnstile, honeypot, límites por email e IP, el dueño rechaza con un clic; sin `auto_confirm` por defecto |
| El dueño tarda en confirmar | Badge, tarjeta del dashboard y resumen diario; el email al cliente dice "we'll confirm within one business day" |
| Errores en el cambio de horario | Fechas siempre en la zona de la app y tests de los dos domingos de cambio |
| Crece el alcance (facturación, nómina, rutas) | Fuera de alcance explícito (§15); cada pedido nuevo se cotiza aparte |
| Emails de reserva en spam | Proveedor con SPF/DKIM (Fase 6) antes de encender el interruptor |
| Costos variables (SMS, Stripe) | Opcionales y desactivados por defecto; los paga el negocio según su uso |

---

## 15. Fuera de alcance

- Facturación y contabilidad, como la integración con Xero.
- Nómina y horas de los limpiadores.
- Optimización de rutas.
- App nativa.
- Chat.
- Gift cards o cupones.
- Sincronización bidireccional con Google Calendar (R12-B).
- Portal con contraseña (R5-B).

Se pueden planificar después como fases propias.

---

## 16. Próximo paso

1. Revisar este plan con el cliente y responder R1–R12, más los datos operativos de §1.
2. Cotizar la fase por subfases: núcleo y opcionales por separado.
3. Empezar por 7A, que no depende de las respuestas salvo R3. Lo demás se ajusta según lo decidido, y el interruptor permite desplegar la Fase 6 en paralelo.

---

## 17. Estado (2026-10-23, trabajo desatendido)

**Hecho (T1–T11 y T15), con revisor por tarea y correcciones re-verificadas.** Tests: 390 en verde (112 de reservas). tsc, ESLint, Prettier, Pint y `build:ssr` en verde. Probado en el navegador a 375 y 1440 px.

| Tarea | Estado | Notas |
|---|---|---|
| T1–T3 Fundamentos y motor | ✅ | Tiempos en hora de Adelaide; el motor trabaja con timestamps. |
| T4–T5 Admin backend y recurrencias | ✅ | — |
| T6–T7 Calendario, fichas, formularios, navegación | ✅ | Arrastrar en vistas día y semana. Mover al pasado pide confirmación y no avisa al cliente. Botón "Book this clean" en las cotizaciones. Tarjeta "Today's cleans" en el dashboard. |
| T8 Emails, `.ics` y listeners | ✅ | Agradecimiento solo para limpiezas únicas o la primera visita de una serie. El `.ics` empieza al inicio de la franja de llegada y lleva ATTENDEE. |
| T9 Asistente público `/book` | ✅ | Página editable en Pages (Book online). Enlaces "Book online" en el header, los servicios, el estimador y el CTA final, solo con el interruptor encendido. |
| T10 Gestión por el cliente | ✅ | Enlace firmado, válido hasta 7 días después de la visita. Funciona aunque la reserva online esté apagada, porque las reservas hechas por el equipo también lo envían. |
| T11 Recordatorios y resumen diario | ✅ | `bookings:send-reminders` (cada hora) y `bookings:daily-digest` (07:00). |
| T15 Portal de limpiadores `/crew` | ✅ | El dueño agrega e invita limpiadores desde Teams & hours. No hay página Users, así que la invitación se hace por equipo. |
| T16 Cierre | ⏳ | Pendiente: recorrido completo con el cliente, manual del admin, Lighthouse en `/book` y notas de la Privacy Policy. |

**Desvíos respecto del plan:**
- Mínimo de 1 franja (no 2).
- `booking_series.start_time` agregado.
- Sin feed iCal (R12, fuera de alcance), sin SMS ni Stripe.
- El rol `cleaner` no entra al admin. `isStaff()` ahora significa owner/editor.
- Límites antiabuso del público: 3 *Pending* por email; 3 reservas por email y por día (cualquier estado); 5 por IP y por día. Cuentan solo las reservas logradas y dan un mensaje neutro.
- `trustProxies` activado y, en producción, la raíz de URL forzada a `APP_URL` con https.

**Para el despliegue (Fase 6):**
- Worker de colas (los emails van en cola) y cron del scheduler.
- `APP_URL` exacto con https; si no, fallan las firmas de los enlaces.
- Origen detrás de Cloudflare: idealmente con firewall a sus rangos, para que no se pueda falsear `X-Forwarded-For`.
- Respaldar `APP_KEY`, porque cifra las instrucciones de acceso.

**Pendiente del cliente:** las respuestas al cuestionario (equipos, horarios, franjas, duraciones, plazos, términos y enlace de reseñas). Se cargan en el admin y no requieren desarrollo.

**2026-11-03 — Fase 7H:** el cliente respondió el cuestionario. El precio pasa a ser cerrado y por hora-limpiador (con booking fee), cambian los defectos (24 h, 30 días, términos) y se precargan los feriados de SA. Ver `docs/plans/2026-11-03-fase-7h-precio-por-hora.md` §5.

### 17.1 Texto base para la Privacy Policy (para que el cliente lo revise; no es asesoría legal)

> **Bookings.** When you book a clean we collect your name, email, phone number, the address to be cleaned and any access details, parking or pet notes you give us. We use them to schedule and carry out your clean, to send you booking emails (confirmation, changes, a reminder and a thank-you), and to contact you about your booking. Access details are stored encrypted and are only shown to our team on the day of your clean; they are never included in emails. We keep booking records for our accounts; you can ask us to delete or anonymise your details at any time, and we will keep only what the law requires.

Se agrega en Pages → Privacy Policy cuando se active la reserva online.
