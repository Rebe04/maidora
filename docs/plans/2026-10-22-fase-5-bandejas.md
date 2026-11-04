# Fase 5 — Bandejas y configuración de formularios · Plan de implementación

> **Para agentes:** ejecutar inline, tarea por tarea, con un revisor subagente al cerrar cada tarea (mismo modo que las fases 3 y 4).

**Fecha:** 2026-10-22 · **Roadmap:** `docs/plans/2026-10-20-maidora-v2-plan.md` §7.1–7.2 (Dashboard y bandejas), §7.4 (`quote_requests`, `job_applications`, `contact_messages`, `notes`), §7.5, §8.5 y §9 (Fase 5)
**Stack:** Laravel 12 + Inertia 2 (SSR) + React 19 + Tailwind v4 + Motion 13 + dnd-kit

**Objetivo:** el dueño gestiona desde el panel, incluso desde el celular, todo lo que llega por los formularios:
- cotizaciones con estados, tablero kanban, valor estimado, asignación, notas y CSV;
- mensajes de contacto;
- postulaciones con su CV.

Configura además a quién llegan los avisos, si el cliente recibe una confirmación y las opciones del formulario de cotización. Los emails salen con la marca, y el dashboard muestra métricas reales.

**Criterio de aceptación (roadmap):** el dueño gestiona un lead de punta a punta desde el celular.

## Estado (2026-10-22)
**Hecha: tareas 1–7. Cada tarea la revisó un subagente; las correcciones se re-verificaron y una revisión final de toda la fase aprobó sin hallazgos graves.**
- Suite: 278 tests verdes. `tsc`, ESLint y Prettier limpios. Pint limpio en `app`, `routes`, `tests` y `database`.
- `build:ssr` OK.
- Navegador: las nueve pantallas nuevas sin desborde a 375 px, y revisión a 1440 px.
- Criterio de aceptación verificado a 375 px: abrir un lead, llamar, cambiar el estado, anotar y poner valor y responsable.
- Tablero arrastrable probado con mouse.
- Formulario público con un servicio real enviado sobre MySQL; el worker mandó el aviso y la confirmación.

**Corrección crítica previa a la fase:**
- `quote_requests.service` era `varchar(20)` y los slugs reales tienen 23–34 caracteres. En MySQL, toda cotización con un servicio concreto fallaba con 500 y se perdía; solo pasaba "Not sure yet".
- Los tests no lo detectaban porque SQLite no impone el largo de las columnas.
- La migración `2026_10_23_000002` la amplía a 80 (el mismo límite que el slug en el admin).

**Desvíos y decisiones tomadas durante la ejecución:**
- **Mensaje de agradecimiento:**
  - El ajuste "thank-you message" de Forms se quitó: el sitio no mostraba ese texto.
  - El agradecimiento de la cotización pasó a Pages (Home → Quote form: `success_title` / `success_body`), igual que Contact y Careers.
  - Forms enlaza a Pages.
- **Tablero:** el teclado y los lectores de pantalla usan el selector de estado de cada tarjeta, no el sensor de teclado de dnd-kit.
  - El agarre es solo para mouse y dedo, de 36×36 px.
  - Al arrastrar se ve una copia flotante (`DragOverlay`) y el snap se apaga.
  - El movimiento se revierte ante cualquier fallo, no solo ante errores de validación.
- **Confirmaciones al visitante:** la dirección la escribe el visitante y podría ser de un tercero, así que:
  - no repiten texto libre: solo servicio, dormitorios, baños, frecuencia, fecha, tema, disponibilidad y "CV adjunto";
  - el saludo usa el nombre solo si parece un nombre;
  - salen como máximo 3 por dirección cada 24 h (`ConfirmationLimiter`).
- **`status_changed_at`** se fija también al crear la cotización, y la migración rellena las filas existentes con `updated_at`.
- **Fecha mínima:** la calcula el servidor en hora de Adelaide (`quoteForm.minDate`), así el selector nunca permite un día que el servidor rechaza.
- **Retención:** al bajar el plazo, Forms dice cuántas postulaciones se borrarán en la próxima limpieza diaria.
- **CSV:**
  - Los teléfonos `+61…` no llevan el apóstrofo anti-fórmulas.
  - `fputcsv` usa `escape: ''` (RFC 4180, sin aviso de PHP 8.4).
- **Búsqueda:** usa `ESCAPE '!'` explícito, así funciona igual en MySQL y en SQLite.
- **Panel:** `min-w-0` en el contenedor del admin y `grid-cols-1` en las grillas, para que el contenido ancho no ensanche la página.
- **Dashboard:** el spam no cuenta en "este mes" ni en el gráfico, igual que en el embudo.

**Requisitos de deploy (se suman a los de la Fase 3):**
- `APP_URL` con el dominio y el esquema reales: los botones "Open in Maidora admin" y el enlace firmado del CV se arman en el worker de la cola.
- `APP_TIMEZONE=Australia/Adelaide`: "este mes", el gráfico y la fecha mínima dependen de él.
- Worker de cola: avisos y confirmaciones se encolan.
- Cron de `schedule:run`: la poda de postulaciones.
- Proveedor de email con SPF/DKIM antes de activar las confirmaciones en producción.

**Datos de prueba en la base local:** 9 cotizaciones, 3 mensajes y 2 postulaciones (emails `@example.com`, una con un CV de prueba). Se borran desde las bandejas.

**Pendientes conocidos (menores):**
- Renombrar el slug de un servicio deja las cotizaciones viejas con el slug anterior: muestran el slug en crudo y el filtro por servicio no las encuentra.
- `config/auth.php` (del starter kit) no pasa Pint; no se tocó.

## Restricciones globales
Las mismas de las fases 3 y 4:
- línea gráfica del admin (tokens, `font-display`, píldoras, `motion`);
- textos del admin en inglés (D6);
- tests y linters verdes;
- `build:ssr`;
- revisión a 375/768/1440.

Además:
- **Datos personales:** las bandejas son solo para el equipo (`access-admin`). Borrar requiere `delete-content` (owner), y la configuración de formularios requiere `manage-settings` (owner).
- **Texto del visitante:** nunca se interpreta como HTML. `source_url` solo se enlaza si es `http(s)`.
- **CSV:** las celdas que empiezan con `= + - @` (o tab/CR) se prefijan con `'` para evitar inyección de fórmulas.

## Decisiones técnicas
- **Datos:**
  - `quote_requests` suma estos campos:
    - `estimated_value`: centavos, nullable;
    - `assigned_to`: FK a `users`, `nullOnDelete`;
    - `utm`: json nullable, con los `utm_*` de la URL de origen;
    - `status_changed_at`.
  - `booking_id` queda para la Fase 7 (YAGNI).
  - `notes` es polimórfica: `notable_type/id`, `user_id` (`nullOnDelete`), `body`.
  - Alias del morph map: `quote`, `message` y `application`. Se usa `morphMap` y no `enforceMorphMap`, para no tocar los tipos que ya guarda Media Library.
- **Estados como enums con `label()`:**
  - `QuoteStatus` (ya existe): New → Contacted → Quoted → Won / Lost / Spam.
  - `MessageStatus`: New / Replied / Archived.
  - `ApplicationStatus`: New → Reviewing → Interview → Hired / Declined.
- **Notas:** trait `HasNotes`. Borrar el registro borra sus notas, y eso incluye la poda automática de postulaciones.
- **Rutas del admin:**
  - `admin/quotes`, `admin/messages` y `admin/applications`, cada una con `index`, `show`, `update` (PATCH), `destroy` (`delete-content`) y `export` (CSV con los filtros activos);
  - las notas, en `admin/{type}/{id}/notes` (POST) y `admin/notes/{note}` (DELETE: el autor o el owner).
- **Tablero de cotizaciones:**
  - columnas New, Contacted, Quoted, Won y Lost. Spam no tiene columna, pero se ve en la lista.
  - Cada columna trae las 50 más recientes.
  - Se mueve una tarjeta arrastrándola (dnd-kit, con teclado) o con el selector de estado de la tarjeta.
  - Lista o tablero se recuerda por visitante (`localStorage`). En pantallas chicas la lista es la vista por defecto, y el tablero se desplaza en horizontal con snap.
- **Contadores en la navegación:** la prop compartida `inbox` (lazy, solo para el equipo) trae los "New" de cada bandeja, para los badges del menú y el dashboard.
- **Configuración de formularios** (`/admin/forms`, solo el owner), en `Settings` con el prefijo `forms.`:
  - **Destinatarios por formulario:** cotizaciones, mensajes y postulaciones, hasta 5 emails cada uno. Si están vacíos se usa `business.notification_email`.
  - **Confirmación al cliente**, por formulario (activada por defecto).
  - **Cotización:**
    - mostrar u ocultar "Preferred date" y "Priorities";
    - teléfono obligatorio u opcional;
    - días mínimos de anticipación de la fecha (0–14);
    - mensaje de éxito.
  - **Contacto y postulaciones:** mensaje de éxito.
  - **Retención de postulaciones:** 6, 12 o 24 meses. La poda la lee de aquí, y el admin avisa que hay que actualizar el texto de Careers y Privacy si cambia.
  - Las opciones del formulario llegan al sitio por `PublicPages::site()`, que no se cachea, como `quoteForm`. La validación del servidor usa las mismas opciones.
- **Emails con la marca:**
  - Layout HTML con tablas y estilos en línea: teal, destello y tarjeta en lino. Cada email tiene además su versión de texto.
  - **Al equipo:** un botón "Open in Maidora admin" lleva directo al registro, y el `replyTo` es el cliente.
  - **Al cliente:** "We've received your request" con el resumen de lo enviado, qué sigue y el contacto del negocio (`replyTo` el negocio).
  - Todos los mailables con `$deleteWhenMissingModels = true`: si se borra el registro antes de enviar, el job se descarta sin fallar (pendiente conocido de la Fase 3).
- **Dashboard:**
  - "New" de las tres bandejas y cotizaciones del mes;
  - gráfico de 30 días hecho en SVG (sin dependencias);
  - embudo por estado y valor ganado del mes (suma de `estimated_value` de las cotizaciones Won del mes);
  - actividad reciente de las tres bandejas y accesos rápidos.

## Tareas

### Tarea 1 — Datos, estados y notas
- Migración: los campos nuevos de `quote_requests` y la tabla `notes`.
- Enums `MessageStatus` y `ApplicationStatus`, y `label()` en `QuoteStatus`.
- Modelo `Note`, trait `HasNotes`, morph map y casts de estado en los tres modelos.
- `QuoteRequestController` guarda los `utm_*` del referer.
- `status_changed_at` se actualiza al cambiar el estado.
- Factories de `ContactMessage` y `JobApplication`.
- **Tests:** los casts; borrar el registro borra sus notas; la poda borra las notas; los UTM del referer.

### Tarea 2 — Bandejas: backend
- Controladores `Admin\QuoteInboxController`, `MessageInboxController`, `ApplicationInboxController` y `NoteController`.
- Requests de update con estados válidos, valor ≥ 0 y asignación solo a usuarios del equipo.
- Búsqueda con LIKE escapado.
- Exportación CSV en streaming con protección contra inyección de fórmulas.
- La prop compartida `inbox`.
- La ficha de una postulación trae un enlace firmado al CV que vale 30 minutos (reusa `admin.applications.cv`).
- **Tests:**
  - permisos: invitado, sin rol, editor sin borrar, owner;
  - filtros y búsqueda;
  - update de estado, valor y asignación;
  - notas: crear, y borrar solo el autor o el owner;
  - CSV: columnas, filtros e inyección;
  - borrar una postulación borra el CV.

### Tarea 3 — Bandejas: frontend
- Componentes en `components/admin/inbox/`:
  - badge y selector de estado;
  - barra de filtros (pestañas con contadores, búsqueda, exportar);
  - acciones de contacto (llamar, SMS, email, copiar);
  - panel de notas;
  - lista de detalles.
- `admin/quotes/index.tsx`, con lista y tablero, y `admin/quotes/show.tsx`.
- `admin/messages/{index,show}.tsx` y `admin/applications/{index,show}.tsx`. La ficha de postulación muestra la grilla de disponibilidad, el CV y cuándo se borra.
- Navegación: grupo "Inbox" con badges, y entradas en la paleta de comandos.
- **Revisión:** en el navegador a 375 y 1440 px, el flujo completo de un lead en el celular: abrir, llamar, cambiar estado, anotar y poner valor.

### Tarea 4 — Configuración de formularios
- `Settings::forms()` con sus valores por defecto.
- `Admin\FormSettingsController` y `admin/forms.tsx`.
- Los destinatarios y la retención se aplican en los tres controladores públicos y en `JobApplication::prunable()`.
- Las opciones de la cotización llegan a `QuoteSection` (oculta campos, marca el teléfono obligatorio, fija la fecha mínima) y a `StoreQuoteRequest`.
- Los mensajes de éxito en los tres formularios.
- **Tests:**
  - solo el owner;
  - validación de emails;
  - destinatarios por formulario con su fallback;
  - teléfono obligatorio;
  - anticipación mínima;
  - campos ocultos ignorados;
  - poda con 6 meses.

### Tarea 5 — Emails con la marca
- Layout `mail/layouts/brand.blade.php` y versiones HTML de los tres avisos al equipo, con el enlace al admin.
- Mailables de confirmación al cliente: `QuoteReceivedConfirmation`, `MessageReceivedConfirmation` y `ApplicationReceivedConfirmation`, en cola y según la configuración.
- `deleteWhenMissingModels` en todos.
- **Tests:**
  - cada formulario encola el aviso y, si está activada, la confirmación;
  - el HTML escapa el texto del cliente;
  - el enlace al admin;
  - un job con el modelo borrado no falla.

### Tarea 6 — Dashboard
- `AdminDashboardController` con las métricas, la serie de 30 días en la zona horaria de Adelaide y la actividad reciente.
- Rediseño de `admin/dashboard.tsx`: tarjetas con contadores, gráfico SVG accesible (con tabla para lectores de pantalla), embudo, actividad y accesos rápidos.
- **Tests:** los contadores, la serie (días sin datos en 0) y que el valor ganado sume solo las cotizaciones Won del mes.

### Tarea 7 — Auditoría y cierre
- `build:ssr`.
- Recorrido completo en el navegador a 375/768/1440: un lead de punta a punta en el celular, un mensaje, una postulación con CV y la configuración de formularios.
- Teclado en el tablero.
- Revisor final de toda la fase.
- Actualizar este plan (§Estado), el roadmap y la memoria.
