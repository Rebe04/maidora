# Cambios del cliente al asistente /book (2026-12-21): días preferidos, franjas fijas, inicio y días por semana

Estado: **plan para implementar por partes** (B1 → B4). Va antes que el Proyecto A ([2026-12-21-proyecto-a-plataforma-limpiadores.md](2026-12-21-proyecto-a-plataforma-limpiadores.md)).

## 0. Qué pidió el cliente

1. **"Which days suit you best?"**: Any day, Mon, Tue, Wed… Se pueden elegir varios días.
2. **Hora de llegada**: tres franjas fijas, 8–11 am, 11 am–2 pm y 2–5 pm. **No** se calcula con la disponibilidad de los limpiadores: "no queremos automatizar nada por ahora".
3. **"When would you like your clean to start?"**: "As soon as possible" o una fecha en un calendario desplegable, como en absolutedomestics.
4. En **How often**, al elegir *Weekly*, se pregunta **"How many days per week should the clean occur?"** (1 a 5), como en la captura. El cliente puede querer 2 o 3 limpiezas por semana.

## 1. La idea en una línea

La reserva online deja de buscar un día, una hora y un equipo libres. Pasa a ser una **solicitud con preferencias**: entra siempre como *pending*, sin equipo, y la oficina llama al cliente, acuerda el día y el limpiador, la mueve a esa hora y la confirma. Todo lo que ya existe en el admin (mover, asignar, confirmar, serie regular al confirmar) se usa tal cual.

### Cómo se guarda (sin romper el calendario)

Hoy `bookings.starts_at` y `ends_at` son obligatorios, y el calendario, los recordatorios, el .ics, el link del cliente y el portal de limpiadores dependen de ellos. Hacerlos opcionales ya está previsto en el Proyecto A (A1). Para no adelantar ese cambio grande:

- **Colocación provisional**: la solicitud se guarda en el **primer día preferido** a partir del inicio pedido (o del primer día con aviso suficiente, si eligió "As soon as possible"), al **comienzo de la franja elegida**, **sin equipo** y marcada *needs attention* con el texto "Online request: call the customer to agree the day, time and cleaner."
- No se revisa ningún choque ni disponibilidad (no hay equipo asignado).
- Al cliente **nunca** se le muestra esa fecha provisional como si fuera la reserva. Ve sus preferencias y "we'll call you to confirm".
- Las preferencias se guardan aparte, con los nombres que ya usa el plan del Proyecto A, para que A1 las reutilice:

| Columna nueva en `bookings` | Tipo | Qué guarda |
|---|---|---|
| `preferred_days` | json nulo | `["any"]` o días ISO `[1, 3]` (1 = lunes) |
| `preferred_window` | string(30) nulo | clave de la franja elegida (`morning`, `midday`, `afternoon`) |
| `preferred_date` | date nulo | fecha de inicio pedida; **nulo = as soon as possible** |
| `visits_per_week` | tinyint, por defecto 1 | 1 a 5, solo con *weekly* |

Las reservas hechas por la oficina dejan esas columnas en nulo, o en 1, y no cambian.

## 2. Decisiones tomadas (por defecto, ajustables)

| Punto | Decisión |
|---|---|
| Confirmación | Las reservas online quedan **siempre pendientes**. El interruptor "auto-confirm" sale de Settings → Online booking (no tendría efecto). |
| Días ofrecidos | "Any day" + **lunes a sábado**. Un ajuste nuevo en Settings → Online booking ("Days customers can choose") permite sumar el domingo o quitar días. |
| "Any day" | Es excluyente: al marcarlo se desmarcan los demás días, y al marcar un día se desmarca "Any day". |
| Días por semana vs. días elegidos | Con 2 o más limpiezas por semana hay que elegir **al menos esa cantidad de días**, o "Any day". |
| Franjas | Se cambian los valores por defecto a 8–11 am / 11 am–2 pm / 2–5 pm, **conservando las claves** (`morning`, `midday`, `afternoon`). Una migración de datos actualiza las franjas guardadas solo si siguen siendo las viejas por defecto. Si el cliente ya las personalizó, no se tocan. Todas las franjas se muestran siempre habilitadas. |
| Calendario de inicio | Mismo `CalendarPicker`, en modo "sin disponibilidad": se puede elegir cualquier día desde el aviso mínimo (`lead_hours`) hasta `horizon_days`. Se abre como desplegable debajo de "Choose a date". |
| Precio con varios días por semana | El resumen muestra el precio **por limpieza** y, debajo, "× 2 cleans a week = $X a week". Cada visita cobra la tarifa semanal. |
| Varias limpiezas por semana en el admin | La solicitud es **una** reserva (la primera visita) con `visits_per_week = 2`. En el admin aparece un aviso "Wants 2 cleans a week (Mon, Thu)" y un botón **"Add another weekly day"**. El botón crea otra reserva igual (cliente, dirección, servicio, horas, precio) el día y la hora que elija la oficina. Al confirmarla, cada una arma su propia serie semanal (el listener actual). |
| Link del cliente (manage) | Mientras está pendiente: muestra las preferencias y permite **cancelar**, pero **no mover**. Una vez confirmada, funciona como hoy. |
| Endpoint `GET /book/availability` | Se elimina, junto con sus tests. `Availability` queda, porque la usan el admin y el link del cliente. |
| Mensaje final y correos | Usan siempre los textos de "pendiente" ("We'll call you to confirm the day and your cleaner"). |

## 3. Fases

Cada fase se puede subir sola. Rama sugerida: `client-changes/booking-preferences`.

### B1. Franjas fijas de llegada (≈1–2 h)

- [x] `Settings::DEFAULT_BOOKING_WINDOWS` → 8–11 am (08:00–11:00), 11 am–2 pm (11:00–14:00), 2–5 pm (14:00–17:00), con las mismas claves.
- [x] Migración de datos: si `bookings.windows` guardado es igual a las tres franjas viejas, reemplazarlo por las nuevas.
- [x] Revisar que `BookingPlacer::windowFor()` siga etiquetando bien los horarios que pone la oficina.
- [x] Test: los valores por defecto nuevos y la migración (reemplaza las viejas y respeta las personalizadas).

**Listo cuando:** /book y el admin muestran las tres franjas nuevas.

**Hecho (2026-12-21):** migración `2026_12_21_000001_update_default_booking_windows`. Los tests de agenda fijan las franjas viejas con el trait `WithTwoHourWindows`, porque prueban la lógica de huecos y no los valores por defecto. Test nuevo: `BookingWindowsTest` (5). Suite completa: 432 en verde. Un horario de la oficina que cae justo en el límite (11:00 o 14:00) toma la franja anterior, igual que antes.

### B2. Paso "When" con preferencias, sin disponibilidad (≈8–10 h)

Backend:
- [x] Migración: `preferred_days`, `preferred_window`, `preferred_date` y `visits_per_week` en `bookings`, con casts en `Booking`.
- [x] Ajuste `bookings.days` (días ofrecidos, por defecto 1–6) en `Settings::bookings()` y en la página de ajustes. Se quita el interruptor auto-confirm.
- [x] `StoreBookingRequest`:
  - fuera `date`;
  - `days` es un array, `["any"]` o días ofrecidos sin repetir;
  - `window_key` sigue igual;
  - `start` es `asap` o `date`;
  - `start_date` es obligatorio si `start=date`, `Y-m-d`, entre el primer día con aviso y `horizon_days`;
  - `visits_per_week` (B3).
- [x] `BookingDraft`: agregar las preferencias.
- [x] `BookingPlacer::request(BookingDraft)`: calcula el día provisional (el primer día preferido ≥ inicio), crea la reserva sin equipo a la hora de inicio de la franja, la deja *pending* con el *attention reason* de solicitud online y registra el evento `created`.
- [x] `BookingController::store`:
  - usa `request()`;
  - ya no captura `SlotTaken`;
  - deja siempre el estado *pending*;
  - mantiene los límites por IP y por email.
- [x] Borrar `BookingController::availability`, su ruta y sus tests.
- [x] `PublicPages::bookingWizard()`: enviar `days` (los ofrecidos), `first` (el primer día que se puede pedir) y `last`. Quitar `autoConfirm`.

Frontend (`components/site/booking/wizard.tsx`, `types.ts`, `calendar-picker.tsx`):
- [x] Paso 3, con el título "When suits you?", en este orden:
  - "Which days suit you best?", con chips de selección múltiple (Any day, Mon… Sat);
  - "Arrival time", con las 3 franjas como tarjetas, todas habilitadas;
  - "When would you like your clean to start?", con dos opciones: "As soon as possible" y "Choose a date". La segunda despliega el calendario.
- [x] `CalendarPicker`: un modo sin disponibilidad, con todos los días del rango elegibles, sin puntos ni "loading".
- [x] Quitar el fetch de disponibilidad y su estado (`known`, `range`, `month`, `refresh`, etc.).
- [x] Borrador en `sessionStorage`: guardar `days`, `start` y `start_date`. Si la fecha guardada ya pasó, se descarta.
- [x] Validación del paso: al menos un día, una franja y, si eligió fecha, una fecha.
- [x] `FIELD_STEP` con los campos nuevos.
- [x] Resumen lateral (`summary.tsx`): mostrar "Mon, Wed · 8–11 am · Starting as soon as possible" en lugar de la fecha.
- [x] Tests: crear la solicitud con "any" y con días, con ASAP y con fecha; el día provisional calculado; y los errores (sin días, fecha fuera de rango, día no ofrecido).

**Listo cuando:** se puede reservar sin que se pida ni se calcule disponibilidad; la reserva aparece pendiente y sin asignar en el admin, el día preferido.

**Hecho (2026-12-21):**
- Migración `2026_12_21_000002_add_preferences_to_bookings`.
- `App\Bookings\Preferences` calcula el día provisional y arma las columnas. `BookingPlacer::request()` crea la solicitud sin equipo y marcada (`REQUEST_REASON`). `Booking::isRequest()` dice si es una solicitud pendiente.
- `bookings.days` reemplaza a `bookings.auto_confirm` en los ajustes. La ruta `/book/availability` ya no existe.
- `CalendarPicker` acepta `open`: todos los días del rango se pueden elegir y no hay puntos.
- Tests:
  - `BookingPublicTest` reescrito (16);
  - `BookingSetupTest` tiene uno nuevo para los días;
  - suite completa: 435 en verde.
- Probado en el navegador: elegir los días, la franja y la fecha en el desplegable, y enviar. La reserva quedó pendiente, sin equipo y marcada, el jueves 24 a las 2 pm.
- En la base local quedó la solicitud de prueba MD-DRPZM (qa-request@maidora.test).

### B3. Días por semana con "Weekly" (≈3–4 h)

- [x] Debajo de "How often?", solo con *weekly*: "How many days per week should the clean occur?", con botones 1 a 5 (como la captura). Por defecto, 1.
- [x] Validación: `visits_per_week` entre 1 y 5, y solo vale más de 1 con *weekly* (si no, se guarda 1). Con días concretos, hacen falta tantos días elegidos como `visits_per_week`.
- [x] Al cambiar a otra frecuencia, se vuelve a 1.
- [x] Resumen y barra del celular: "× N cleans a week" y el total semanal.
- [x] Tests de validación y del total mostrado.

**Listo cuando:** un cliente semanal puede pedir 2 o 3 limpiezas por semana y el pedido llega con esa cantidad.

**Hecho (2026-12-21):**
- Botones 1–5 debajo de "How often?", solo con *Weekly*. Al cambiar la frecuencia vuelve a 1.
- `Preferences::visitsFor()` solo deja más de una limpieza por semana si el servicio pregunta la frecuencia y es *weekly*. El backend aplica la misma regla.
- Si se eligieron días concretos, tiene que haber al menos tantos como limpiezas por semana (validación `after()` en `StoreBookingRequest`, y también en el paso 3 del asistente).
- El resumen muestra "Cleans a week" y "N cleans a week: $X a week, plus the $25 booking fee once". La barra del celular agrega "N cleans a week".
- Tests: 2 nuevos en `BookingPublicTest`. Suite completa: 437 en verde. Probado en el navegador.

### B4. Correos, link del cliente y admin (≈5–7 h)

- [x] Correo al cliente (`BookingRequested`) y al equipo (`TeamBookingMail`): si la reserva es una solicitud online sin confirmar, mostrar las preferencias:
  - días;
  - franja;
  - inicio (ASAP o la fecha);
  - limpiezas por semana.

  No mostrar la fecha provisional. Sin .ics hasta que se confirme.
- [x] Mensaje final del asistente: siempre los textos de "pendiente". Revisar que el texto por defecto de Pages → Book diga que se los llamará para acordar el día.
- [x] Textos por defecto de Pages → Book que ya no son ciertos. Cambiarlos también en el contenido guardado si siguen siendo los de fábrica, como en la migración de "Join Our Team":
  - `success.pending_body` dice "The time you chose is held for you meanwhile";
  - `guide.when_note` dice "Pick an arrival time… You can move or cancel it later from your confirmation email".
- [x] Link del cliente (`ManageBookingController` y `booking-manage.tsx`): mientras está pendiente, mostrar las preferencias, ocultar "move" y dejar "cancel". El reschedule del backend rechaza las solicitudes pendientes.
- [x] Admin, ficha de la reserva (`admin/bookings/show.tsx`):
  - una tarjeta "Customer's preferences" con días, franja, inicio y limpiezas por semana;
  - el aviso "Wants N cleans a week";
  - el botón **"Add another weekly day"** (fecha, hora y equipo), que crea otra reserva igual con `placeAt()` y registra el evento.
- [x] Admin, lista y calendario: las solicitudes online pendientes se distinguen, por ejemplo con la etiqueta "Request".
- [x] Tests: el contenido de los correos, la ficha con preferencias, "Add another weekly day" y el link del cliente sin reschedule.

**Hecho (2026-12-21).** Una columna más, `placeholder_time`, en la misma migración de preferencias (todavía sin desplegar). Se pone en true al crear la solicitud y vuelve a false cuando la oficina la mueve, le asigna equipo, la confirma o la marca como resuelta. Mientras está en true, nadie ve la fecha provisional: los correos, el link del cliente, la lista ("Request · Call to arrange") y el calendario (etiqueta "Request") muestran las preferencias. Si se cancela o se rechaza, el correo también muestra las preferencias. Ninguna solicitud pendiente se puede mover desde el link del cliente; si la fecha todavía es provisional, se puede cancelar aunque falten menos horas que el corte. "Add another weekly day" (`AnotherWeeklyDayController`) crea la copia pendiente, sin booking fee y con origen Online, así que al confirmarla arranca su propia serie semanal. Queda registrada en el historial de ambas reservas. Textos nuevos de Pages → Book, con su migración `2026_12_21_000003`. 7 tests en `BookingRequestsTest`.

**Listo cuando:** la oficina ve todo lo que pidió el cliente, lo agenda con las herramientas de siempre, y el cliente nunca recibe una fecha que nadie acordó.

## 4. Cierre

- [x] Suite completa en verde (444), `tsc`, ESLint, Prettier y Pint.
- [x] `npm run build:ssr`. Revisados en Chrome el link del cliente, la ficha del admin con "Add another weekly day" y la lista (/book ya se había revisado en B2 y B3).
- [ ] Deploy: `php artisan migrate --force` (columnas y franjas). Revisar en Settings → Online booking las franjas y los días ofrecidos.
- [ ] Avisar al cliente: las reservas online ya no se confirman solas; la oficina las confirma desde Bookings, en la lista de pendientes.

## 5. Estimación

| Fase | Horas |
|---|---|
| B1 Franjas | 1–2 |
| B2 Paso "When" y solicitud | 8–10 |
| B3 Días por semana | 3–4 |
| B4 Correos, link y admin | 5–7 |
| Cierre (QA, build, deploy) | 2–3 |
| **Total** | **19–26 h** (unos 3 días) |

## 6. Relación con el Proyecto A

- Las cuatro columnas de preferencias son las que el Proyecto A ya preveía (`preferred_date`, `preferred_window`) más `preferred_days` y `visits_per_week`. En A1 se reutilizan, y la "colocación provisional" se reemplaza por `starts_at` nulo ("date pending").
- "Add another weekly day" anticipa cómo una solicitud de varios días por semana se reparte en varias series (o, en el Proyecto A, en varias ofertas a limpiadores).
