# Fase 0 — Cimientos: plan de implementación

> **Para quien ejecute:** usar superpowers:executing-plans (inline) o superpowers:subagent-driven-development, tarea por tarea. Los pasos usan checkboxes (`- [ ]`).
> El proyecto **no es un repositorio git**, así que los "checkpoints" reemplazan a los commits: correr toda la suite y el build antes de pasar a la siguiente tarea.

**Objetivo:** dejar listas las bases seguras sobre las que se construye el CMS:
- Acceso al admin solo para el equipo.
- Shell del admin con la marca.
- Datos del negocio editables.
- Cotizaciones guardadas en la base de datos con el email en cola.
- SSR.
- Scroll suave y transiciones de página en el sitio público.

**Arquitectura:**
- **Auth y rutas:** el admin vive en `/admin`, protegido por `auth` + el Gate `access-admin` (rol en `users.role`). Se reutilizan los primitivos de sidebar de shadcn que ya trae el starter kit, re-tematizados con los tokens de Maidora.
- **Datos del negocio:** quedan en la tabla `settings`, detrás de `App\Support\Settings` (con caché).
- **Sitio público:** el tiempo de ejecución gana Lenis (scroll suave), un overlay global de transición entre páginas montado en `app.tsx`, e hidratación SSR.

**Stack:** Laravel 12, Inertia 2, React 19, Tailwind v4, Motion 13, shadcn/ui (Radix), cmdk, sonner, lenis.

**Spec:** `docs/plans/2026-10-20-maidora-v2-plan.md` (§7.5, §8.3, §8.5, §9 Fase 0).

## Restricciones globales
- **Idioma:**
  - Toda la UI del admin, los mensajes y los emails van en **inglés** (D6).
  - Código y comentarios, en inglés.
  - Este documento, en español.
- **Diseño:** solo los tokens de marca de `resources/css/app.css` (`teal`, `teal-deep`, `teal-night`, `mint`, `ink`, `ink-soft`, `linen`, `paper`, `sand`, `line`), las fuentes Newsreader (`font-display`) + Figtree (`font-sans`) y el destello `Sparkle`. No se introducen colores nuevos.
- **Movimiento:** solo vía `resources/js/components/site/motion.tsx` (`EASE_OUT`, `SPRING`, `fadeUp`, `stagger`…). `prefers-reduced-motion` desactiva Lenis y las transiciones de página.
- **Roles:**
  - `owner` y `editor`.
  - `null` = sin acceso al admin.
  - Solo `owner` gestiona Settings.
- **Registro:** el registro público queda **eliminado**.
- **Tests:** PHPUnit (`php artisan test`), con base SQLite en memoria (phpunit.xml).

---

## Mapa de archivos

| Archivo | Responsabilidad |
|---|---|
| `database/migrations/2026_10_20_000001_add_role_to_users_table.php` | Columna `role` |
| `app/Enums/UserRole.php` | Enum `Owner`, `Editor` |
| `app/Models/User.php` | Cast de `role`, helpers `isStaff()` / `isOwner()` |
| `app/Providers/AppServiceProvider.php` | Gates `access-admin`, `manage-settings` |
| `app/Console/Commands/MakeOwner.php` | `php artisan maidora:make-owner` |
| `routes/admin.php` | Rutas `/admin/*` |
| `routes/auth.php`, `RegisteredUserController`, `pages/auth/register.tsx`, `tests/Feature/Auth/RegistrationTest.php` | Eliminar el registro |
| `database/migrations/2026_10_20_000002_create_settings_table.php` | Tabla `settings` |
| `app/Models/Setting.php` | Modelo key/value |
| `app/Support/Settings.php` | Lectura/escritura con caché + `business()` |
| `app/Http/Controllers/Admin/BusinessSettingsController.php`, `app/Http/Requests/Admin/UpdateBusinessSettingsRequest.php` | Pantalla Business |
| `app/Support/SiteContent.php` | `contact()` y schema leen de `Settings` |
| `database/migrations/2026_10_20_000003_create_quote_requests_table.php`, `app/Models/QuoteRequest.php`, `app/Enums/QuoteStatus.php` | Persistencia de leads |
| `app/Http/Controllers/QuoteRequestController.php`, `app/Mail/QuoteRequested.php` | Guardar y encolar el email |
| `app/Http/Middleware/HandleInertiaRequests.php` | Compartir `auth.user.role`, `flash`, `ziggy` |
| `resources/css/app.css` | Tokens shadcn → marca; estilos de Lenis; quitar `.dark` |
| `resources/js/app.tsx`, `resources/js/ssr.jsx`, `resources/js/lib/inertia.ts` | Título compartido, hidratación, `route` en SSR, montaje del overlay |
| `resources/js/components/admin/*` | Sidebar, encabezado, paleta de comandos, toaster, pantalla de dashboard |
| `resources/js/pages/admin/dashboard.tsx`, `resources/js/pages/admin/business.tsx` | Páginas del admin |
| `resources/js/components/site/smooth-scroll.tsx` | Proveedor de Lenis + `useLenis()` |
| `resources/js/components/site/page-transition.tsx` | Overlay global con el barrido |
| Eliminados | `pages/dashboard.tsx`, `pages/settings/appearance.tsx`, `components/appearance-*.tsx`, `hooks/use-appearance.tsx`, `components/nav-footer.tsx` (enlaces del starter kit) |

---

### Tarea 1: Acceso al admin solo para el equipo

**Archivos:**
- Crear: migración de rol, `app/Enums/UserRole.php`, `app/Console/Commands/MakeOwner.php`, `routes/admin.php`, `tests/Feature/Admin/AdminAccessTest.php`
- Modificar: `app/Models/User.php`, `app/Providers/AppServiceProvider.php`, `routes/web.php`, `routes/auth.php`, `bootstrap/app.php` (cargar `routes/admin.php`), `database/factories/UserFactory.php`, `tests/Feature/DashboardTest.php`
- Eliminar: `RegisteredUserController.php`, `pages/auth/register.tsx`, `tests/Feature/Auth/RegistrationTest.php`, el enlace "Sign up" en `pages/auth/login.tsx`

**Interfaces:**
- **Produce:**
  - `App\Enums\UserRole` (`Owner = 'owner'`, `Editor = 'editor'`).
  - `User::isStaff(): bool` y `User::isOwner(): bool`.
  - Gates `access-admin` y `manage-settings`.
  - Ruta con nombre `dashboard` en `GET /admin`. Se conserva el nombre para que los redirects del starter kit sigan funcionando.
  - Grupo de rutas con prefijo `admin.`.

- [x] **Paso 1: escribir los tests que fallan** (`tests/Feature/Admin/AdminAccessTest.php`)

```php
<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_users_without_a_role_are_forbidden(): void
    {
        $this->actingAs(User::factory()->create(['role' => null]))->get('/admin')->assertForbidden();
    }

    public function test_staff_can_open_the_dashboard(): void
    {
        foreach ([UserRole::Owner, UserRole::Editor] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/admin')->assertOk();
        }
    }

    public function test_old_dashboard_url_redirects_to_admin(): void
    {
        $this->get('/dashboard')->assertRedirect('/admin');
    }

    public function test_public_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
    }

    public function test_make_owner_command_creates_an_owner(): void
    {
        $this->artisan('maidora:make-owner', ['email' => 'owner@example.com', '--name' => 'Owner'])
            ->expectsQuestion('Password', 'a-strong-password-123')
            ->assertSuccessful();

        $this->assertTrue(User::where('email', 'owner@example.com')->first()->isOwner());
    }
}
```

- [x] **Paso 2:** `php artisan test --filter=AdminAccessTest` → FALLA (no hay ruta `/admin` ni columna `role`).
- [x] **Paso 3: implementar.**
  - Migración: `role` string nullable después de `email`.
  - Enum.
  - En `User`: casts `'role' => UserRole::class` y los helpers.
  - Gates en `AppServiceProvider::boot()`:
    - `Gate::define('access-admin', fn (User $u) => $u->isStaff())`
    - `Gate::define('manage-settings', fn (User $u) => $u->isOwner())`
  - `routes/admin.php`: `Route::middleware(['auth', 'verified', 'can:access-admin'])->prefix('admin')->group(...)` con `Route::get('/', AdminDashboardController::class)->name('dashboard')`.
  - En `web.php`: `Route::redirect('dashboard', 'admin')`.
  - Quitar las rutas de registro, el controlador y la página.
  - La factory define por defecto `'role' => UserRole::Editor`.
  - El comando pide la contraseña con `secret()` (sin eco), la valida con `Password::defaults()` y hace `updateOrCreate` por email.
- [x] **Paso 4:** en `DashboardTest`, cambiar la URL esperada a `/admin`. Correr `php artisan test` → todo PASA.
- [x] **Checkpoint:** suite completa en verde.

### Tarea 2: Starter UI con la marca y sin modo oscuro

**Archivos:**
- Modificar: `resources/css/app.css` (`:root` de shadcn), `resources/js/app.tsx` (quitar `initializeTheme`), `layouts/settings/layout.tsx` (quitar Appearance), `routes/settings.php`
- Eliminar: el bloque `.dark`, la página/ruta/componentes/hook de appearance
- Test: `tests/Feature/Admin/AdminAccessTest.php` (agregar caso)

- [x] **Paso 1: test que falla.**

```php
public function test_appearance_settings_page_is_removed(): void
{
    $this->actingAs(User::factory()->create())->get('/settings/appearance')->assertNotFound();
}
```

- [x] **Paso 2:** correrlo → FALLA (devuelve 200).
- [x] **Paso 3: implementar.** Mapear los tokens de shadcn a la marca:

| Token | Valor |
|---|---|
| `--background` | `#f6f3ec` (linen) |
| `--card` / `--popover` | `#fffdf8` (paper) |
| `--foreground` | `#17302c` (ink) |
| `--primary` | `#1f7a6c` (teal-deep) |
| `--primary-foreground` | `#ffffff` |
| `--secondary` / `--muted` | `#ebe1cf` (sand) |
| `--accent` | `#e5f2ee` (mint) |
| `--muted-foreground` | `#4e605c` (ink-soft) |
| `--border` / `--input` | `#ddd6c8` (line) |
| `--ring` | `#33a090` (teal) |
| `--radius` | `0.875rem` |
| `--sidebar-*` | `teal-night` de fondo, `linen` de texto, `mint` de acento |

  Quitar la ruta y la página de appearance, los componentes y el hook, y la llamada a `initializeTheme()`.
- [x] **Paso 4:** test PASA; `npx tsc --noEmit` sin errores nuevos.

### Tarea 3: Guardar las cotizaciones y encolar el email

**Archivos:**
- Crear: migración `quote_requests`, `app/Models/QuoteRequest.php`, `app/Enums/QuoteStatus.php`
- Modificar: `QuoteRequestController.php`, `app/Mail/QuoteRequested.php` (`implements ShouldQueue`), `tests/Feature/MarketingSiteTest.php`

**Interfaces:**
- **Produce:**
  - `QuoteRequest` con `fillable`: `service`, `frequency`, `suburb`, `bedrooms`, `bathrooms`, `preferred_date`, `priorities`, `name`, `email`, `phone`, `status`, `source_url`.
  - `QuoteStatus`: `New`, `Contacted`, `Quoted`, `Won`, `Lost`, `Spam`.
  - Nuevo constructor del email: `QuoteRequested::__construct(QuoteRequest $quote)`.

- [x] **Paso 1: actualizar los tests.**
  - `test_quote_request_is_emailed`:
    - Afirma `$this->assertDatabaseHas('quote_requests', ['email' => 'sam@example.com', 'suburb' => 'Norwood', 'status' => 'new'])`.
    - Usa `Mail::assertQueued(QuoteRequested::class, fn ($m) => $m->hasTo('quotes@example.com'))`.
  - El test del honeypot afirma `assertDatabaseCount('quote_requests', 0)`.
  - Agregar `use RefreshDatabase;`.
- [x] **Paso 2:** correr → FALLA (no existe la tabla).
- [x] **Paso 3: implementar.**
  - Migración con columnas que reflejan la validación, más `status` (default `new`), `source_url` nullable y timestamps.
  - El controlador hace `QuoteRequest::create([...$quote, 'source_url' => $request->headers->get('referer')])` y después `Mail::to($recipient)->queue(new QuoteRequested($quote))`.
  - Se elimina el try/catch: el lead ya quedó guardado y los reintentos los maneja la cola.
  - La vista de texto del email lee de `$quote->...` y la etiqueta del servicio viene de `QuoteRequest::serviceLabel()`.
- [x] **Paso 4:** suite completa PASA.

### Tarea 4: Settings y pantalla "Business"

**Archivos:**
- Crear: migración `settings`, `app/Models/Setting.php`, `app/Support/Settings.php`, `app/Http/Controllers/Admin/BusinessSettingsController.php`, `app/Http/Requests/Admin/UpdateBusinessSettingsRequest.php`, `resources/js/pages/admin/business.tsx`, `tests/Feature/Admin/BusinessSettingsTest.php`
- Modificar: `routes/admin.php`, `app/Support/SiteContent.php`, `QuoteRequestController.php` (destinatario), `config/maidora.php` (pasa a ser solo valores por defecto)

**Interfaces:**
- **Produce:**
  - `Settings::get(string $key, mixed $default = null): mixed`
  - `Settings::set(array $values): void` (invalida la caché)
  - `Settings::business(): array{name: string, email: ?string, phone: ?string, abn: ?string, locality: string, facebook: ?string, instagram: ?string, notification_email: ?string}`
  - Rutas `admin.business.edit` (GET) y `admin.business.update` (PUT) en `/admin/business`.

- [x] **Paso 1: tests que fallan.**

```php
<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BusinessSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Maidora Cleaning Services',
            'email' => 'hello@maidora.com.au',
            'phone' => '0400 000 000',
            'abn' => '12 345 678 901',
            'locality' => 'Adelaide, South Australia',
            'facebook' => null,
            'instagram' => 'https://instagram.com/maidora',
            'notification_email' => 'quotes@maidora.com.au',
        ], $overrides);
    }

    public function test_owner_can_update_business_details_and_site_uses_them(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);

        $this->actingAs($owner)->put('/admin/business', $this->payload())->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('0400 000 000', Settings::business()['phone']);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('contact.phone', '0400 000 000')->where('contact.email', 'hello@maidora.com.au'));
    }

    public function test_editors_cannot_manage_settings(): void
    {
        $editor = User::factory()->create(['role' => UserRole::Editor]);

        $this->actingAs($editor)->get('/admin/business')->assertForbidden();
        $this->actingAs($editor)->put('/admin/business', $this->payload())->assertForbidden();
    }

    public function test_business_details_are_validated(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);

        $this->actingAs($owner)->put('/admin/business', $this->payload(['email' => 'not-an-email', 'instagram' => 'not-a-url']))
            ->assertSessionHasErrors(['email', 'instagram']);
    }

    public function test_quote_notifications_go_to_the_configured_email(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        Settings::set(['business.notification_email' => 'leads@example.com']);

        $this->post('/quote', ['service' => 'regular', 'suburb' => 'Norwood', 'name' => 'Sam', 'email' => 'sam@example.com']);

        \Illuminate\Support\Facades\Mail::assertQueued(\App\Mail\QuoteRequested::class, fn ($m) => $m->hasTo('leads@example.com'));
    }
}
```

- [x] **Paso 2:** correr → FALLA.
- [x] **Paso 3: implementar.**
  - Tabla `settings` (`key` único, `value` json).
  - `Settings` con caché `rememberForever('settings')` + `forget` al hacer `set`.
  - `business()` combina las settings guardadas sobre los valores por defecto de `config('maidora')`.
  - El controlador autoriza `manage-settings`, renderiza `admin/business` con `business` y guarda con `Settings::set()` + `back()->with('success', 'Business details saved.')`.
  - `SiteContent::contact()` y `businessSchema()` leen `Settings::business()`.
  - El destinatario de las cotizaciones es `business.notification_email`, con respaldo en `config('maidora.quote_recipient')`.
  - Página React con un formulario de dos columnas en tarjetas `paper`, agrupado en: Identity · Contact · Social · Notifications.
- [x] **Paso 4:** suite completa PASA.

### Tarea 5: Shell del admin (sidebar, encabezado, paleta de comandos, toasts, dashboard)

**Archivos:**
- Crear:
  - `resources/js/components/admin/admin-nav.ts` (navegación declarativa con `can`)
  - `resources/js/components/admin/command-palette.tsx` (cmdk + Ctrl/⌘K)
  - `resources/js/components/admin/flash-toaster.tsx` (sonner ← `flash.success|error`)
  - `resources/js/pages/admin/dashboard.tsx`
  - `app/Http/Controllers/Admin/AdminDashboardController.php`
- Modificar: `components/app-sidebar.tsx`, `components/app-logo.tsx`, `components/app-sidebar-header.tsx`, `components/nav-main.tsx` (grupos), `layouts/app/app-sidebar-layout.tsx` (paleta + toaster + transición de contenido), `HandleInertiaRequests.php` (`flash`, `auth.user.role`), `types/index.ts`
- Eliminar: `pages/dashboard.tsx`, `components/nav-footer.tsx`

**Interfaces:**
- **Consume:** el Gate `manage-settings` (expuesto como `auth.can.manageSettings`), `QuoteRequest`.
- **Produce:** props del dashboard `{ stats: { newQuotes: number; quotesThisMonth: number }, recentQuotes: Array<{ id, name, suburb, service, created_at }> }`.

- [x] **Paso 1: tests que fallan** (en `AdminAccessTest`)

```php
public function test_dashboard_shows_quote_stats(): void
{
    \App\Models\QuoteRequest::factory()->count(3)->create();

    $this->actingAs(User::factory()->create(['role' => UserRole::Owner]))
        ->get('/admin')
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('admin/dashboard')
            ->where('stats.newQuotes', 3)
            ->has('recentQuotes', 3)
            ->where('auth.can.manageSettings', true));
}
```

  Crear `database/factories/QuoteRequestFactory.php` para soportarlo.
- [x] **Paso 2:** correr → FALLA.
- [x] **Paso 3: implementar.**
  - **Controlador:** `newQuotes` = estado `new`; `quotesThisMonth`; las últimas 5.
  - **Sidebar con la marca** (destello + MAIDORA en `font-display`, fondo `teal-night`). Grupos:
    - Overview → Dashboard.
    - Website → View site ↗.
    - Settings → Business (solo owner), Account.
  - **Encabezado:** breadcrumbs + botón "Search ⌘K".
  - **Paleta de comandos:** ir a cualquier ítem del menú, "View website", "Log out".
  - **Toaster** con colores de marca.
  - **Transición de contenido:** `m.div key={page.url}` con fadeUp de 0.35 s.
  - **Dashboard:**
    - Saludo en `font-display`.
    - 2 tarjetas de estadísticas.
    - Lista de cotizaciones recientes, con estado vacío ilustrado con el destello.
    - Accesos rápidos.
  - Instalar `cmdk` y `sonner`.
- [x] **Paso 4:** suite completa PASA; `npm run build` OK; revisión visual a 1440 y 375 px.

### Tarea 6: SSR

**Archivos:**
- Crear: `resources/js/lib/inertia.ts` (`resolveTitle`, `resolvePage`)
- Modificar: `resources/js/app.tsx`, `resources/js/ssr.jsx`, `HandleInertiaRequests.php` (`ziggy`), `components/site/sections/quote-section.tsx` (fecha mínima calculada en un effect)

- [x] **Paso 1:** compartir `ziggy` → `fn () => [...(new Ziggy)->toArray(), 'location' => $request->url()]`.
- [x] **Paso 2:** `ssr.jsx` define `global.route` usando `page.props.ziggy` y comparte `resolveTitle`.
- [x] **Paso 3:** `app.tsx` usa `hydrateRoot` si `el.hasChildNodes()`; si no, `createRoot`.
- [x] **Paso 4: verificación.**
  1. `npm run build:ssr`
  2. `php artisan inertia:start-ssr` (en segundo plano) y `php artisan serve`
  3. `curl -s http://127.0.0.1:8000/ | grep -c "Made Around Your Life"` → ≥1 (el H1 viene en el HTML)
  4. La consola del navegador no muestra errores de hidratación.
- [x] **Paso 5:** suite completa PASA (el SSR no se usa en los tests: el gateway cae a CSR sin el servidor).

### Tarea 7: Scroll suave y transiciones de página (sitio público)

**Archivos:**
- Crear: `components/site/smooth-scroll.tsx`, `components/site/page-transition.tsx`
- Modificar: `layouts/site-layout.tsx`, `components/site/site-header.tsx` (`lenis.stop/start` con el menú móvil), `resources/js/app.tsx` (montar `<PageTransition />` junto a `<App />`), `resources/css/app.css` (CSS de Lenis; quitar `scroll-behavior: smooth`)

**Interfaces:**
- **Produce:**
  - `useLenis(): Lenis | null`
  - `<PageTransition />`: escucha `router.on('start' | 'navigate' | 'finish')`. Solo actúa en visitas GET a rutas que no son `/admin` y cambian de ruta.

- [x] **Paso 1:** instalar `lenis`.
- [x] **Paso 2:** `SmoothScroll`:
  - Crea Lenis (`autoRaf: true`, `anchors: { offset: -96 }`) salvo con `prefers-reduced-motion`.
  - Lo destruye al desmontar.
  - Hace `scrollTo(0, { immediate: true })` en `router.on('navigate')`.
- [x] **Paso 3:** `PageTransition`, una máquina de estados `idle → covering → covered → revealing`:
  - Un panel `teal-deep` a pantalla completa entra con `clip-path` diagonal (0.45 s, `EASE_OUT`) con el `Sparkle` al centro.
  - Al terminar la cobertura y haberse navegado, sale con barrido hacia el lado opuesto.
  - Con movimiento reducido no hace nada.
  - `aria-hidden` y `pointer-events-none` mientras está inactivo.
- [x] **Paso 4: verificación manual.**
  - Navegar Home → servicio → Home: el panel cubre y descubre sin parpadeos.
  - Los enlaces ancla (#quote) hacen scroll suave con el desfase del header.
  - El menú móvil bloquea el scroll.
  - Con "reduce motion" no hay transición ni Lenis.
- [x] **Paso 5:** `npm run build` + suite completa PASA.

---

## Criterio de aceptación de la fase
- Solo el equipo entra a `/admin`; el registro no existe; el owner se crea por comando.
- El owner edita los datos del negocio y el footer y el schema los reflejan.
- Toda cotización queda en `quote_requests` y el email sale por la cola.
- La home llega renderizada en el HTML con el servidor SSR activo.
- El sitio público tiene scroll suave y transiciones de página que respetan "reduce motion".
- `php artisan test` en verde, `npm run build` y `npm run build:ssr` OK, sin errores nuevos de `tsc` ni de eslint en los archivos tocados.
