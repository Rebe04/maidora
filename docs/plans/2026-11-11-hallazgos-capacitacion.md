# Hallazgos de la capacitación del admin (2026-11-11)

Salieron al leer el código para armar la guía del cliente ([Maidora Admin Guide](https://claude.ai/artifact/YXoTbtoC6CsXrNCQho4PDR)). No se probaron en el navegador: confirmar cada uno antes de arreglarlo. Si un arreglo cambia lo que ve el cliente, actualizar también la guía.

## Prioridad alta (antes del lanzamiento de reservas)

- [ ] **QA en navegador de Fase 7H, limpiadores solos y calendario del limpiador.** Avance 2026-11-12 en el sitio de prueba de Forge: OK el perfil (último owner), Prices, Cleaners & hours, Online booking, la lista y el calendario de reservas, una reserva manual con precio por hora (3 h × $40 + $25 = $145) que se hizo quincenal (visitas siguientes a $120, la del 28/12 marcada por feriado) y el paso 1 de `/book`, sin errores de consola. **Falta, a mano:** arrastrar en el calendario (el arrastre automatizado no lo dispara), el portal `/crew` con una cuenta de limpiador (incluida la nota → email a la oficina) y un `/book` completo. Datos de prueba: el cliente "QA Test Customer" (MD-CBS8D + su serie). Detalle original: El §5 de `2026-11-03-fase-7h-precio-por-hora.md` y los commits `3232f7a`, `2c6fea0`, `de308bb` quedaron sin probar en el navegador. Recorrer: reserva online con precio por hora y extras, reserva manual, hacerla regular, invitación de limpiador, `/crew` (lista, calendario, ficha, Start/Finish, notas).
- [x] **El único owner puede borrar su propia cuenta.** Arreglado el 2026-11-11: `User::isLastOwner()`. `ProfileController::destroy` lo rechaza con un error en `password`. La página pasa `canDeleteAccount` y `delete-user.tsx` muestra una explicación en vez del botón. Tests en `ProfileUpdateTest`.
- [x] **Las notas del limpiador no avisan a la oficina.** Arreglado el 2026-11-11: `CrewPortalController::note()` encola `App\Mail\Bookings\CrewNoteMail` a `Settings::bookingRecipients()` (asunto "Note from {cleaner} on {ref}", con la nota y un enlace a la reserva). Test en `CrewPortalTest`.
- [x] **Precios visibles con "Show prices" apagado.** Decidido el 2026-11-11: **se mantienen**. Es el precio de la propia reserva del cliente (muchas veces acordado desde un presupuesto). El "To collect" del limpiador también se queda.

## Prioridad media

- [ ] **Arrastrar en el calendario siempre envía email** cuando cambia la hora, sin forma de evitarlo (`admin/bookings/calendar.tsx` + `BookingController::move`). Agregar al soltar un diálogo de confirmación con la casilla "Email the customer the new time", como ya tiene **Move**.
- [ ] **Borrar un servicio deja reservas huérfanas.** El FK queda en null, el botón "Hours" desaparece y la reserva no se puede re-preciar. Opciones: impedir el borrado si tiene reservas (sugerir "Hidden") o usar soft delete.
- [ ] **Una FAQ nueva se publica en la home por defecto** (`admin/faqs/index.tsx`). Arrancar con "Show on the home page" apagado o como no publicada.
- [ ] **Al hacer regular una reserva existente,** las visitas siguientes reutilizan su precio (menos el booking fee) y no reaplican el descuento semanal/quincenal. Hoy no importa (descuentos en 0 %); corregir antes de que el cliente active descuentos.
- [ ] **Dos limpiadores en un trabajo:** el calendario reserva las horas facturadas como si fuera un solo limpiador. Hoy se ajusta a mano; evaluar un campo "cleaners" que divida la duración.
- [ ] **Feriados de SA:** el cliente tiene que revisar `database/data/sa-public-holidays.php` contra la lista oficial. Faltan los medios días (24 y 31 de diciembre desde las 19 h). Cada diciembre hay que agregar el año siguiente y correr `php artisan bookings:load-holidays` (agendarlo o automatizarlo).

## Prioridad baja (textos y detalles)

- [ ] **Subtítulo desactualizado en Service areas:** `admin/service-areas/index.tsx:164` dice "Soon this list powers the suburb checker on the website.", pero la lista ya controla el buscador de suburbios y las reservas online.
- [ ] **Corte "Any time before the visit":** con `cutoffHours = 0`, `booking-manage.tsx:338` muestra "up to 0 hours before the clean". Usar otra frase para 0.
- [ ] **Run sheet sin aviso de confidencialidad:** imprime códigos de acceso sin advertencia (`admin/bookings/run-sheet.tsx`). Agregar una línea "Contains access codes: keep it safe" en la impresión.
- [ ] **Sin filtro por equipo en el calendario** (la lista y el run sheet sí lo tienen). Útil cuando haya ~10 limpiadores.
- [ ] **Sin pantalla de usuarios:** los editores solo se crean por consola. Hoy en la guía dice "contact your developer"; evaluar un CRUD simple de usuarios solo para owners.
