# Maidora v2 — Plan de mejoras y nuevas funcionalidades

**Fecha:** 2026-10-20 · **Estado:** borrador para revisión · **Stack:** Laravel 12 + Inertia 2 + React 19 + Tailwind v4 + Motion

---

## 0. Resumen

El cliente pidió cuatro cosas:

1. **Fotografía** integrada en el diseño.
2. **Nuevas páginas:**
   - Services: un índice y una página dinámica por servicio.
   - About: About Us, Job Application y Contact Us.
   - Privacy Policy.
   - Prices.
   - Blog.
3. **Un gestor de contenidos** que administre todo lo anterior.
4. **Una experiencia más impactante:** dinámica, con detalles, animaciones, parallax y recursos novedosos.

Este plan lo resuelve en **7 fases entregables**, cada una demostrable al cliente. Mantiene la línea gráfica actual (teal del logo, lino, Newsreader + Figtree y el destello de 4 puntas) y la eleva con dos ideas:

- **Fotografía con dirección de arte.**
- **Una firma de interacción propia, "The Wipe":** revelados que imitan pasar un paño sobre un vidrio y terminan con un destello.

El panel de administración se construye en React + Inertia con el mismo lenguaje visual y de movimiento del sitio público, como se decidió.

---

## 1. Punto de partida (estado actual)

| Área | Hoy | Brecha |
|---|---|---|
| Sitio público | Home + 4 páginas de servicio, animaciones con Motion | Sin fotos. Faltan Services index, About, Careers, Contact, Prices, Blog y Privacy |
| Contenido | Hardcodeado en `App\Support\SiteContent` | Nada es editable por el cliente |
| Cotizaciones | Formulario que valida y envía email + log | No se guardan en la base de datos; no hay bandeja ni estados |
| Auth | Starter kit: login, **registro público abierto**, perfil | ⚠️ Cualquiera puede crear una cuenta: hay que cerrarlo antes del admin |
| SEO | Metadatos y JSON-LD renderizados en Blade | Sin SSR: el contenido de React no llega en el HTML inicial, clave para el blog |
| Email | `MAIL_MAILER=log` | Falta un proveedor SMTP/API real |
| Base de datos | MySQL configurado; solo tablas del starter kit | Hay que crear todo el modelo de contenido |

**Activos a conservar:**
- `components/site/motion.tsx`, el lenguaje de movimiento: curva y resorte compartidos, `Reveal`, `MaskedWords` y `ParallaxSparkle`.
- Los tokens de color y tipografía en `app.css`.
- Las secciones existentes, que se convierten en componentes alimentados por el CMS.

---

## 2. Objetivos y principios

1. **Impacto con propósito.** Cada efecto comunica algo de la marca: limpieza, claridad, cuidado. Nada de efectos genéricos de plantilla.
2. **La línea gráfica no cambia, se amplía.** Mismos tokens, misma tipografía, mismo destello. Se suman fotografía, una escala tipográfica mayor y la firma "The Wipe".
3. **Todo es editable,** sin que el cliente pueda romper el diseño (ver §7.3).
4. **Rápido y accesible.** Presupuesto de rendimiento estricto (§8.6), WCAG 2.2 AA y `prefers-reduced-motion` respetado en todo.
5. **Preparado para reservas.** El modelo de datos de cotizaciones y servicios contempla la futura fase de bookings sin construirla ahora.

---

## 3. Línea gráfica: qué se mantiene y qué se suma

### 3.1 Se mantiene
- **Paleta:**
  - `teal` #33A090 (logo)
  - `teal-deep` #1F7A6C (acciones)
  - `teal-night` #0F3B35 (bloques oscuros)
  - `mint` #E5F2EE
  - `linen` #F6F3EC
  - `paper` #FFFDF8
  - `sand` #EBE1CF
  - `ink` #17302C
- **Tipografía:** Newsreader (display, cursiva para énfasis) + Figtree (texto).
- **Motivo:** el destello de 4 puntas como viñeta, icono, decoración y elemento de transición.
- **Formas:** radios grandes (1.75–2.5 rem) y secciones "insertadas" con bordes redondeados.

### 3.2 Se suma
- **Escala display XXL** para heroes y titulares de página (hasta ~8 rem en desktop), con palabras enmascaradas.
- **Fotografía** con dirección de arte (§3.3) en máscaras redondeadas tipo "ventana", nunca rectángulos planos de stock.
- **Duotono teal** opcional para fotos secundarias o de fondo, con filtro SVG. Unifica fotos de distintas fuentes.
- **Grano sutil** opcional sobre bloques `teal-night` para dar textura premium. Es un SVG inline y no pesa.
- **Iconografía:** se mantiene Lucide con trazo 1.75, más un set pequeño de iconos propios para habitaciones (cocina, baño, dormitorio, living, pisos).

### 3.3 Dirección de fotografía
- **Luz natural,** ambientes reales de casas australianas, neutros cálidos con acentos verdes/teal (plantas, textiles).
- **Encuadres de detalle:** manos doblando una toalla, una superficie que brilla, una cama recién hecha. Más una o dos fotos amplias de ambientes.
- **Evitar:** stock cliché (sonrisas exageradas, guantes amarillos, fondos blancos de estudio).
- **Fuente:**
  - Ideal: una sesión propia (la recomendación del documento SEO es usar fotos genuinas).
  - Mientras tanto: stock con licencia (Unsplash/Pexels) curado con estos criterios y unificado con el tratamiento de color.
- **Antes/después:** solo con fotos reales del cliente. Si no hay, ese módulo queda oculto (es un interruptor en el CMS).

---

## 4. Concepto creativo: "The Wipe"

Una firma de interacción coherente con el negocio. Las cosas se revelan como si alguien pasara un paño sobre un vidrio empañado:

1. Un barrido diagonal (`clip-path`) descubre la imagen o el panel.
2. Al terminar, un **destello** (el del logo) brilla una vez en la esquina.

Dónde aparece:

| Uso | Descripción |
|---|---|
| Revelado de fotos | Cada foto grande entra con el barrido al hacer scroll |
| Transición entre páginas | Un panel teal barre la pantalla con el destello al centro entre visitas de Inertia (~600 ms) |
| Intro de primera visita | El destello se dibuja → aparece el logo → barrido al hero. ≤1.2 s, una vez por sesión, se puede saltar |
| Antes/después | Un deslizador que el usuario arrastra para "limpiar" la foto |
| Botones primarios | Un brillo diagonal recorre el botón al pasar el mouse |

Es consistente, memorable y propio: no es un efecto genérico de plantilla.

---

## 5. Catálogo de efectos e interacciones

Todos usan las primitivas de `motion.tsx` (curva y resorte únicos) y tienen una versión reducida para móvil y para `prefers-reduced-motion`.

| # | Efecto | Dónde | Técnica | Móvil / movimiento reducido |
|---|---|---|---|---|
| E1 | Scroll suave | Todo el sitio público | Lenis (~4 KB) sincronizado con Motion | Desactivado; scroll nativo |
| E2 | Hero con expansión al scroll | Home | La foto en máscara redondeada se expande a pantalla completa al bajar (`useScroll` + `scale`/`borderRadius`); titular enmascarado; PlanCard flotando sobre la foto | Sin expansión; foto fija |
| E3 | Revelado "The Wipe" | Fotos grandes | `clip-path: polygon()` animado + destello | Fundido simple |
| E4 | Transiciones de página | Navegación interna | Router events de Inertia + `AnimatePresence`; panel teal con destello | Fundido de 150 ms |
| E5 | Intro de marca | Primera visita | Trazo SVG del destello (`pathLength`) → logo → barrido | Se omite |
| E6 | Galería horizontal fijada | Home: servicios | Sección *sticky* con avance horizontal ligado al scroll; tarjetas con foto, número y CTA | Carrusel con swipe nativo (scroll-snap) |
| E7 | Tarjetas apiladas | Home: "How it works" | Cada paso se fija y el siguiente se apila encima con escala sutil | Lista vertical con revelados |
| E8 | Explorador de habitaciones | Home y servicios: "Room by Room" | Plano isométrico SVG ilustrado; al pasar o tocar una habitación se resaltan sus tareas | Selector de pestañas por habitación |
| E9 | Comprobador de suburbio | Home, Prices, formulario | Autocompletado de suburbios de Adelaide; si está en zona, check con ráfaga de destellos y "We clean in Norwood" | Igual, sin la ráfaga |
| E10 | Estimador de precios | Prices | Dormitorios/baños/frecuencia → "desde $X" con números animados (spring) | Igual, sin la animación |
| E11 | Antes/después | Página de servicio | Deslizador arrastrable con teclado accesible | Igual |
| E12 | Mega-menú con fotos | Header: Services | Panel con los servicios; la foto de previsualización hace crossfade al pasar el mouse | Menú móvil a pantalla completa con fotos pequeñas |
| E13 | Brillo en botones | CTAs primarios | Gradiente diagonal que recorre el botón | Sin brillo |
| E14 | Botones magnéticos | CTAs principales (pocos) | El botón sigue levemente al cursor (≤6 px) | Desactivado |
| E15 | Parallax por capas | Heroes de páginas internas, blog | Foto, destellos y texto a distintas velocidades | Sin parallax |
| E16 | Wordmark gigante | Footer | "MAIDORA" a todo el ancho que se revela al llegar al footer, con parallax | Estático |
| E17 | Progreso de lectura | Post del blog | Barra teal + índice que resalta la sección activa | Igual |
| E18 | Marquesina de fotos | About | Fila de fotos en movimiento lento; se pausa al pasar el mouse | Estática con scroll horizontal |
| E19 | Cursor destello (opcional) | Solo desktop, sobre fotos y CTAs | Pequeño destello que acompaña al cursor | — |

**Límites para que siga viéndose profesional:**
- Solo una sección fijada (*pinned*) por página.
- Nunca se secuestra el scroll.
- Ningún efecto bloquea la lectura ni retrasa el contenido principal (LCP).

---

## 6. Arquitectura de información y páginas

### 6.1 Mapa del sitio y URLs

```
/                                   Home
/services                           Índice de servicios
/{service-slug}                     Servicio (dinámico; ej. /regular-house-cleaning-adelaide)
/prices                             Precios + estimador
/about                              About Us
/careers                            Job Application (Join our team)
/contact                            Contact Us
/blog                               Índice del blog
/blog/category/{slug}               Categoría
/blog/{slug}                        Artículo
/privacy-policy                     Política de privacidad
/sitemap.xml, /robots.txt           SEO técnico
(Fase futura) /areas/{suburb}       Páginas por zona (recomendadas por el documento SEO)
```

Los servicios conservan URLs en la raíz, con palabra clave, como recomienda el documento SEO. Una ruta comodín registrada al final resuelve el slug contra la base de datos y responde 404 si no existe.

**Navegación del header:**

`Services ▾ (mega-menú)` · `Prices` · `About ▾ (About Us, Careers, Contact)` · `Blog` · **[Get a Quote]**

El CTA queda siempre visible. Los anclajes actuales de la home (Why Maidora, How It Works, Service Areas, FAQs) pasan al footer.

### 6.2 Contenido de cada página

**Home (rediseño):**
1. Hero con foto (E2), titular enmascarado y PlanCard.
2. Marquesina de servicios.
3. "Time back" (enfoque) con foto.
4. Servicios (galería horizontal, E6).
5. Room by Room (explorador, E8).
6. Why Maidora (con foto lateral en parallax).
7. How it works (tarjetas apiladas, E7).
8. Service areas (mapa + comprobador de suburbio, E9).
9. Vista previa de precios ("desde $X", enlace a /prices).
10. Últimos 3 artículos del blog.
11. FAQs.
12. Cotización.
13. CTA final.

Cada sección puede ocultarse o reordenarse desde el CMS, dentro de los límites del diseño.

**Services (índice):** hero editorial y una tarjeta grande por servicio (foto, etiqueta, resumen, "desde $X"), además de "Not sure which service?" y el CTA.

**Servicio (dinámica):**
1. Hero con foto y parallax.
2. "Ideal for".
3. Cuerpo enriquecido.
4. Qué incluye (por habitación).
5. Antes/después (opcional).
6. Precio desde.
7. FAQs del servicio.
8. Formulario de cotización con el servicio preseleccionado.
9. Otros servicios.

**Prices:** precios "desde" por servicio, el estimador (E10), extras (horno, ventanas, etc.), qué influye en el precio, aclaración de que el precio final se confirma en la cotización, FAQs de precios y CTA.

**About Us:**
1. La historia (texto + foto del dueño o equipo).
2. Valores (3–4, con iconos).
3. Cómo trabajamos.
4. Marquesina de fotos (E18).
5. Zonas.
6. Enlaces destacados a Careers y Contact.

**Careers (Job Application):**
- Por qué trabajar en Maidora y requisitos (los define el cliente).
- **Formulario:**
  - Datos personales.
  - Suburbio.
  - Disponibilidad (grilla de días).
  - Experiencia.
  - Derecho a trabajar.
  - Licencia/vehículo.
  - Police check.
  - CV en PDF/DOC, máx. 5 MB.
  - Aviso de recolección de datos personales.
- El envío queda en la bandeja del admin.

**Contact Us:** formulario (nombre, email, teléfono, motivo, mensaje), datos de contacto, zona de servicio y un enlace a "Get a quote" para quien en realidad busca cotizar.

**Blog:**
- Índice: artículo destacado, grilla filtrable por categoría y paginación.
- Artículo: portada en parallax, progreso de lectura (E17), índice, contenido enriquecido, CTA de cotización dentro del texto, artículos relacionados y botones de compartir.

**Privacy Policy:** página de texto enriquecido editable, con fecha de "última actualización" automática.

**Páginas de sistema:** 404 y 500 con la marca ("This page has been tidied away") y estados de agradecimiento para cada formulario.

---

## 7. Gestor de contenidos (admin en `/admin`)

### 7.1 Principios de UX
- **Mismo lenguaje visual que el sitio:** tokens, tipografía, destello y animaciones de `motion.tsx` (transiciones entre vistas, listas animadas, resaltados que se deslizan).
- **Pensado para el dueño:**
  - Funciona en el celular, sobre todo la bandeja de cotizaciones.
  - Lenguaje claro.
  - Estados vacíos con ilustración y una acción sugerida.
- **Herramientas de productividad:**
  - Paleta de comandos (Ctrl/⌘K).
  - Guardado automático de borradores.
  - Aviso de cambios sin guardar.
  - Ctrl+S para guardar.
  - Arrastrar y soltar para ordenar.
  - Notificaciones toast.
- **Vista previa en vivo:** panel lateral con la página pública renderizada con el borrador, sin publicar.
- **SEO asistido:** vista previa del snippet de Google, contadores de caracteres y alt text obligatorio en las imágenes.

### 7.2 Módulos

| Módulo | Qué permite |
|---|---|
| **Dashboard** | Nuevas cotizaciones, postulaciones y mensajes; tendencia de 30 días; actividad reciente; accesos rápidos |
| **Bandeja: Quotes** | Lista y kanban por estado (Nuevo → Contactado → Cotizado → Ganado / Perdido / Spam); notas internas; valor estimado; asignación; exportar CSV; "convertir en reserva" (futuro) |
| **Bandeja: Applications** | Estados (Nueva → En revisión → Entrevista → Contratada / Descartada), CV descargable (almacenamiento privado), notas, borrado automático según política de retención |
| **Bandeja: Messages** | Mensajes de contacto: Nuevo / Respondido / Archivado |
| **Pages** | Editor por secciones para Home, Services index, Prices, About, Careers, Contact, Blog index y Privacy; SEO por página; borrador/publicado; historial de revisiones |
| **Services** | Crear, editar, ordenar y publicar servicios: slug, títulos, resumen, cuerpo, "ideal for", qué incluye, fotos, antes/después, icono, FAQs vinculadas, precio desde, SEO |
| **FAQs** | Crear y ordenar; visibilidad (home, servicios, precios) |
| **Prices** | Tabla de precios "desde" por servicio × dormitorios × baños × frecuencia; extras; mostrar u ocultar precios; texto de aclaración |
| **Blog** | Artículos (editor enriquecido, portada, categoría, extracto, SEO, borrador / programado / publicado, destacado) y categorías |
| **Media** | Biblioteca con subida múltiple, recorte, punto focal, alt text, uso ("dónde se usa") y reemplazo |
| **Service areas** | Regiones y suburbios atendidos; alimenta el comprobador de suburbio y las futuras páginas por zona |
| **Settings** | Datos del negocio (nombre, ABN, teléfono, email, dirección); redes sociales; SEO por defecto; emails que reciben notificaciones; opciones del formulario de cotización; textos legales; mostrar u ocultar intro y efectos |
| **Users** | Invitar usuarios y asignar roles |
| **Activity** | Registro de quién cambió qué y cuándo |

### 7.3 Modelo de edición (decisión pendiente; ver §11)

**Recomendado: campos estructurados por sección.**
- Cada página tiene un esquema de secciones definido en código: hero (eyebrow, título, énfasis, texto, CTA, foto), lista de pasos, etc.
- El cliente edita los campos, oculta o muestra secciones y reordena las que son reordenables.
- El diseño queda protegido.
- El contenido largo (cuerpo de servicio, blog, privacidad) usa un **editor enriquecido** (Tiptap) con estilos acotados a la marca: títulos, listas, citas, imágenes, CTA embebido.

Técnicamente, cada tipo de página tiene un esquema compartido entre PHP (validación) y TypeScript (formulario del admin y renderizado), así que agregar un campo nuevo es un cambio pequeño y tipado.

### 7.4 Modelo de datos

| Tabla | Campos principales |
|---|---|
| `users` | + `role` (`owner`, `editor`) |
| `settings` | `group`, `key`, `value` (json) |
| `pages` | `key` (home, about…), `title`, `content` (json publicado), `draft_content` (json), `seo_title`, `meta_description`, `og_image_id`, `published_at`, `updated_by` |
| `page_revisions` | `page_id`, `content`, `user_id`, `created_at` (para volver atrás) |
| `services` | `slug` (único), `title`, `heading`, `tag`, `summary`, `body` (json Tiptap), `highlights` (json), `scope` (json por habitación), `icon`, `sort_order`, `is_published`, `seo_*`, `before_after_enabled` |
| `faqs` + `faq_service` | `question`, `answer`, `sort_order`, `is_published`, `show_on_home`, `show_on_prices` |
| `price_rules` | `service_id`, `bedrooms`, `bathrooms`, `frequency`, `price_from` (centavos) |
| `price_extras` | `name`, `description`, `price` (centavos), `unit`, `sort_order` |
| `posts` | `slug`, `title`, `excerpt`, `body` (json), `category_id`, `author_id`, `status`, `published_at`, `is_featured`, `reading_minutes`, `seo_*` |
| `categories` | `name`, `slug`, `description` |
| `service_areas` | `suburb`, `postcode`, `region` (north/east/south/west/central), `is_serviced` |
| `quote_requests` | campos actuales + `status`, `estimated_value`, `source_url`, `utm` (json), `assigned_to`, `booking_id` (nullable, futuro) |
| `job_applications` | datos personales, `availability` (json), `experience`, `right_to_work`, `has_licence`, `has_car`, `police_check`, `status`, CV (media en disco privado) |
| `contact_messages` | `name`, `email`, `phone`, `topic`, `message`, `status` |
| `notes` (polimórfica) | `notable_type/id`, `user_id`, `body`: notas internas en quotes, applications y messages |
| `media` | Spatie Media Library: conversiones WebP/AVIF, srcset, punto focal y alt en `custom_properties` |
| `activity_log` | Spatie Activitylog |

**Migración inicial:** un seeder carga todo el contenido actual de `SiteContent` (servicios, FAQs, textos de la home) en la base de datos, así que el sitio se ve idéntico el primer día del CMS. `SiteContent` se reemplaza por repositorios con caché.

### 7.5 Roles y seguridad
- **Owner:** todo, incluyendo usuarios, settings y borrado.
- **Editor:** contenido y bandejas, sin usuarios ni settings.
- Se implementa con policies y gates de Laravel. Para dos roles no hace falta un paquete de permisos (se puede sumar después).
- **Se cierra el registro público.** Los usuarios entran por invitación del owner.
- **Autenticación:** 2FA opcional para el owner; límite de intentos de login (ya incluido).
- **Archivos privados:** los CV se sirven solo con autorización y URL firmada.

---

## 8. Arquitectura técnica

### 8.1 Dependencias nuevas

| Paquete | Para qué |
|---|---|
| `spatie/laravel-medialibrary` | Subida, conversiones responsive (WebP/AVIF), almacenamiento público y privado |
| `spatie/laravel-sitemap` | sitemap.xml automático |
| `spatie/laravel-activitylog` | Historial de cambios |
| `lenis` | Scroll suave |
| `@tiptap/react` (+ extensiones) | Editor enriquecido (blog, servicios, privacidad) |
| `@dnd-kit/core` / `sortable` | Ordenar con arrastrar y soltar |
| `cmdk` | Paleta de comandos del admin |
| `sonner` | Notificaciones toast |
| `react-easy-crop` | Recorte y punto focal de imágenes |
| Cloudflare Turnstile | Antispam invisible en Careers y Contact (además del honeypot y el límite de envíos actuales) |

Cada dependencia se justifica por funcionalidad. Las pesadas (editor, gráficos) se cargan solo en el admin, con división de código.

### 8.2 Capa de contenido
- **Repositorios** (`PageRepository`, `ServiceRepository`…) con caché por entidad, que se invalida al guardar.
- **Borradores y vista previa:** el admin guarda `draft_content`. La vista previa renderiza la página pública con el borrador mediante una URL firmada y temporal.
- **Programación:** un comando de scheduler publica los artículos programados.

### 8.3 Renderizado y SEO
- **Activar SSR de Inertia** (el proyecto ya tiene `ssr.jsx`) para que blog, servicios y páginas lleguen completos en el HTML. Requiere un proceso Node en el hosting (§12).
- **Datos estructurados:**
  - HousekeepingService/LocalBusiness (global).
  - `Service` por servicio.
  - FAQPage donde haya FAQs visibles.
  - BreadcrumbList.
  - `Article` en el blog.
  - `JobPosting` solo si hay vacantes reales con todos los campos requeridos.
- **Imágenes OG** por página y artículo: la portada, o una generada con la marca.
- **Gestor de redirecciones** simple en Settings, útil cuando el cliente cambia un slug. Además, el cambio de slug crea la redirección 301 automáticamente.

### 8.4 Imágenes
- Componente `<SiteImage>`:
  - srcset con AVIF/WebP.
  - Placeholder borroso (blurhash o miniatura).
  - Respeta el punto focal (`object-position`).
  - Lazy loading, salvo la foto del hero (prioritaria).
- Máscaras y duotono como variantes del componente, para que el diseño sea consistente aunque el cliente suba cualquier foto.

### 8.5 Formularios y notificaciones
- **Cotizaciones, contacto y postulaciones** se guardan en la base de datos. El email se envía después **en cola** (`queue:work`), así que un fallo de email nunca pierde un lead.
- **Proveedor de email transaccional** (Postmark o Resend) con dominio verificado (SPF/DKIM).
- **Emails con la marca:**
  - Al dueño: nuevo lead con enlace directo al admin.
  - Al cliente: confirmación "We've received your request".

### 8.6 Presupuesto de rendimiento y accesibilidad
- **Core Web Vitals:**
  - LCP ≤ 2.5 s en 4G.
  - CLS ≤ 0.05.
  - INP ≤ 200 ms.
- **JavaScript público inicial** ≤ 220 KB gzip.
- **Carga diferida:** estimador, antes/después y explorador de habitaciones.
- **Lighthouse:** ≥ 90 en Performance y ≥ 95 en Accesibilidad, SEO y Best Practices, en las páginas clave.
- **WCAG 2.2 AA:**
  - Foco visible.
  - Contraste.
  - Formularios etiquetados.
  - Deslizadores operables con teclado.
  - `prefers-reduced-motion` desactiva Lenis, parallax, intro y efectos de cursor.

### 8.7 Pruebas
- **Feature tests (PHPUnit):** cada CRUD, las policies (un editor no ve settings, un invitado no entra a /admin), los formularios públicos, la publicación programada y la resolución de slugs y 404.
- **E2E con Playwright** sobre los flujos críticos:
  - Pedir una cotización.
  - Postular con CV.
  - Contacto.
  - Editar y publicar un servicio y verlo en el sitio.
  - Publicar un artículo.
- **Revisión visual** en 375 / 768 / 1440 px por página nueva.

---

## 9. Roadmap por fases

Las estimaciones son orientativas, en días hábiles de desarrollo, y no incluyen el tiempo de espera del contenido del cliente.

### Fase 0 — Cimientos (3–4 días)
**Entregables:**
- Registro público cerrado; usuario owner por seeder o invitación.
- Roles y policies.
- Shell del admin: layout, navegación, dashboard vacío, paleta de comandos y transiciones.
- Media Library + `<SiteImage>`.
- Tabla `settings` + pantalla de Settings (datos del negocio y emails de notificación).
- SSR activado y verificado; Lenis y el sistema de transiciones de página.
- Proveedor de email real y cola.

**Criterio de aceptación:** se puede entrar a `/admin` solo con invitación, editar los datos del negocio y verlos reflejados en el footer. Los tests pasan.

### Fase 1 — CMS núcleo (6–8 días)
> **Hecha el 2026-10-21.** Detalle y desvíos en `docs/plans/2026-10-20-fase-1-cms-nucleo.md`.

**Entregables:**
- Modelos y migraciones de servicios, FAQs, páginas y service areas.
- Seeder con el contenido actual.
- `SiteContent` reemplazado por repositorios.
- **Admin de:**
  - Services (editor completo, fotos, orden, publicar).
  - FAQs.
  - Home (editor por secciones con vista previa en vivo).
  - Service areas.
- Revisiones y borradores.

**Criterio de aceptación:** el sitio se ve idéntico, pero todo su contenido sale de la base de datos y el dueño puede cambiarlo y previsualizarlo antes de publicar.

### Fase 2 — Rediseño de impacto con fotografía (6–8 días)
> **Hecha el 2026-10-21; falta la aprobación del cliente.** Detalle, desvíos y resultados de la auditoría en `docs/plans/2026-10-21-fase-2-rediseno-fotografia.md`.

**Entregables:**
- Fotos curadas (o de la sesión, si ya existe) con tratamiento de color.
- **Home rediseñada:** E2, E3, E6, E7, E8, E9, E12, E13, E16.
- Intro de marca (E5) y transiciones (E4).
- Página de servicio con hero fotográfico, parallax y antes/después (E11, si hay fotos).
- Iconos propios de habitaciones.

**Criterio de aceptación:** el cliente aprueba la nueva home y la página de servicio; se cumple el presupuesto de rendimiento (§8.6).

### Fase 3 — Páginas nuevas (7–9 días)
> **Hecha el 2026-10-21.** Detalle, desvíos, pendientes del cliente y requisitos de deploy en `docs/plans/2026-10-21-fase-3-paginas-nuevas.md` (§Estado).

**Entregables:**
- Services index.
- Prices: tabla y estimador (E10), admin de precios y extras.
- About (E18).
- Careers con postulación y CV.
- Contact.
- Privacy Policy.
- 404/500.
- Mega-menú y navegación nueva.
- Cada página editable desde Pages.

**Criterio de aceptación:** todas las páginas están publicadas con contenido real o marcado como pendiente; los formularios guardan en la base de datos y notifican.

### Fase 4 — Blog (4–5 días)
> **Hecha el 2026-10-21.** Detalle y desvíos en `docs/plans/2026-10-21-fase-4-blog.md` (§Estado).

**Entregables:**
- Posts y categorías con el editor Tiptap, programación, destacados y SEO.
- Índice, categoría y artículo con E15 y E17.
- Relacionados, RSS y schema `Article`.
- Bloque "Latest from the blog" en la home.

**Criterio de aceptación:** el dueño publica un artículo con portada e imágenes, y aparece con SEO completo y vista previa correcta al compartirlo.

### Fase 5 — Bandejas y configuración de formularios (4–5 días)
> **Hecha el 2026-10-22.** Detalle, desvíos y requisitos de deploy en `docs/plans/2026-10-22-fase-5-bandejas.md` (§Estado).

**Entregables:**
- Quotes, Applications y Messages con estados, kanban, notas y exportación CSV.
- Política de retención de postulaciones.
- Opciones del formulario de cotización editables.
- Métricas del dashboard.
- Emails con la marca.

**Criterio de aceptación:** el dueño gestiona un lead de punta a punta desde el celular.

### Fase 6 — Lanzamiento (3–4 días)
**Entregables:**
- Sitemap, robots, redirecciones e imágenes OG.
- Auditoría de rendimiento y accesibilidad.
- Analítica (GA4 o Plausible) con eventos de conversión (cotización enviada, postulación, contacto, clic en teléfono).
- Turnstile.
- Backups.
- Despliegue (Node para SSR, worker de cola, scheduler).
- Manual corto de uso del admin y una sesión de capacitación.

**Criterio de aceptación:** se cumplen las métricas de §8.6 en producción; el cliente sabe usar el panel.

### Fase 7 — Reservas (futuro; se planifica aparte)
> **Planificada el 2026-10-22** (el cliente la pidió antes del despliegue). Plan completo, decisiones R1–R12 y tareas en `docs/plans/2026-10-22-fase-7-reservas.md`.
> **Estado 2026-10-23:** implementadas T1–T11 y T15 (admin, calendario, emails, `/book`, gestión por el cliente, recordatorios y portal de limpiadores). Falta T16 (cierre con el cliente). Ver §17 del plan de la fase.

- Calendario y disponibilidad.
- Clientes.
- Servicios recurrentes.
- Conversión de cotización en reserva.
- Recordatorios por email/SMS.
- Portal del cliente.
- Pagos (Stripe).

El modelo de las fases 1–5 ya deja los enlaces necesarios (`booking_id`, `service_id`, áreas, precios).

**Total estimado, fases 0–6:** ~33–43 días hábiles.

---

## 10. Lo que necesitamos del cliente

| Ítem | Para fase | Nota |
|---|---|---|
| Logo en vector (SVG/AI/PDF) | 0 | Hoy está recreado en código |
| Datos del negocio: teléfono, email, ABN, redes | 0 | Footer y schema |
| Fotos: sesión propia o aprobación de stock curado | 2 | Antes/después solo con fotos reales |
| Precios: valores "desde", extras y si se publican | 3 | Ver decisión D2 |
| Historia, valores y fotos del equipo para About | 3 | |
| Requisitos de postulación y por cuánto tiempo guardar los CV | 3 | Ej.: police check, licencia, derecho a trabajar |
| Texto legal de Privacy Policy | 3 | Debe revisarlo el cliente o un asesor (Privacy Act 1988 / APPs). Entregamos una estructura base, no asesoría legal |
| Lista de suburbios atendidos | 1 | Alimenta el comprobador de suburbio |
| 3–5 temas iniciales para el blog | 4 | |
| Proveedor de email y acceso al DNS del dominio | 0 | SPF/DKIM |
| Datos del hosting (¿admite Node y procesos en segundo plano?) | 0 | SSR y colas |

---

## 11. Decisiones (resueltas el 2026-10-20)

**Resultado:**
- **D1:** campos por sección + editor enriquecido.
- **D2:** "desde $X" + estimador.
- **D3:** URLs separadas.
- **D4:** stock curado ahora + fotos reales del cliente (uniformes recoloreados) antes del lanzamiento.
- **D5:** intro sí; cursor opcional, a decidir en la fase 2.
- **D6:** admin en inglés.

**Cambios de alcance derivados:**
- Guardar las cotizaciones en la base de datos pasa a la **fase 0**: ningún lead depende del email.
- La biblioteca de medios pasa a la **fase 1**, junto a los servicios, que son su primer uso.

Plan detallado de la fase 0: `docs/plans/2026-10-20-fase-0-cimientos.md`.
Plan detallado de la fase 1: `docs/plans/2026-10-20-fase-1-cms-nucleo.md`.

Opciones consideradas originalmente:

| # | Decisión | Opciones | Recomendación |
|---|---|---|---|
| D1 | Modelo de edición | A) campos por sección · B) constructor por bloques · C) híbrido | **A** + editor enriquecido para contenido largo (§7.3) |
| D2 | Precios públicos | Precios exactos · "desde $X" + estimador · solo cotización | **"Desde $X" + estimador**: atrae, sin comprometer el precio final |
| D3 | Estructura de About | Una página con pestañas · URLs separadas (/about, /careers, /contact) | **URLs separadas** agrupadas en el menú About: mejor SEO y formularios más claros |
| D4 | Fotografía | Sesión propia · stock curado provisorio | **Stock curado ya + sesión propia antes del lanzamiento** |
| D5 | Intro de marca y cursor destello | Incluir · omitir | **Intro sí** (una vez por sesión); **cursor opcional**, decidir al ver la fase 2 |
| D6 | Idioma del admin | Inglés · español | **Inglés** (el dueño opera en Australia), salvo que prefiera otro |

---

## 12. Riesgos y mitigaciones

| Riesgo | Mitigación |
|---|---|
| Crece el alcance ("ya que estamos…") | Fases cerradas con criterio de aceptación; lo nuevo va a la fase 7 o a una nueva |
| Fotos de baja calidad degradan el diseño | Dirección de arte, tratamiento duotono y recorte con punto focal en el CMS |
| Exceso de efectos afecta rendimiento o seriedad | Presupuesto de §8.6, una sola sección fijada por página, versión reducida en móvil |
| El contenido del cliente llega tarde | Contenido provisorio marcado como pendiente en el CMS; el desarrollo no se bloquea |
| El hosting no soporta Node (SSR) ni colas | Verificarlo en la fase 0; alternativas: VPS (Forge/Ploi) o, sin SSR, prerender de páginas clave |
| Spam en formularios | Honeypot + límite de envíos (ya existe) + Turnstile + estado "Spam" en la bandeja |
| Datos personales (CV) | Disco privado, URLs firmadas, retención configurable, aviso de recolección en el formulario |

---

## 13. Próximo paso

1. Revisar este plan y responder D1–D6.
2. Con eso, escribir el **plan de implementación detallado de la fase 0 + fase 1**: tareas pequeñas, archivos y tests.
3. Empezar la fase 0 en paralelo mientras el cliente reúne el contenido de §10.
