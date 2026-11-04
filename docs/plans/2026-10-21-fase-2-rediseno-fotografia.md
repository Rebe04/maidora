# Fase 2 — Rediseño de impacto con fotografía · Plan de implementación

**Fecha:** 2026-10-21 · **Roadmap:** `docs/plans/2026-10-20-maidora-v2-plan.md` §3, §4, §5, §9 (Fase 2)
**Stack:** Laravel 12 + Inertia 2 + React 19 + Tailwind v4 + Motion 13 + Lenis · **Modo:** ejecución inline, revisor subagente al cierre de cada tarea.

**Objetivo:** que la home y la página de servicio pasen de "solo tipografía" a un diseño editorial con fotografía y la firma "The Wipe". Todo editable desde el CMS de la Fase 1 y dentro del presupuesto de §8.6.

> **Estado (2026-10-21): tareas 1–11 completas y revisadas (5 rondas de revisor). Pendiente: aprobación del cliente.**
>
> **Desvíos y decisiones tomadas en la ejecución:**
> - **Fotos de Pexels:** Unsplash bloquea las descargas automatizadas.
> - **`PhotoSeeder` recuerda en settings (`system.seeded_photos`) cada foto ya procesada.** Volver a correrlo no repone una foto que el dueño quitó o renombró, y las fotos que se sumen al manifiesto después sí se siembran.
> - **El checklist gana `room`.** El contenido guardado sin room se completa adivinando por palabras clave (`HomePage::guessRoom`).
> - **El plano de "Room by Room" es una planta de 5 ambientes inclinada en isométrico con CSS.** Dormitorios y living comparten el ambiente "Bedrooms & living".
> - **Intro de marca:** si la hidratación tarda más de 2,5 s, se omite la animación y solo se quita la cobertura. La cobertura de respaldo (CSS) desaparece a los 4 s aunque falle el JS.
> - **Fuentes de respaldo ajustadas** (`Figtree Fallback` y `Newsreader Fallback`, con `size-adjust` medido) para eliminar el CLS del cambio de fuente.
> - **`usePrefersReducedMotion`** (se lee después del montaje) reemplaza a `useReducedMotion` de Motion en los componentes que se renderizan por SSR, para evitar desajustes de hidratación.
> - **Antes/después:** validación `different` entre ambas fotos. El módulo solo aparece con las dos fotos cargadas.
> - **Entradas del hero en CSS** (`.rise-in`, `RiseWords`), no en Motion: con SSR el texto llegaba con `opacity: 0` y no aparecía hasta hidratar (LCP de 8 s en móvil).
> - **Fuentes autoalojadas** (`@fontsource-variable/figtree` y `newsreader` con eje `opsz`): se quita el viaje bloqueante a Google Fonts.
> - **`SiteImage` con `frame`:** escala `sizes` cuando una foto horizontal se recorta en un marco vertical. Antes el navegador bajaba la mitad de la resolución necesaria y las fotos se veían borrosas en móvil.
> - **Mega-menú con teclado:** Tab desde "Services" abierto entra al panel; desde el último enlace sigue al siguiente ítem del menú.

**Criterio de aceptación (roadmap):**
- El cliente aprueba la nueva home y la página de servicio.
- Se cumple el presupuesto de rendimiento: LCP ≤ 2.5 s, CLS ≤ 0.05, JS público inicial ≤ 220 KB gzip y Lighthouse ≥ 90/95.

## Restricciones globales
- **Línea gráfica:**
  - Se mantienen los tokens de `app.css` (teal, lino, Newsreader + Figtree) y el destello.
  - Nada de colores ni fuentes nuevas.
- **Movimiento:**
  - Todo usa `EASE_OUT` y `SPRING` de `components/site/motion.tsx`.
  - Cada efecto tiene una versión para `prefers-reduced-motion` y para móvil (tabla §5 del roadmap).
  - Una sola sección fijada (*pinned*) por página: la galería de servicios.
  - Nunca se secuestra el scroll.
- **Contenido:**
  - Todo texto o foto nueva es editable.
  - Las fotos se guardan en la Media Library como ids de `Asset`; nunca URLs sueltas en el JSON.
  - Si falta una foto, la sección se ve bien sin ella.
- **Fotos de stock:**
  - Pexels (licencia Pexels: uso comercial gratuito, sin atribución obligatoria).
  - Se registra la URL de origen en el manifiesto.
  - Antes/después solo con fotos reales del cliente: el módulo queda oculto mientras no haya dos fotos cargadas.
- **Calidad:** tests verdes, `tsc` y eslint limpios, `npm run build:ssr` OK, Pint en los archivos tocados.

## Decisiones de diseño
- **Hero (E2):**
  - Titular XXL enmascarado arriba.
  - Debajo, una foto ancha en "ventana" redondeada (inset lateral) que al hacer scroll se abre a todo el ancho (`clip-path: inset(... round ...)`), con un leve zoom-out de la imagen.
  - El PlanCard flota sobre la esquina inferior de la foto.
  - **En móvil o con movimiento reducido:** foto fija, y el PlanCard va debajo.
- **Tratamiento de color:**
  - `SiteImage` aplica por defecto un "grade" suave (`photo-grade`: menos saturación, un punto cálido), para que fotos de distintas fuentes se vean de la misma familia.
  - La variante `duotone` usa un filtro SVG teal-noche → lino definido una sola vez en el layout.
  - Las fotos que el cliente suba más adelante reciben el mismo tratamiento sin pasos manuales.
- **Room by Room (E8):**
  - Un plano de planta SVG propio, con 5 ambientes (cocina, baño, dormitorio, living y pisos/toda la casa), proyectado en isométrico con CSS (`rotateX/rotateZ`).
  - Al pasar el mouse o tocar un ambiente se resaltan sus tareas.
  - Cada tarea del checklist gana un campo `room` (select) que la vincula a un ambiente.
  - **En móvil:** pestañas por ambiente.
  - **Iconos propios** de ambiente en `room-icons.tsx`, con trazo 1.75 al estilo Lucide.
- **Comprobador de suburbio (E9):**
  - Autocompletado sobre `service_areas` (los suburbios llegan como prop; son pocos).
  - Si hay match: check + ráfaga de destellos, "We clean in {suburb}", se resalta su región en el mapa y un CTA lleva a la cotización con el suburbio cargado.
  - Si no hay match: mensaje amable que invita a preguntar en la cotización.
- **Galería de servicios (E6):**
  - **En desktop:** sección fijada con avance horizontal ligado al scroll; la altura se calcula según el ancho real de la pista.
  - **En móvil:** carrusel con scroll-snap nativo.
  - La tarjeta "Not sure?" cierra la pista.
- **How it works (E7):** tarjetas apiladas con `position: sticky` y escala sutil del paso anterior, con foto opcional por paso.
- **Mega-menú (E12):**
  - "Services ▾" abre un panel con la lista de servicios y una foto que hace crossfade al pasar el mouse.
  - **En móvil:** menú a pantalla completa con miniaturas.
- **Wordmark del footer (E16):** "MAIDORA" a todo el ancho, que se revela con parallax.
- **Intro de marca (E5):**
  - Un script inline en Blade marca `html.intro-pending` en la primera visita de la sesión, solo en la home y si no hay movimiento reducido.
  - Así el telón teal aparece desde el primer pintado, sin destello del contenido.
  - React dibuja el destello (`pathLength`), muestra el logo y barre. Dura ≤ 1.2 s y se puede saltar con clic o tecla.
- **Brillo en botones (E13):** clase CSS `btn-shine` en los CTA primarios.

## Decisiones técnicas
- **Fotos en el JSON de páginas:**
  - Los campos `image` guardan `int|null` (id de `Asset`).
  - `HomePage::IMAGE_FIELDS` declara cuáles son; `hydrate()` los conserva como enteros.
  - `HomePage::assetIds($content)` los extrae.
- **Resolución:**
  - `PageRepository::homeImages()` devuelve `{id: SiteImageData}` para el contenido publicado (cacheado), y `imagesFor($ids)` resuelve los del borrador.
  - La página recibe la prop `images`. Las secciones usan `images[content.hero.image]` y un id huérfano no rompe nada.
- **Vista previa:** el editor envía `{content, images}` por postMessage, así que una foto recién elegida aparece al instante.
- **Uso de fotos:**
  - Nueva tabla `asset_page` (page_id, asset_id), sincronizada en `Page::saved` con la unión de los ids de `content` y `draft_content`.
  - `Asset::usages()` y `usageCount()` la incluyen, así que no se puede borrar una foto usada por la home.
- **Servicios:**
  - Columnas nuevas `before_image_id` y `after_image_id` (FK a `assets`, `nullOnDelete`).
  - `toPublicArray()` agrega `beforeAfter: {before, after}|null`, que solo existe si están las dos.
  - El admin de Services las edita.
- **`SiteImageData`:** agrega `placeholder` (miniatura WebP de 480 px, que ya existe como `thumb`), usada como fondo desenfocado mientras carga la foto.
- **Siembra de fotos:**
  - Las fotos van en `database/seeders/photos/` con su manifiesto `photos.php`.
  - `PhotoSeeder` importa cada foto a la biblioteca (reusa el asset si ya existe uno con el mismo título) y la asigna solo a ranuras vacías: home publicada, borrador y servicios por slug.
  - Es seguro de repetir en producción. `DatabaseSeeder` lo llama después de `ContentSeeder`; los tests de contenido no lo usan.

## Tareas

### Tarea 1 — Fotos, ranuras de imagen y siembra
- Descargar las 11 fotos curadas (1600–2400 px, JPEG ~80) a `database/seeders/photos/`, con el manifiesto: archivo, título, alt, punto focal, origen y asignaciones.
- **`HomePage`:**
  - Agregar `image` a hero, approach, why y final_cta, y a cada paso (`steps.steps.*.image`).
  - Agregar `room` a las tareas de scope.
  - Actualizar `IMAGE_FIELDS`, `rules()` (`nullable|integer|exists:assets,id` + `AssetHasAltText` al publicar), `hydrate()` y `assetIds()`.
- Crear la migración `asset_page`, el sync en `Page` y los usos en `Asset`.
- Agregar `PageRepository::homeImages()`, `imagesFor()` y la prop `images` en el controlador público, la vista previa y el editor.
- Agregar `placeholder` en `Asset::toImage()` y en `types/media.ts`.
- Crear `PhotoSeeder` y llamarlo desde `DatabaseSeeder`.
- Admin:
  - Tipos de campo `image` y `select` en `home-fields.ts` y `section-form.tsx`.
  - El editor mantiene el mapa `images` y lo envía a la vista previa.
- **Tests:**
  - Hydrate de imágenes y room.
  - Reglas de validación (al publicar se rechaza un asset sin alt).
  - Sync de `asset_page` y bloqueo de borrado.
  - Prop `images` en la home.
  - `PhotoSeeder` idempotente que respeta ranuras ya ocupadas, con un manifiesto de prueba de 1 foto.

### Tarea 2 — Primitivas visuales
- **`SiteImage`:**
  - `tone` (`natural` | `duotone` | `none`).
  - Placeholder desenfocado.
  - `className` para la máscara y `imgClassName`.
- `WipeReveal` (E3): un `clip-path` diagonal y el destello al terminar. Con movimiento reducido es un fundido.
- `ParallaxMedia` (E15).
- `btn-shine` (E13) en `SiteButton` primario y light.
- Filtro SVG duotono en `SiteLayout`; CSS `photo-grade`.

### Tarea 3 — Hero con expansión (E2)

### Tarea 4 — Galería horizontal de servicios (E6) con fotos de servicio

### Tarea 5 — Approach con foto, Why con foto en parallax y How it works apilado (E7)

### Tarea 6 — Room by Room (E8) e iconos de ambiente
- Reemplaza la vista del checklist en la home y en la página de servicio.
- Respeta `scope.visible`.

### Tarea 7 — Comprobador de suburbio (E9)
- Agregar `ServiceAreaRepository::forChecker()` (suburb, postcode, region), cacheado, como prop `areas` en la home.
- Agregar `setQuoteSuburb(value)` en `quote-events`.
- Test de la prop.

### Tarea 8 — Mega-menú (E12), menú móvil con fotos y wordmark del footer (E16)

### Tarea 9 — Intro de marca (E5)
- Script inline en `app.blade.php`, componente `BrandIntro` y verificación de convivencia con `PageTransition` (E4).

### Tarea 10 — Página de servicio
- Hero fotográfico con parallax.
- Antes/después (E11) con deslizador accesible por teclado, oculto sin fotos.
- Otros servicios con foto.
- Migración `before_image_id` y `after_image_id`, admin y tests.

### Tarea 11 — Auditoría y cierre
- Tamaño del JS inicial (gzip).
- Lighthouse de la home y del servicio (móvil y escritorio).
- Revisión visual a 375 / 768 / 1440 px.
- Movimiento reducido.
- Teclado: menú, explorador, comprobador y deslizador.
- Actualizar este plan con los desvíos, el roadmap y la memoria.

**Resultados (2026-10-21).** Medidos en local con nginx + gzip + PHP-FastCGI con OPcache + SSR, en móvil con Fast 4G y CPU 4×:

| Métrica | Antes de la auditoría | Después | Objetivo |
|---|---|---|---|
| CLS (home, móvil) | 0,486 | 0,00 | ≤ 0,05 |
| FCP (home, móvil) | 3,4 s | 1,5 s | — |
| LCP (home, móvil) | 8,0 s | 2,66 s | ≤ 2,5 s |
| JS inicial home (gzip) | ~199 KB | ~199 KB | ≤ 220 KB |
| Lighthouse home móvil (A11y / BP / SEO) | 97 / 96 / 100 | 100 / 96* / 100 | ≥ 95 |
| Lighthouse home escritorio | — | 100 / 100 / 100 | ≥ 95 |
| Lighthouse servicio móvil (snapshot) | — | 100 / 100 / 100 | ≥ 95 |

\* El 96 es un `ERR_CONNECTION_RESET` del servidor de desarrollo de PHP al servir `/storage`; con nginx no se repite.

- **LCP:** el elemento LCP es el párrafo intro del hero. Hace un fundido CSS que empieza a los 360 ms (visible hacia 1,9 s), pero Chrome registra el paint recién cuando el hilo principal termina de evaluar e hidratar el JS. Revisarlo en la Fase 6 (lanzamiento) con el hosting real; opciones: dividir `app.js` o quitar el fundido de ese párrafo.
- **Lighthouse Performance no se puede medir con el MCP** (solo da A11y, BP y SEO). Las cifras de rendimiento salen de los traces de DevTools.
- **SSR:** el bundle de `bootstrap/ssr` estaba desactualizado y el proceso no corría. Sin él, cada request pierde unos 2 s esperando la conexión a `127.0.0.1:13714`. En producción hay que correr `npm run build:ssr` y mantener vivo `php artisan inertia:start-ssr` (Fase 6, despliegue).
- **Visual:** se corrigieron a 375 px el chip del PlanCard (tapaba la última línea), el comprobador (se apila en pantallas de menos de 26rem) y el `name` del honeypot.
- **Movimiento reducido:** no hay intro, la galería no queda fija, las entradas CSS están desactivadas y todo el contenido aparece al hacer scroll.
- **Teclado:**
  - Comprobador: probado con flechas, Enter y `aria-live`.
  - Explorador: probado con Space, foco visible y anuncio.
  - Mega-menú: corregido (ver desvíos).
  - Deslizador antes/después: probado en la Tarea 10 con fotos temporales.

## Fotos seleccionadas (Pexels)

| Clave | Pexels id | Uso |
|---|---|---|
| hero-open-plan | 12715584 | Hero de la home |
| reading-sofa | 7578223 | Approach ("time back") |
| wiping-surface | 6684752 | Why Maidora (lateral) |
| living-room | 9565782 | Servicio: regular |
| marble-kitchen | 3718434 | Servicio: once-off |
| moving-boxes | 4246119 | Servicio: move-in/out |
| dinner-toast | 5638748 | Servicio: eventos |
| bath-towel | 534116 | Paso 1 |
| bright-bedroom | 5858234 | Paso 2 |
| sofa-windows | 6510974 | Paso 3 |
| dining-garden | 1571463 | Paso 4 + CTA final |
