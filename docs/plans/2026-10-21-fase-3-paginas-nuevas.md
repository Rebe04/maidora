# Fase 3 — Páginas nuevas · Plan de implementación

> **Para agentes:** ejecutar con `superpowers:executing-plans` (inline), tarea por tarea, con un revisor subagente al cerrar cada tarea.

**Fecha:** 2026-10-21 · **Roadmap:** `docs/plans/2026-10-20-maidora-v2-plan.md` §5 (E10, E18), §6, §7, §8.5 y §9 (Fase 3)
**Stack:** Laravel 12 + Inertia 2 (SSR) + React 19 + Tailwind v4 + Motion 13 + Lenis · **Modo:** ejecución inline, revisor subagente al cierre de cada tarea.

**Objetivo:** publicar Services, Prices (con estimador), About, Careers, Contact y Privacy, además de las páginas 404/500 y la navegación nueva. Cada página se edita desde Pages, y los formularios de Careers y Contact guardan en la base de datos y notifican por email.

**Arquitectura:**
- **Pages pasa a ser genérico.** Una clase de esquema por página (`PageSchema`) y un registro (`PageSchemas`) reemplazan al código atado a la home. El editor del admin, la vista previa y el repositorio funcionan para cualquier clave registrada.
- **Contenido largo:** Privacy usa texto enriquecido (Tiptap en el admin, JSON saneado en el servidor, render propio en React, sin `dangerouslySetInnerHTML`).
- **Precios:** viven en los servicios (desde + incrementos), con extras en su propia tabla y ajustes globales. El servidor precalcula la tabla del estimador, así que la fórmula existe en un solo lugar.

**Criterio de aceptación (roadmap):** todas las páginas están publicadas con contenido real o marcado como pendiente, y los formularios guardan en la base de datos y notifican.

## Estado (2026-10-21)
**Hecha: tareas 1–11, cada una revisada por un subagente con las correcciones re-verificadas.** Suite: 202 tests verdes; `tsc`, ESLint, Prettier y Pint limpios. Lighthouse móvil/escritorio A11y/BP/SEO = 100 en home, Services, Prices, About, Careers, Contact y Privacy. Revisión visual a 375/768/1440 px.

**Desvíos y decisiones tomadas durante la ejecución:**
- **CV opcional en Careers:** muchos postulantes a limpieza no tienen CV. El nombre de descarga conserva el nombre original del archivo, pero la extensión sale del contenido validado (`cv.pdf.exe` no pasa).
- **Retención real de postulaciones:** `JobApplication` es `Prunable` (12 meses, `RETENTION_MONTHS`) con `model:prune` diario en `routes/console.php`, y borrar una postulación borra su CV. Así el aviso de recolección por defecto es cierto. **Producción necesita el cron de `schedule:run`.**
- **Formularios públicos:**
  - `SingleLineInput` (Contact, Careers y Quote) convierte los saltos de línea de los campos de una línea en espacios antes de validar, para que no se inyecten líneas en los emails.
  - Los emails de texto plano imprimen los valores sin escapar (`{!! !!}`), porque escapados mostraban `&amp;` y `&#039;`. Si algún día se agrega una parte HTML, esa parte vuelve a usar `{{ }}`.
- **Contact:**
  - Si el dueño cambia los motivos mientras un visitante tiene la página abierta, el formulario recarga la lista sin perder lo escrito.
  - En la vista previa del admin, el formulario no envía.
- **Errores:**
  - `App\Http\ErrorPage` renderiza `error` para 403/404/500/503 (404 siempre; el resto sin debug). El admin conserva los errores de Laravel.
  - 419 vuelve atrás con 303 y un aviso; el sitio lo muestra en `SiteNotice`, bajo el header.
  - Un `Route::any(...)->fallback()` hace que las URL desconocidas pasen por el middleware web, así que la página de error conserva la versión de assets y las props compartidas.
- **Navegación:**
  - `site-nav.ts` es la fuente única de enlaces.
  - El submenú About se renderiza dentro de su `<li>`, con orden de Tab natural.
  - `SiteLayout` recibe `quoteOnPage`. `FinalCta` acepta `quoteHref`, y su botón secundario va a `/services`.

**Pendiente del cliente (marcado en Pages como "Waiting for your content"):** precios reales y si incluyen GST; historia, valores y fotos (About); horario (Contact); requisitos reales y plazo de retención de CVs (Careers); revisión legal de Privacy.

**Para el deploy:** `APP_URL` correcto (los enlaces firmados del CV se generan con él), worker de colas (los emails van en cola) y cron de `schedule:run`.

**Fuera de esta fase (con motivo):**
- **Cloudflare Turnstile:** necesita las llaves del cliente. Por ahora quedan honeypot + throttle; se suma en la Fase 6.
- **Emails de confirmación al visitante y bandejas del admin:** son de la Fase 5. Aquí solo se avisa al dueño, igual que con las cotizaciones.
- **Blog en el menú:** es de la Fase 4.

## Restricciones globales
- **Línea gráfica:** se mantienen los tokens de `app.css`, Newsreader + Figtree, el destello y las primitivas de `motion.tsx` (`EASE_OUT`, `SPRING`, `Reveal`, `WipeReveal`, `ParallaxMedia`, `SiteImage` con `frame`). Nada de colores ni fuentes nuevas.
- **Movimiento:**
  - Cada efecto tiene versión para móvil y para `prefers-reduced-motion`.
  - Máximo una sección fijada por página; nunca se secuestra el scroll.
  - Las entradas del hero de cada página nueva usan las clases CSS `.rise-in` / `RiseWords` (no Motion), para que el texto sea visible antes de hidratar con SSR.
- **SSR:** nada lee `window`/`document` durante el render. Los hooks dependientes del navegador devuelven el valor del servidor en el primer render.
- **Contenido:**
  - Todo texto o foto nueva es editable desde Pages.
  - Las fotos se guardan como ids de `Asset`.
  - Si falta una foto, la sección se ve bien sin ella.
  - El texto provisorio va en inglés australiano y se marca como pendiente en el admin.
- **Idiomas:** admin en inglés (D6), sitio público en inglés australiano.
- **Formularios públicos:**
  - Honeypot `website` (`prohibited`) y `throttle`.
  - Se guardan antes de notificar, y el email va en cola (un fallo de email nunca pierde un envío).
- **Datos personales:**
  - Los CV van en el disco privado `local` (`storage/app/private`).
  - Solo se descargan con sesión de admin y URL firmada.
- **Calidad:**
  - Tests verdes; `tsc`, ESLint y Prettier limpios; Pint en los PHP tocados.
  - `npm run build:ssr` OK, y el proceso SSR se reinicia antes de revisar en el navegador.
  - Revisión visual a 375 / 768 / 1440 px por página nueva.

## Decisiones de diseño
- **Navegación (§6.1):**
  - **Header:** `Services ▾` (mega-menú actual; el panel enlaza a `/services`), `Prices`, `About ▾` (About Us, Careers, Contact) y **[Get a Quote]**.
  - **Blog:** se agrega en la Fase 4, cuando exista.
  - **Footer:** columnas Services, Company (About, Careers, Contact, Prices, Privacy) y Explore (los anclajes de la home: Why Maidora, How It Works, Service Areas, FAQs).
  - **CTA "Get a Quote":** va a `#quote` en las páginas que tienen el formulario (home, servicio, Services y Prices) y a `/#quote` en las demás.
- **Services (`/services`):**
  - Hero editorial con foto opcional.
  - Una tarjeta grande por servicio, alternando foto izquierda/derecha: foto, número, etiqueta, título, resumen, 3 highlights, "From $X" si los precios son públicos, y enlace al servicio.
  - Tarjeta "Not sure which service?".
  - Formulario de cotización y CTA final compartido.
- **Prices (`/prices`):**
  - Hero.
  - **Estimador (E10):** pestañas por servicio, dormitorios, baños y, si el servicio lo pide, frecuencia. Muestra "From $X" con número animado por resorte (estático con movimiento reducido) y un CTA "Get my exact quote" que carga esas elecciones en el formulario de cotización.
  - Tabla "from" por servicio, extras, "What affects the price", aclaración ("the final price is confirmed in your quote"), FAQs de precios, cotización y CTA final.
  - **Con los precios ocultos (por defecto, hasta que el dueño cargue valores reales):** desaparecen el estimador, los montos y la tabla. Quedan los factores, los extras sin monto y un CTA de cotización.
- **About (`/about`):**
  - Hero con foto, historia (párrafos + foto) y valores (3–4, con icono de un set fijo).
  - "How we work" (pasos breves) y marquesina de fotos (E18: banda en movimiento lento que se pausa al pasar el mouse o con foco; estática con scroll horizontal en movimiento reducido).
  - Zonas (regiones y enlace al comprobador de la home) y dos tarjetas a Careers y Contact.
- **Careers (`/careers`):**
  - Hero, "Why work with Maidora" (tarjetas) y requisitos (lista).
  - Formulario en 4 pasos visuales dentro de un mismo `<form>`: datos, disponibilidad (grilla días × mañana/tarde), experiencia y requisitos, y CV con aviso de recolección.
  - Estado de agradecimiento.
- **Contact (`/contact`):**
  - Hero.
  - Formulario: nombre, email, teléfono, motivo (lista editable) y mensaje.
  - Columna con datos de contacto (Settings), zona de servicio y tarjeta "Looking for a quote?" que lleva a `/#quote`.
  - Estado de agradecimiento.
- **Privacy (`/privacy-policy`):** título, "Last updated" automático (fecha de publicación de la página) y cuerpo enriquecido con tipografía editorial (`prose` propia, sin plugin).
- **404/500:** página con la marca: "This page has been tidied away" (404) / "Something went wrong on our side" (500), destello animado y enlaces a home, services y quote. El texto vive en el código, no en el CMS.

## Decisiones técnicas
- **Esquemas de página:**
  - `App\Content\PageSchema` (abstracta) define `KEY`, `TITLE`, `SEO_DEFAULTS`, `HIDEABLE`, `PENDING` (notas para el dueño), `defaults()` y `rules(bool $draft)`.
  - La base aporta `hydrate()`, `assetIds()` y `withoutMissingImages()`, movidos tal cual desde `HomePage`, más el hook `afterHydrate(array): array` (la home lo usa para `guessRoom`).
  - El hidratador reconoce un tipo nuevo: un default `['type' => 'doc', …]` es texto enriquecido y pasa por `RichText::sanitize()`.
  - `App\Content\PageSchemas::for(string $key): class-string<PageSchema>` y `::keys()`. Las claves son `home`, `services`, `prices`, `about`, `careers`, `contact` y `privacy`.
- **Modelo y repositorio:**
  - `Page::forKey($key)` (firstOrCreate con los defaults del esquema) reemplaza a `Page::home()`.
  - `syncContentAssets()` y `restore()` usan el esquema de la página.
  - `PageRepository` pasa a `content($key)`, `draft($key)`, `seo($key)` e `images($key)` (cacheados por clave); `sharedBlocks()` no cambia.
- **Admin:**
  - `Admin\PageEditorController` con rutas `admin/pages/{key}` (`whereIn` de `PageSchemas::keys()`), nombres `admin.pages.{edit,preview,draft,discard,publish,seo,restore}`, más `admin/pages` (índice).
  - El editor genérico es `pages/admin/pages/edit.tsx`, sucesor de `home.tsx`, y elige su configuración de secciones desde `components/admin/page-fields/{key}.ts`.
  - La vista previa renderiza el componente público de esa clave con `preview: true`.
- **Texto enriquecido:**
  - `@tiptap/react`, `@tiptap/starter-kit` y `@tiptap/extension-link`, solo en el admin, cargados con `React.lazy`.
  - `App\Support\RichText`:
    - `sanitize()` admite solo estos nodos: doc, paragraph, heading 2/3, bulletList, orderedList, listItem, blockquote, hardBreak, horizontalRule y text.
    - Admite solo estas marcas: bold, italic y link con `href` http(s), mailto o tel.
    - `plainText()` sirve para contar caracteres y detectar vacío.
  - Regla `App\Rules\RichTextDocument(max, required)`.
  - En el sitio, `components/site/rich-text.tsx` renderiza el JSON recursivamente.
- **Precios:**
  - Columnas nuevas en `services` (centavos, nullable): `price_from` (1 dormitorio + 1 baño), `price_per_bedroom` y `price_per_bathroom`.
  - Ajustes: `prices.public` (bool, por defecto `false`), y `prices.weekly_discount` y `prices.fortnightly_discount` (enteros 0–50 %).
  - Tabla `price_extras` (name, description, price en centavos, unit, sort_order, is_published).
  - **Una sola fórmula:** `App\Content\PriceEstimator`. Toma el precio desde, suma (dormitorios − 1) × incremento y (baños − 1) × incremento, aplica el descuento de la frecuencia si el servicio la pide y redondea hacia arriba a dólares enteros. `5+` dormitorios cuenta como 5 y `4+` baños como 4.
  - `PriceRepository::public()` devuelve `{visible, discounts, services: {slug: {from, table: {"3|2|weekly": 245, …}}}, extras}`. Con los precios ocultos, `services` queda vacío y los extras salen sin monto. `from` es el precio más bajo del servicio, con el descuento semanal incluido.
  - **Permisos:** mostrar u ocultar precios y fijar los descuentos es solo para el dueño (son settings del negocio, §7.5). Los montos de cada servicio y los extras los edita también el editor.
  - El estimador solo busca en esa tabla, sin fórmula en JS.
  - Esto se desvía de la matriz servicio × dormitorios × baños × frecuencia de §7.4: con incrementos el dueño carga 3 números por servicio en vez de 60.
- **FAQs de precios:** columna `faqs.show_on_prices`, interruptor en el admin y `FaqRepository::forPrices()`.
- **Contact:**
  - Tabla `contact_messages` (name, email, phone, topic, message, status `new`, source_url).
  - Validación de `topic` contra la lista publicada de la página Contact.
  - Mail en cola `ContactMessageReceived` (texto plano, `replyTo` del remitente).
  - `throttle:5,1`.
- **Careers:**
  - Tabla `job_applications`:
    - Datos: name, email, phone, suburb, availability (json `{mon: ['am','pm'], …}`) y experience.
    - Requisitos: right_to_work, has_licence y has_car (bool), y police_check (`yes` | `no` | `willing`).
    - CV: cv_path y cv_name.
    - Seguimiento: status `new` y source_url.
  - CV: `file|mimes:pdf,doc,docx|max:5120`, guardado en `local` bajo `applications/` con nombre aleatorio.
  - Descarga: `GET admin/applications/{application}/cv` (auth + `access-admin` + `signed`). El mail `JobApplicationReceived` lleva una URL firmada válida 14 días.
  - `throttle:3,10`.
- **CTA de cotización:** `SiteLayout` recibe `quoteOnPage` y el header lo usa. `quote-events.ts` suma `prefillQuote({service, bedrooms, bathrooms, frequency})`, que el formulario escucha igual que `selectQuoteService`.
- **Props compartidas del sitio:** `PageController::site()` devuelve `{services, contact}` para no repetir en cada acción.
- **Errores:**
  - En `bootstrap/app.php`, `withExceptions()->respond()` renderiza Inertia `error` para 403/404/500/503. El 404 se muestra siempre; los otros, solo sin `app.debug`.
  - Las props del layout se obtienen con try/catch: si la base de datos está caída, el error se muestra igual.
- **SEO:** cada página pasa `meta` (title/description/og/schema `business`) como la home, y Prices suma `FAQPage` si hay FAQs. El sitemap queda para la Fase 6.

## Tareas

### Tarea 1 — Pages genérico (backend + editor)
- Crear `PageSchema` y `PageSchemas`. Pasar `HomePage` a heredar de `PageSchema` sin cambiar su contenido; `guessRoom` va en `afterHydrate`.
- `Page::forKey()`; usos de `Page::home()` en el seeder, los tests y los controladores; sync de assets y `restore()` por esquema.
- `PageRepository` por clave, ajustando `PageController` y la vista previa.
- `Admin\PageEditorController` y rutas por `{key}`, y borrar `HomePageController` y sus rutas.
- Índice `admin/pages`: tarjeta por página con estado (Published / Unpublished changes), última edición y la insignia "Waiting for client content" con las notas `PENDING`. Va a la navegación del admin como "Pages", en lugar de "Home page".
- `edit.tsx` genérico desde `home.tsx`: título, breadcrumbs, rutas con `{key}`, secciones desde `page-fields/index.ts` (`PAGE_SECTIONS[key]`) y vista previa por URL; `home-fields.ts` pasa a `page-fields/home.ts`.
- **Tests:**
  - `HomePageEditorTest` migrado a rutas por clave.
  - Una clave desconocida da 404.
  - El índice lista todas las claves.
  - `Page::forKey` crea con defaults.
  - Un esquema de prueba demuestra que `hydrate` funciona para cualquier clave.

### Tarea 2 — Texto enriquecido
- `RichText` (sanitize, plainText), `RichTextDocument` y soporte en `PageSchema::hydrate`.
- Campo `richtext` en el editor (`components/admin/rich-text-field.tsx`, Tiptap lazy) con barra: H2, H3, negrita, cursiva, listas, cita, enlace y deshacer/rehacer.
- `components/site/rich-text.tsx` y estilos `.rich-text` en `app.css` (escala tipográfica de la marca).
- **Tests:**
  - El saneado elimina nodos y marcas desconocidos, `javascript:` en enlaces y atributos extra.
  - `plainText` y el límite de caracteres.
  - La regla rechaza un documento vacío al publicar.

### Tarea 3 — Precios: datos y admin
- Migraciones (columnas de precio en `services`, `price_extras` y `faqs.show_on_prices`) y el modelo `PriceExtra`.
- `PriceEstimator` y `PriceRepository`; el caché se invalida al guardar servicios, extras o ajustes (`ContentCache`).
- **Admin "Prices" (`/admin/prices`):**
  - Interruptor "Show prices on the website", descuentos y lista ordenable de extras (crear, editar, borrar, publicar).
  - En el formulario de servicio, una sección "Pricing" (desde + incrementos, en dólares).
- Interruptor "Show on Prices page" en el admin de FAQs.
- **Tests:**
  - Fórmula: base, incrementos, `5+`/`4+`, descuentos solo con frecuencia y redondeo.
  - `forPublic()` devuelve null con los precios ocultos.
  - CRUD y permisos de extras (el editor gestiona; borrar exige `delete-content`).
  - Validación de los montos.

### Tarea 4 — Services index (`/services`)
- Esquema `ServicesPage` (hero con imagen, intro, help card y textos de las tarjetas), `page-fields/services.ts` y la página pública `services.tsx`.
- Ruta `GET services` antes del comodín; `meta` y prop `prices`.
- El mega-menú y la tarjeta de ayuda enlazan a `/services`.
- **Tests:** la página responde con servicios publicados en orden; sin `prices` cuando están ocultos; los borradores no se ven.

### Tarea 5 — Prices (`/prices`)
- Esquema `PricesPage`:
  - hero;
  - textos del estimador;
  - "What affects the price" (repeater título/texto);
  - aclaración;
  - textos de extras y FAQs;
  - modo oculto (texto alternativo).
- Página pública con `PriceEstimator` (componente cargado de forma diferida, §8.6), tabla, extras, FAQs (`forPrices`), cotización y CTA final.
- `prefillQuote` y escucha en `quote-section.tsx`.
- **Tests:**
  - Props con precios visibles u ocultos.
  - Valores de la tabla.
  - FAQs de precios.
  - Schema FAQPage.

### Tarea 6 — About (`/about`)
- Esquema `AboutPage`:
  - hero con foto;
  - historia (párrafos + foto);
  - valores (repeater título/texto/icono de `ABOUT_ICONS`);
  - how we work (pasos);
  - fotos de la marquesina (repeater de imágenes);
  - zonas;
  - tarjetas a Careers y Contact.
- Componente `PhotoMarquee` (E18) y la página pública. Va con `PENDING`: historia, valores y fotos del equipo.
- **Tests:** la página responde; las imágenes se resuelven; un icono desconocido cae al default.

### Tarea 7 — Contact (`/contact`)
- Migración y modelo `ContactMessage`, `StoreContactMessageRequest`, `ContactMessageController` y mail `ContactMessageReceived` (vista de texto).
- Esquema `ContactPage` (hero, intro, motivos, textos del formulario, aviso de privacidad y tarjeta de cotización) y la página pública con formulario (`useForm`, estado de agradecimiento).
- **Tests:**
  - Guarda y encola el mail.
  - Valida el motivo contra la lista publicada.
  - Honeypot.
  - Throttle.
  - Sin email de notificación configurado, guarda y no envía.

### Tarea 8 — Careers (`/careers`)
- Migración y modelo `JobApplication`, `StoreJobApplicationRequest`, `JobApplicationController` (guarda el CV en el disco privado) y mail `JobApplicationReceived` con URL firmada.
- Ruta de descarga del CV para el admin.
- Esquema `CareersPage` (hero, razones, requisitos, textos del formulario, aviso de recolección y agradecimiento) y la página pública con el formulario por pasos y la grilla de disponibilidad. Va con `PENDING`: requisitos reales y retención de CV.
- **Tests:**
  - Guarda con CV (`Storage::fake('local')`) y encola el mail.
  - Rechaza tipos y tamaños inválidos.
  - Valida la disponibilidad (días y franjas válidas).
  - Descarga: un invitado no puede, una URL sin firma no sirve y el admin con URL firmada recibe el archivo.

### Tarea 9 — Privacy (`/privacy-policy`)
- Esquema `PrivacyPage` (título, intro, cuerpo `richtext`) con una estructura base inspirada en las APP:
  - qué recolectamos;
  - para qué;
  - formularios y CV;
  - con quién se comparte;
  - retención;
  - acceso y corrección;
  - contacto;
  - quejas (OAIC).
- Va con `PENDING`: revisión legal del cliente.
- Página pública con "Last updated" desde `published_at`.
- **Tests:** la página responde; el cuerpo saneado llega como JSON; la fecha de actualización.

### Tarea 10 — Navegación, footer y errores
- `SITE_NAV` nuevo con submenú About (mismo patrón de teclado que Services: Tab entra, Escape vuelve al botón), menú móvil y footer en 3 columnas.
- `quoteOnPage` en `SiteLayout` y las páginas.
- Página `error.tsx` y `respond()` en `bootstrap/app.php`.
- **Tests:**
  - Un 404 renderiza el componente `error` con status.
  - Un 500 con `debug=false` renderiza `error`.
  - Las rutas reservadas no caen en el comodín.

### Tarea 11 — Auditoría y cierre
- `npm run build:ssr` y SSR, con nginx local como en la Fase 2.
- Lighthouse (A11y/BP/SEO) de cada página nueva y trace de rendimiento de Prices (estimador diferido).
- Revisión visual a 375/768/1440 px, movimiento reducido y teclado en estimador, submenú About, formularios y marquesina.
- Actualizar este plan, el roadmap y la memoria.
