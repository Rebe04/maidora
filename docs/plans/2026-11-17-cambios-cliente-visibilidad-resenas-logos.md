# Cambios del cliente (2026-11-17): ocultar páginas y secciones, reseñas, logos de clientes, dirección, y comparación con Absolute Domestics

## 1. Qué pidió el cliente y cómo quedó

| Pedido | Solución | Dónde se maneja |
|---|---|---|
| Texto de "Why Adelaide Households Choose Maidora" (6 razones) | Ya se podía editar (la lista admite hasta 6). Lo editó el usuario. | Pages → Home → Why Maidora |
| Sección de reseñas justo después del banner | Sección nueva **Reviews** (nombre, suburbio, servicio, estrellas, texto). Promedio y cantidad arriba a la derecha. Carrusel deslizable con flechas si no caben. Se oculta sola mientras no haya reseñas. El enlace "Read more reviews" aparece si hay un link de reseñas cargado en los ajustes de Online booking (`bookings.review_url`). | Pages → Home → Reviews |
| Quitar "TELL US ABOUT YOUR HOME" | Es la sección del formulario de presupuesto. Ahora se puede **ocultar** (ojo en la lista de secciones). Al ocultarla, todos los botones "Get a quote" de la web van a **/book** (si la reserva online está activa) o a **/contact**. El botón del header pasa a decir "Get Pricing & Book". | Pages → Home → Quote form (ojo) |
| Logos de clientes (de Orange Cleaning) | Sección nueva **Client logos**, con los 13 logos de la página "Clients" de orangecleaning.com.au. La web de Orange estaba caída (rechaza conexiones), así que se sacaron de la copia del Wayback Machine (9 de marzo de 2026). Se recortaron y se pasaron a PNG con fondo blanco en `database/seeders/clients/`. Grilla de tarjetas blancas, en gris hasta pasar el mouse. Cada logo tiene nombre, web opcional (enlace) e imagen. | Pages → Home → Client logos |
| Datos de contacto | Email y teléfono ya se editaban. Se agregó la **dirección de oficina** (calle, suburbio y código postal) a Business details, con valores por defecto 8/197 Hanson Rd, Athol Park SA 5012. Se muestra en el footer y en Contact (con enlace a Google Maps) y sale en los datos estructurados (`streetAddress`, `postalCode`). El horario sigue en Pages → Contact → Details → Hours. | Settings → Business details |
| Ocultar PRICES (que los precios se vean en el cotizador) | Las páginas **Services, Prices, About, Careers, Contact y Blog** se pueden ocultar enteras con "Hide page" en su editor. Una página oculta da 404, sale del header, del footer y de los enlaces internos, y su contenido se conserva. Home, Privacy y Book no se ocultan (Book depende de su propio interruptor). | Pages → (página) → Hide page |

Además se pueden ocultar casi todas las secciones de la home: todas salvo el banner y las tarjetas de servicios. Antes solo se podían 5. Los enlaces del footer a una sección oculta ("Why Maidora", "How It Works", "Service Areas", "FAQs") desaparecen. Así el cliente puede volver atrás sin rehacer nada.

**Importante para "ocultar precios pero mostrarlos en el cotizador":** ocultar la página Prices **no** oculta los precios del asistente /book. Esos siguen dependiendo de "Show prices on the website" en el admin de Prices, que tiene que quedar **activado**.

## 2. Detalles técnicos

- `pages.is_hidden` (migración `2026_11_17_000001`). `PageSchema::CAN_HIDE` marca qué páginas se pueden ocultar. `PageController` y `BlogFeedController` responden 404. Si el blog está oculto, el bloque de últimos artículos de la home queda vacío.
- Nueva prop compartida `site = {hiddenPages, hiddenSections, quote: form|book|contact}` (`PageRepository::navigation()`). En el frontend la leen `useIsShown()` y `useQuoteHref()` (`components/site/use-site-navigation.ts`).
- `HomePage::HIDEABLE` incluye ahora reviews, clients, why, steps, areas, quote y faqs. Como Steps, Quote, FAQs y Scope se reutilizan en las páginas de servicio, ocultarlos en la home los oculta también ahí.
- `PageSchema::ITEM_SHAPES` permite listas cuyo valor por defecto está vacío (las reseñas) sin perder sus campos.
- Logos: `ClientLogoSeeder` los importa a la biblioteca de medios (alt "{Nombre} logo") y llena la sección solo si todavía no tiene ningún logo con imagen. Corre una sola vez (`system.seeded_client_logos`). La migración `2026_11_17_000002` lo ejecuta, así que **el `migrate` del deploy los carga solo**. En tests no corre.
- Tests: `tests/Feature/Content/SiteVisibilityTest.php` (7). Suite completa: 424 en verde.

### Deploy

1. `php artisan migrate --force`, que también carga los logos.
2. Que corra el queue worker, para que se generen las versiones WebP de los logos. Mientras no estén, se muestra el PNG original.
3. Revisar que en Prices siga activado "Show prices on the website".
4. Las reseñas reales las carga el cliente. No se inventaron reseñas: en la base local hay 4 "Local QA sample" solo para ver el diseño.

## 3. Comparación con el sistema de reservas de Absolute Domestics

El dominio real es **absolutedomestics.com.au** (con "s"). Su reserva es una app propia (Nuxt) en `book.absolutedomestics.com.au` con 5 pasos: Location → Cleaning Service → About the Clean → Your Details → Submit Booking. Se recorrió hasta el paso 4 sin enviar nada.

### Lo que ya tenemos igual o mejor
- Precio por hora con total en vivo en un resumen lateral (ellos: Regular $35/h, Once-off $65/h en SA).
- Suburbio primero y aviso si no llegamos a esa zona.
- Horas según el servicio, más una sugerencia de horas por dormitorios y baños (ellos no la tienen).
- Frecuencia weekly/fortnightly. Nosotros además tenemos 4-weekly y descuentos.
- Notas, acceso y mascotas. Nada se cobra online y se paga al limpiador ("No payment is taken today"): igual que ellos.
- **Somos más completos en agenda**: día y franja de llegada reales con disponibilidad, confirmación automática o manual, recordatorios, link para que el cliente cambie o cancele la reserva, .ics y portal de limpiadores. Ellos solo piden "días preferidos" y "lo antes posible", y el limpiador llama después para coordinar.

### Lo que les copiaría (de mayor a menor impacto)
1. **Botón "Get Pricing & Book Online" en todo el sitio.** Ya queda así al ocultar el formulario de presupuesto. Conviene que el cliente cambie también el texto del botón del banner (Pages → Home → Hero → Main button), por ejemplo a "Get Instant Pricing".
2. **Precio visible en el celular mientras se completa el formulario.** En móvil nuestro resumen queda abajo del todo. Una barra fija con el total y "Continue" ayuda a convertir. Unas 2 a 3 horas.
3. **Bloque de confianza en el paso de datos**, editable desde Pages → Book: "Why households trust us" (asegurados, revisados, 10+ años, sin contratos). Ya tenemos ese texto en "Why Maidora". Unas 2 horas.
4. **Microcopia tranquilizadora** en cada paso: "See your price before giving any personal details", "We'll only use your phone to confirm your booking", "Your address is only shared with your cleaner". Unas 1 a 2 horas, editable.
5. **Teléfono de ayuda en la cabecera del asistente** ("Need help? Call 0401 395 986"). Menos de 1 hora.
6. **Nota de insumos en el resumen** (si los productos los pone la casa o el limpiador). Es texto: puede ir en la nota de revisión, que ya es editable.
7. *Opcional / más adelante:* cupones por enlace (`?coupon=`) para campañas, una vía de reserva para NDIS/DVA (ellos la tienen aparte), "varios días por semana" en las regulares y analítica del embudo (Fase 6).

### Implementado el 2026-11-18 (puntos 2 a 5)
- **Barra fija en el celular** con el precio, las horas, "Step N of 5" y el botón Continue/Book. Se esconde cuando el resumen (y el footer, que va debajo) entran en pantalla.
- **Trust panel** debajo del resumen de precio: título y hasta 6 puntos, con los textos de "Why Maidora" que dio el cliente. Se edita en Pages → Book online → Trust panel y se puede ocultar con el ojo.
- **Step notes**: una frase con escudo debajo del título de cada uno de los 4 primeros pasos. Se editan en Pages → Book online → Step notes; si se deja una vacía, ese paso no muestra nada.
- **Teléfono de ayuda** junto a los pasos ("Need help? Call" + el teléfono de Business details). Solo aparece si hay teléfono cargado.
- Test: `SiteVisibilityTest::test_the_booking_page_carries_step_notes_and_a_hideable_trust_panel`.
- Hallazgo: en /book, el `useId` del servidor (SSR) no coincide con el del navegador. Etiquetas y campos siguen enlazados porque los dos salen del HTML del servidor, pero lo que solo se dibuja en el navegador no puede apuntar a esos ids. Por eso el formulario usa un id fijo (`booking-wizard-form`). Conviene buscar algún día qué componente se dibuja distinto en el servidor (la animación de entrada de la marca, o algo que depende de `window`).

### Lo que **no** conviene copiar
- Cambiar día y franja horaria por "días preferidos": perderíamos la agenda automática, que es nuestra ventaja.
- Su estilo de marca. Lo de arriba se implementa con el diseño teal/linen de Maidora.
