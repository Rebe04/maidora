# Fase 7H — Respuestas del cliente: precio por hora y ajustes de reservas

**Fecha:** 2026-11-03. **Origen:** respuestas del cliente al cuestionario «Maidora Online Booking Questions» (Word en `Orange Cleaning/`) y aclaraciones del usuario del mismo día.

## 1. Decisiones del cliente

| Tema | Decisión | Impacto |
|---|---|---|
| R1 Confirmación | El dueño revisa cada solicitud | Ya es el defecto (`auto_confirm` apagado) |
| R4 Llegada | Franjas de 2 h | Ya es el defecto |
| R11 Servicios | Los 4 se reservan online | `is_bookable` en la semilla |
| R7 Cancelación | **24 h** (coincide con sus términos: aviso de 24 h, $50 de cargo tardío, $50 de visita fallida) | Defecto 48 → 24; texto de términos por defecto |
| R6 Recurrencias | Semanal, quincenal y cada 4 semanas | Ya soportado |
| R10 Precio | **Cerrado**, cobrado **por hora y por limpiador** | Cambio de modelo (§2) |
| Pago | Lo cobra el limpiador en la casa | El portal `/crew` muestra el importe a cobrar |
| Equipo | Cada limpiador trabaja solo, con su horario. Aún no hay equipo | Un "team" por limpiador; se carga después |
| Plazos | 30 min de traslado, 1 día de anticipación, **30 días** hacia adelante | Defecto de `horizon_days` 60 → 30 |
| Avisos | Email editable en el admin | Ya existe (`bookings.recipients`) |
| Feriados | Cerrado | Se precargan los de SA (§4) |
| Reseñas | Sin perfil de Google por ahora | Nada |

## 2. Modelo de precio por hora

Tarifas del cliente (con GST):

| Servicio | Mínimo | Precio del mínimo | Hora adicional | Booking fee |
|---|---|---|---|---|
| Regular Domestic | 2 h | $80 (2 × $40) | $40 | $25 |
| Once-Off | 3 h | $260 | $60 | — |
| Move-In/Move-Out | 3 h | $260 | $60 | — |
| Event | 3 h | $295 | $65 | — |

**Reglas:**
- Se cobran horas-limpiador: 2 limpiadores 1 h = 2 h.
- El cliente elige cuántas horas reserva (pasos de 30 min, desde el mínimo). El sistema le **sugiere** las horas según dormitorios y baños, con las duraciones del servicio si el dueño las cargó; si no, el mínimo.
- Los extras se cobran por tiempo: cada extra suma sus minutos, cobrados a la tarifa por hora del servicio.
- **Precio** = precio del mínimo + (minutos − mínimo) × tarifa/60, con el descuento por recurrencia si el dueño lo configura (hoy 0 %), + booking fee.
- **Booking fee:** se cobra en cada reserva única y en la primera visita de una serie. Las visitas siguientes de la serie no la llevan. "Cada 4 semanas" se trata igual que semanal y quincenal.
- La duración en el calendario es igual a las horas facturadas (un limpiador). Si el dueño manda dos limpiadores, ajusta la hora interna desde el admin; el precio no cambia.

**Datos:**
- `services`: + `hourly_rate`, `min_minutes`, `booking_fee`; `price_from` pasa a significar "precio del mínimo" (vacío = mínimo × tarifa); se eliminan `price_per_bedroom` y `price_per_bathroom`.
- `price_extras`: se elimina `price` (el extra solo tiene minutos).
- `bookings`: + `booking_fee` (centavos incluidos en el precio), para que la serie copie el precio sin la fee.

**Superficie:**
- `PriceEstimator` (fórmula única) y `BookingQuote` (+ minutos elegidos, + fee).
- Asistente `/book`: selector de horas en el paso 2, "Price" en lugar de "Estimated price", desglose de la fee.
- `/prices`: estimador por servicio, frecuencia y horas; extras con su tiempo; tarjetas "From $X" = precio del mínimo.
- Admin: formulario de servicio (tarifa, mínimo, precio del mínimo, fee), tabla de Prices, extras en minutos, formulario de reserva con horas.
- Portal `/crew`: "To collect".

## 3. Ajustes de configuración
- Defectos: `cancel_cutoff_hours` 24, `horizon_days` 30, `terms` con el texto del cliente.
- Semilla de servicios: tarifas de §2 e `is_bookable`.

## 4. Feriados de SA
- Comando `bookings:load-holidays`, idempotente: carga los feriados de día completo de `database/data/sa-public-holidays.php` como ausencias de todo el negocio (`time_off.crew_id` nulo).
- Los feriados de medio día (24 y 31 de diciembre desde las 19 h) no afectan las limpiezas y no se cargan.
- **Fuente:** las reglas del *Public Holidays Act 2023* (SA), contrastadas con listados de terceros. SafeWork SA y Fair Work no se pudieron leer de forma automática. El dueño los revisa en Teams & hours → Time off. Hay que agregar el año siguiente cada diciembre.

## 5. Estado (2026-11-03, hecho)

**Hecho.** Tests: 395 en verde. Pint, tsc, ESLint (archivos tocados), Prettier y `build:ssr` en verde. Sin QA en el navegador.

**Modelo y fórmula**
- Migración `2026_11_03_000001_switch_to_hourly_pricing`: `services` + `hourly_rate`, `min_minutes`, `booking_fee` (0 por defecto); se borran `price_per_bedroom` y `price_per_bathroom`; `price_from` se vacía porque significaba otra cosa (1 dormitorio + 1 baño). `price_extras` pierde `price`. `bookings` + `booking_fee`.
- `PriceEstimator` es la fórmula única: precio del mínimo + minutos de más × tarifa/60, descuento por recurrencia sobre eso, centavos exactos (redondeo al centavo). También da la tabla `minutos|frecuencia`, las opciones de horas (mínimo a 10 h, de a 30 min) y el texto de tarifa ("$40 per hour · 2-hour minimum · $25 booking fee on your first visit").
- `BookingQuote::for(…, $minutes)`: horas elegidas (o sugeridas) + minutos de los extras, redondeadas a 15, cobradas a la tarifa, más la fee. `suggestedMinutes()` usa las duraciones del servicio redondeadas a 30, nunca menos que el mínimo; sin duraciones, el mínimo. `minutesRules()` valida: múltiplo de 30, ≥ mínimo, ≤ 600.
- La fee va en cada reserva nueva. La serie guarda `price_estimate − booking_fee` y sus visitas no llevan fee. "Change from this visit" respeta la fee de la primera visita.

**Superficie**
- Asistente `/book`: selector de horas en el paso 2 (con la sugerencia y "Use our suggestion"), "Price" con "Includes the $25 booking fee", extras con "+30 min". El precio sale de una tabla que trae la página (en `ContentCache`): cambiar horas, habitaciones o extras lo actualiza al instante. `/book/availability` solo se pide al elegir el día, y de nuevo solo si cambia la duración o el mes. Devuelve solo `first`, `last` y `days`: el precio ya viene con la página (el endpoint del admin sí trae precio, fee y sugerencia, porque su formulario los muestra).
- `/prices`: estimador por servicio, horas (slider) y frecuencia, con el texto de tarifa. Tarjetas "From $X" = precio más bajo del mínimo, sin fee. Se reescribieron los textos por defecto de Prices (sin dormitorios), la nota del paso de revisión de Book y la nota de las tarjetas de Services.
- Admin: formulario de servicio (tarifa, mínimo, precio del mínimo, fee; duraciones como "suggested time"; reservable exige tarifa). Prices: tabla de tarifas y extras en minutos (de a 15). Reserva nueva con selector de horas; el precio escrito a mano incluye la fee. En la ficha, botón **Hours** para cambiar las horas de una reserva: recalcula precio y fin, con control de choques. Las sugerencias de la serie descuentan la fee.
- Portal `/crew`: "To collect" (precio final o precio reservado). Gestión del cliente y emails: "Price", con la fee indicada.
- Defectos: `cancel_cutoff_hours` 24, `horizon_days` 30, términos del cliente (`Settings::DEFAULT_BOOKING_TERMS`, editables; vaciarlos vuelve al texto del cliente).
- Semilla: los 4 servicios reservables con sus tarifas.
- Feriados: `database/data/sa-public-holidays.php` y `php artisan bookings:load-holidays`. Es idempotente: salta los días ya cerrados y los pasados, y marca "Needs attention" en las reservas que caen en un feriado nuevo. `ContentSeeder` lo llama si todavía no hay ausencias de todo el negocio.

**Desvíos y decisiones**
- Se quitaron el código y los datos del modelo por dormitorios: columnas, casts, props, tipos y textos. `priceIsFinal` sale de la página de gestión del cliente; `cancelCutoffHours` sale del asistente, porque los términos ya no son nulos.
- Extras en pasos de 15 min. Un extra viejo con otros minutos se redondea hacia arriba al planificar y cobrar.
- "Every 4 weeks" no tiene descuento propio.
- `config/auth.php`: Pint lo reformateó (`use App\Models\User`) para que `pint --test` diera verde. Ya fallaba antes de este cambio.
- Base local: migrada, con las tarifas cargadas, `prices.public` encendido para QA y 17 feriados.

**Para el dueño**
- Revisar los feriados contra SafeWork SA y agregar 2028 en diciembre de 2027 (después, correr el comando).
- Cargar los extras con su tiempo y, si quiere, las duraciones de cada servicio para que la sugerencia de horas sea más fina. Hoy sugiere el mínimo.
- En producción, después de migrar, cargar las tarifas desde el admin (la semilla solo corre con la tabla vacía) y encender los precios en Prices.

## 6. Limpiadores solos e invitaciones (2026-11-04)

**Hecho.** Tests: 407 en verde (10 nuevos en `CleanerAccountsTest`). Pint, tsc, ESLint (archivos tocados), Prettier y `build:ssr` en verde. Sin QA en el navegador.

**Por qué:** la mayoría de los limpiadores trabaja solo, y el admin solo dejaba crear equipos con limpiadores adentro. Además, la invitación vencía a los 60 minutos y en producción el mail todavía va al log.

**Modelo**
- Migración `2026_11_04_000001_add_solo_cleaners_and_activation`: `crews.solo` (falso por defecto; los equipos existentes siguen igual) y `users.activated_at` (nulo).
- `activated_at` se marca la primera vez que un limpiador elige su contraseña (`PasswordReset`) o inicia sesión (`Login`), en el listener `MarkCleanerActive`. Solo para limpiadores.

**Admin (`/admin/crews`, mismas rutas)**
- La sección pasa a llamarse **Cleaners & hours** (título, menú, migas y los enlaces de Online booking y del calendario).
- Botón principal **Add cleaner**: nombre, email opcional, color y horario. Crea el crew `solo` con el nombre de la persona y, si hay email, su cuenta y la invitación, en una sola transacción. La invitación sale después del commit. **Add team** queda como antes.
- Es el mismo diálogo para los dos casos (con email en vez de "Who's in it"), así que el editor de horas no se duplica. "Taking bookings" se muestra al editar.
- La tarjeta de un limpiador solo muestra a la persona: nombre, horario, reservas y el bloque "Jobs app" (email, **Invited**/**Active** y acciones). Si no tiene cuenta, hay un botón para agregar su email.
- Al renombrar a un limpiador solo también se renombra su cuenta. Si se agrega un email después, se crea la cuenta y se lo invita. El email de una cuenta existente no se edita: hay que quitar el acceso y volver a agregarlo.
- Al borrarlo se mantiene la regla de siempre: con reservas futuras no se puede (se sugiere pausar). Si no, se cierra su cuenta.
- Las cuentas se crean en `App\Support\CleanerAccounts::findOrCreate`, que también usa "Add a cleaner" en los equipos. Un email de staff se rechaza.

**Invitaciones**
- `CleanerInvitation` ya no lleva un token de 60 minutos. Lleva un enlace firmado de 7 días, `GET /welcome/{user}` (`crew.welcome`, guest, `throttle:6,1`), con una huella HMAC de la contraseña actual (`check`). Cuando el limpiador elige su contraseña, la huella cambia y el enlace deja de servir.
- Si el enlace es válido, se crea un token nuevo y redirige a `password.reset`. Si venció, ya se usó, fue alterado o no es de un limpiador, va a `/login` con un mensaje amable en `status`.
- **Copy invite link** (ícono de enlace, solo para "Invited"): `GET /admin/crews/{crew}/cleaners/{user}/link` (`admin.crews.cleaners.link`, solo dueño, `throttle:20,1`) devuelve un enlace nuevo de 7 días. Se pide al hacer clic, no al cargar la página. Se copia al portapapeles con confirmación (toast). Si el navegador no deja copiar, se muestra el enlace para copiarlo a mano. "Email a new link" sigue igual.

**Desvíos y decisiones**
- No hay rutas nuevas para guardar limpiadores: `CrewController` y `CrewRequest` aceptan `solo` (al crear; al editar lo da el crew). En un solo, `members` no se valida y `email` sí.
- "Add a cleaner" de equipo devuelve 404 en un crew solo.
- Un email de un limpiador que ya existe (en otro equipo) se vincula sin invitar, igual que en equipos.
- Se agregó `welcome` a `ReservedSlugs`.
- `DemoSeeder`: el limpiador demo ahora es un limpiador solo, "Demo Cleaner" (sin la constante `TEAM`). Una base que ya tenga el "Demo team" lo conserva. Si se vuelve a correr el seeder, se crea además "Demo Cleaner".
- Los limpiadores existentes figuran como "Invited" hasta su próximo inicio de sesión (no hay forma fiable de saber quién ya entró).
- Base local migrada.

## 7. Notas para el limpiador, checklist y series reiniciables (2026-11-04)

- **Notas compartidas:** `notes.for_crew`. En la ficha de una reserva, la casilla "The cleaner sees this" viene marcada; desmarcada, la nota queda solo para la oficina. Al crear una reserva hay un campo "Note for the cleaner". Las notas del limpiador también se comparten, así que "My jobs" muestra la conversación del trabajo y la oficina ve todo marcado.
- **Checklist propia:** `services.checklist`, editable en el servicio ("Cleaner checklist"). Antes "My jobs" mostraba los textos "Ideal for" de la web. La migración carga listas iniciales por slug, las mismas de la semilla.
- **Series:** una serie terminada se puede reiniciar ("Restart regular clean"). Vuelve a planificar desde hoy, incluidas las visitas que el fin canceló. Las visitas saltadas a mano siguen saltadas.
- **"My jobs":** el nombre del equipo se muestra solo para equipos de verdad (no para un limpiador solo) y, en cada trabajo, solo si el limpiador está en más de un equipo.
- Completar una reserva sigue siendo tarea del dueño ("Mark as completed", con precio final): "Finish" del limpiador solo registra la hora.

## 8. Calendario y detalle para el limpiador (2026-11-04)

**Hecho.** Tests: 414 en verde (5 nuevos en `CrewCalendarTest`). Pint, tsc, ESLint (archivos tocados), Prettier y `build:ssr` en verde. Render SSR de las dos páginas comprobado; sin QA en el navegador.

- **"My jobs" con dos vistas:** selector **Upcoming | Calendar** (Upcoming por defecto, igual que antes). La vista y el mes van en la URL (`/crew?view=calendar&month=2026-11`), así que volver atrás o recargar los mantiene.
- **Calendario:** mes con semanas de lunes a domingo, flechas de mes, hoy marcado y un punto por trabajo (hasta tres) en cada día. Al tocar un día se listan sus trabajos: horario, cliente, suburbio, servicio, "Not confirmed yet" y Started/Finished. Cada fila abre el trabajo. Día elegido al entrar: hoy si está en el mes, si no el primer día con trabajos.
- **Rango:** desde el mes pasado hasta tres meses adelante (las series se planifican ~8 semanas). El servidor corrige un `month` fuera de rango o inválido.
- **Datos:** `calendar` es un prop opcional de `crew.index`. Solo se envía cuando se muestra el calendario, y cambiar de mes recarga solo `view` y `calendar` (`only`). Las filas son breves y sin nada privado (ni dirección completa, ni acceso, teléfono o notas del cliente), ni siquiera el mismo día. Es una sola consulta con eager loads. Volver a Upcoming no hace pedido.
- **Detalle:** `GET /crew/jobs/{booking}` (`crew.job`, página `crew/job`). Es la misma tarjeta que en la lista: `JobCard` pasó a `components/crew/job-card.tsx`, y el encabezado con "Sign out" a `components/crew/shell.tsx`. En la lista, el nombre del cliente abre el detalle. "Back" vuelve al calendario en ese mismo día si se llegó desde ahí (`?from=calendar` → `?view=calendar&month=…&day=…`); si no, vuelve a la lista.
- **Permisos:** 404 si el trabajo es de otro equipo, si está cancelado o rechazado, o si cae fuera del rango. Start/Finish siguen siendo solo del día. La regla de privacidad no cambia: acceso, teléfono y notas del cliente solo el día del trabajo, tampoco en los días pasados.
- **Trabajos pasados:** se ven sin acciones (sin Start/Finish) y muestran a qué hora empezó y terminó. La nota para la oficina sigue disponible, como ya permitía la ruta.

**Decisiones**
- El calendario y el detalle muestran trabajos pending, confirmed y **completed**, así el limpiador ve su historial aunque el dueño ya los haya marcado como completados. La lista Upcoming sigue mostrando solo los que tienen el horario reservado.
- Sin carga diferida (lazy) del calendario: el chunk de `crew/index` pesa ~8 KB. Las utilidades de mes (`weeks`, `shiftMonth`, `monthName`) se exportan desde `calendar-picker.tsx` en vez de duplicarlas.
