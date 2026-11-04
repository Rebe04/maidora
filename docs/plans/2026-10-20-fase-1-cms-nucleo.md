# Fase 1 — CMS núcleo: plan de implementación

> **Para quien ejecute:** usar superpowers:subagent-driven-development (recomendado) o superpowers:executing-plans, tarea por tarea. Los pasos usan checkboxes (`- [ ]`).
> El proyecto **no es un repositorio git**, así que los "checkpoints" reemplazan a los commits: correr toda la suite y el build antes de pasar a la siguiente tarea.

> **Estado (2026-10-21): ejecutado.** 112 tests en verde; `npm run build:ssr`, `tsc` y eslint OK; sitio público idéntico a la línea base (texto, meta, JSON-LD y capturas). Cada tarea pasó por un revisor y sus hallazgos se corrigieron.
>
> **Desvíos respecto de este documento:**
> - `services.asks_frequency` (booleano): el formulario de cotización mostraba "How often?" solo para el slug `regular`; ahora lo decide el servicio y se edita en el admin.
> - Tests: el contenido se siembra con `protected bool $seedContent = true;` (en `tests/TestCase.php`), porque `$seed` de `RefreshDatabase` solo siembra en la primera migración de la base en memoria.
> - La ruta comodín `{slug}` excluye los `ReservedSlugs` en su expresión regular (si no, `POST /register` respondía 405 en vez de 404).
> - Biblioteca de medios: límite de 10 MB (el `max_file_size` de Spatie por defecto) y máximo de 8000 px por lado, en lugar de 15 MB.
> - `faqs.show_on_prices` no se creó (llega con la página de precios, Fase 3).
> - La vista previa en vivo se muestra al lado del editor solo desde 1280 px; en pantallas menores se abre en otra pestaña.
> - `ContentSeeder` siembra cada tabla solo si está vacía (no recrea contenido que el dueño borró si se vuelve a correr).
> - Caché: los modelos invalidan con `DB::afterCommit`, `Page` solo cuando cambia lo publicado (no en cada autoguardado) y la conversión WebP en cola también invalida al terminar.

**Objetivo:** que todo el contenido actual salga de la base de datos y que el dueño lo edite desde `/admin`, sin que el sitio cambie de aspecto. El dueño podrá editar:
- Servicios.
- FAQs.
- Textos de la home.
- Zonas atendidas.
- Fotos.

La home tendrá borrador, vista previa en vivo, publicación e historial.

**Arquitectura:**
- **Contenido:** tablas `services`, `faqs` (+ `faq_service`), `service_areas`, `pages` (+ `page_revisions`), `redirects` y `assets` (con Spatie Media Library).
- **Lectura pública:** pasa por repositorios en `App\Content\*`, que guardan arrays en caché (`ContentCache`). Cualquier guardado de un modelo de contenido invalida la caché. `SiteContent` desaparece.
- **Rutas de servicios:** una ruta comodín `/{slug}`, registrada al final, resuelve el servicio. Si el slug no existe, busca una redirección 301 (se crea sola al cambiar un slug) y, si tampoco hay, responde 404.
- **Esquema de la home** (D1, campos por sección): vive en `App\Content\HomePage` (valores por defecto, reglas de validación e hidratación) y se espeja en `resources/js/types/content.ts` y en la configuración de campos del editor.
- **Vista previa en vivo:** un iframe con la home pública renderizada con el borrador, que recibe el contenido del formulario por `postMessage`.

**Stack:** Laravel 12, Inertia 2, React 19, Tailwind v4, Motion 13, shadcn/ui (Radix). Dependencias nuevas:
- `spatie/laravel-medialibrary` ^11.
- `@dnd-kit/core`, `@dnd-kit/sortable` y `@dnd-kit/utilities`.
- `@radix-ui/react-switch`.

**Spec:** `docs/plans/2026-10-20-maidora-v2-plan.md` (§7.1–§7.4, §8.2, §8.4, §9 Fase 1, decisiones D1 y D6 de §11).

## Restricciones globales
- **Idioma:**
  - UI del admin, mensajes de validación y flashes: **inglés** (D6).
  - Código y comentarios: inglés.
  - Este documento: español.
- **Diseño:** se usan solo los tokens de marca de `resources/css/app.css`:
  - Colores: `teal`, `teal-deep`, `teal-night`, `mint`, `ink`, `ink-soft`, `linen`, `paper`, `sand`, `line`.
  - Fuentes: `font-display` y `font-sans`.
  - El destello `Sparkle`.
  - No se introducen colores nuevos.
- **Movimiento:** solo vía `resources/js/components/site/motion.tsx`.
- **"Se ve idéntico":**
  - El sitio público no cambia ni un píxel en esta fase.
  - La Tarea 1 toma capturas de línea base y la Tarea 10 las compara.
- **Edición protegida (D1):**
  - El dueño edita textos, listas, fotos y la visibilidad de algunas secciones.
  - Nunca edita clases, colores, destinos de los CTA ni el orden de las secciones de la home. El orden llega en la Fase 2, cuando la home nueva fije sus secciones.
- **Borradores y revisiones:** aplican a **Pages** (en esta fase, la Home). Servicios y FAQs usan `is_published`; las zonas usan `is_serviced`.
- **Roles:**
  - `owner` y `editor` crean, editan y publican contenido.
  - **Solo `owner` borra** (Gate `delete-content`).
  - Settings sigue siendo solo del owner.
- **Base de datos portable:** MySQL en desarrollo y SQLite en tests. Nada de funciones propias de un motor; los JSON se leen en PHP.
- **Caché:**
  - Todo contenido público se lee con `ContentCache::remember()`.
  - Los modelos de contenido llaman a `ContentCache::flush()` en `saved` y `deleted`.
  - Los cambios en tablas pivote invalidan la caché explícitamente.
- **Tests:** PHPUnit (`php artisan test`) con SQLite en memoria. El contenido inicial se carga con `ContentSeeder`.
- **Fuera de alcance** (Fase 2 o 3, no adelantar):
  - Cuerpo enriquecido del servicio (Tiptap).
  - "Qué incluye por habitación".
  - Antes/después.
  - Recorte manual (react-easy-crop). En esta fase hay punto focal.
  - AVIF.
  - Reordenar secciones de la home.
  - Pages distintas de Home.
  - Comprobador público de suburbio.
  - Activity log.
  - Microcopy de interfaz que queda en código: etiquetas y mensajes del formulario de cotización, "Ideal for", migas de pan, la PlanCard de ejemplo, las etiquetas del mapa, el bloque "More from Maidora" de la página de servicio, y la navegación y el texto del footer.

---

## Mapa de archivos

| Archivo | Responsabilidad |
|---|---|
| `database/migrations/2026_10_21_000001_create_services_table.php` | Tabla `services` |
| `database/migrations/2026_10_21_000002_create_faqs_table.php` | `faqs` + pivote `faq_service` con orden |
| `database/migrations/2026_10_21_000003_create_service_areas_table.php` | `service_areas` |
| `database/migrations/2026_10_21_000004_create_redirects_table.php` | `redirects` (301 automáticas) |
| `database/migrations/2026_10_21_000005_create_pages_tables.php` | `pages` + `page_revisions` |
| `database/migrations/2026_10_21_000006_create_media_table.php` | Tabla de Spatie (publicada) |
| `database/migrations/2026_10_21_000007_create_assets_table.php` | `assets` + `services.image_asset_id` + `pages.og_image_id` |
| `app/Enums/ServiceIcon.php`, `app/Enums/Region.php` | Íconos permitidos y regiones de Adelaide |
| `app/Models/{Service,Faq,ServiceArea,Redirect,Page,PageRevision,Asset}.php` | Modelos de contenido |
| `app/Support/ContentCache.php` | Caché versionada del contenido público |
| `app/Support/StructuredData.php` | JSON-LD (reemplaza los métodos de schema de `SiteContent`) |
| `app/Support/Settings.php` | + `publicContact()` |
| `app/Content/HomePage.php` | Esquema de la home: valores por defecto, reglas, hidratación y secciones ocultables |
| `app/Content/ReservedSlugs.php` | Slugs de primer nivel que un servicio no puede usar |
| `app/Content/{ServiceRepository,FaqRepository,PageRepository}.php` | Lectura pública cacheada |
| `app/Rules/AssetHasAltText.php` | Las imágenes elegidas deben tener texto alternativo |
| `app/Http/Controllers/PageController.php` | Home, servicio (comodín + redirecciones) |
| `app/Http/Controllers/Admin/{ServiceController,FaqController,ServiceAreaController,AssetController,HomePageController}.php` | Admin |
| `app/Http/Requests/Admin/{ServiceRequest,FaqRequest,ServiceAreaRequest,UpdateAssetRequest}.php` | Validación |
| `database/seeders/ContentSeeder.php` + `database/seeders/content/{services,faqs,service-areas}.php` | Contenido actual → base de datos |
| `routes/web.php`, `routes/admin.php` | Rutas comodín y del admin |
| `resources/views/app.blade.php` | `og:image`, `robots noindex` en la vista previa |
| `resources/js/types/{site,content,media}.ts` | Tipos públicos |
| `resources/js/components/site/sections/*`, `pages/home.tsx`, `pages/service.tsx` | Leen el contenido de las props |
| `resources/js/components/site/{site-image.tsx,preview.ts}` | `<SiteImage>` y `usePreviewContent()` |
| `resources/js/lib/http.ts` | `getJson` / `postForm` con XSRF (no hay axios) |
| `resources/js/hooks/{use-unsaved-changes,use-save-shortcut}.ts` | Aviso de cambios sin guardar, Ctrl/⌘+S |
| `resources/js/components/ui/{textarea,switch}.tsx` | Primitivos shadcn que faltan |
| `resources/js/components/admin/{page-header,form-section,sortable,list-field,repeater-field,seo-fields,icon-picker,faq-picker,image-field,media-picker,focal-point-picker,section-form,home-fields}.tsx/ts` | Piezas del editor |
| `resources/js/pages/admin/{services/index,services/edit,faqs/index,service-areas/index,media/index,pages/home}.tsx` | Pantallas del admin |
| Eliminados | `app/Support/SiteContent.php`, las 4 rutas fijas de servicios, `QuoteRequest::SERVICES`, `ServiceSlug` (TS) |

---

### Tarea 1: Modelos de contenido y seeder con el contenido actual

**Archivos:**
- Crear: migraciones `000001`–`000004`, `app/Enums/ServiceIcon.php`, `app/Enums/Region.php`, `app/Models/{Service,Faq,ServiceArea,Redirect}.php`, `app/Support/ContentCache.php`, `database/factories/{ServiceFactory,FaqFactory,ServiceAreaFactory}.php`, `database/seeders/ContentSeeder.php`, `database/seeders/content/{services,faqs,service-areas}.php`, `tests/Feature/Content/ContentModelsTest.php`
- Modificar: `database/seeders/DatabaseSeeder.php` (llama a `ContentSeeder`), `tests/TestCase.php` (helpers `owner()` / `editor()`)

**Interfaces:**
- **Produce:**
  - `ContentCache::remember(string $key, Closure $callback): mixed` y `ContentCache::flush(): void`.
  - `Service`:
    - Scopes `published()` y `ordered()`.
    - `path(): string` (`'/'.$slug`).
    - `faqs(): BelongsToMany`, ordenada por `faq_service.sort_order`.
    - `toPublicArray(): array`, con las claves `id, slug, path, title, shortTitle, heading, tag, summary, cta, icon, highlights, seoTitle, metaDescription, faqs`.
  - `Faq`: scopes `published()` y `ordered()`, `services(): BelongsToMany`, `toPublicArray(): array{question: string, answer: string}`.
  - `ServiceArea` con `region` casteado a `Region`.
  - `Redirect::record(string $from, string $to): void`.
  - `ServiceIcon`: valores `repeat`, `calendar-check`, `key-round`, `party-popper`, `sparkles`, `house`, `building-2`, `leaf`, `sofa`, `shower-head`.
  - `Region`: `north`, `east`, `south`, `west` y `central`, con `label()`.
  - `TestCase::owner(): User` y `TestCase::editor(): User`.

- [x] **Paso 0: línea base visual.**
  1. Con `composer run dev` levantado, tomar capturas de página completa de `/` y `/regular-house-cleaning-adelaide`, a 375 y a 1440 px de ancho, con `prefers-reduced-motion: reduce` para que no haya animaciones a medias.
  2. Guardarlas en `storage/app/baseline/{home,service}-{375,1440}.png`.
  3. Se comparan en la Tarea 10.

- [x] **Paso 1: helpers de test.** En `tests/TestCase.php`:

```php
protected function owner(): \App\Models\User
{
    return \App\Models\User::factory()->create(['role' => \App\Enums\UserRole::Owner]);
}

protected function editor(): \App\Models\User
{
    return \App\Models\User::factory()->create(['role' => \App\Enums\UserRole::Editor]);
}
```

- [x] **Paso 2: tests que fallan** (`tests/Feature/Content/ContentModelsTest.php`).

```php
<?php

namespace Tests\Feature\Content;

use App\Enums\ServiceIcon;
use App\Models\Faq;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Support\ContentCache;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_loads_the_current_site_content(): void
    {
        $this->seed(ContentSeeder::class);

        $this->assertSame([
            'regular-house-cleaning-adelaide',
            'once-off-cleaning-adelaide',
            'move-in-move-out-cleaning-adelaide',
            'event-cleaning-adelaide',
        ], Service::ordered()->pluck('slug')->all());

        $regular = Service::firstWhere('slug', 'regular-house-cleaning-adelaide');
        $this->assertTrue($regular->is_published);
        $this->assertSame(ServiceIcon::Repeat, $regular->icon);
        $this->assertSame('Regular cleaning', $regular->short_title);
        $this->assertSame('Regular House Cleaning Adelaide | Maidora Cleaning Services', $regular->seo_title);
        $this->assertSame([
            'Can I book weekly or fortnightly cleaning?',
            'What is included in a regular house clean?',
            'Do I need to be home during the cleaning?',
        ], $regular->faqs->pluck('question')->all());

        $this->assertSame(9, Faq::published()->where('show_on_home', true)->count());
        $this->assertSame('How much does house cleaning cost in Adelaide?', Faq::ordered()->first()->question);
        $this->assertGreaterThan(0, ServiceArea::count());
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(ContentSeeder::class);
        $this->seed(ContentSeeder::class);

        $this->assertSame(4, Service::count());
        $this->assertSame(9, Faq::count());
        $this->assertSame(3, Service::firstWhere('slug', 'event-cleaning-adelaide')->faqs()->count());
    }

    public function test_public_array_falls_back_to_generated_seo_fields(): void
    {
        $service = Service::factory()->create([
            'heading' => 'Window Cleaning in Adelaide',
            'summary' => str_repeat('Sparkling windows. ', 20),
            'seo_title' => null,
            'meta_description' => null,
        ]);

        $public = $service->toPublicArray();

        $this->assertSame('Window Cleaning in Adelaide | Maidora Cleaning Services', $public['seoTitle']);
        $this->assertLessThanOrEqual(158, mb_strlen($public['metaDescription']));
        $this->assertSame('/'.$service->slug, $public['path']);
    }

    public function test_public_array_only_includes_published_faqs_in_pivot_order(): void
    {
        $service = Service::factory()->create();
        $first = Faq::factory()->create(['question' => 'First?']);
        $hidden = Faq::factory()->create(['question' => 'Hidden?', 'is_published' => false]);
        $second = Faq::factory()->create(['question' => 'Second?']);
        $service->faqs()->attach([$second->id => ['sort_order' => 2], $hidden->id => ['sort_order' => 1], $first->id => ['sort_order' => 0]]);

        $this->assertSame(['First?', 'Second?'], array_column($service->fresh()->toPublicArray()['faqs'], 'question'));
    }

    public function test_changing_a_slug_records_redirects_without_chains_or_loops(): void
    {
        $service = Service::factory()->create(['slug' => 'a']);

        $service->update(['slug' => 'b']);
        $service->update(['slug' => 'c']);

        $this->assertDatabaseHas('redirects', ['from_path' => '/a', 'to_path' => '/c']);
        $this->assertDatabaseHas('redirects', ['from_path' => '/b', 'to_path' => '/c']);

        $service->update(['slug' => 'a']);

        $this->assertDatabaseMissing('redirects', ['from_path' => '/a']);
        $this->assertDatabaseHas('redirects', ['from_path' => '/b', 'to_path' => '/a']);
        $this->assertDatabaseHas('redirects', ['from_path' => '/c', 'to_path' => '/a']);
    }

    public function test_saving_content_flushes_the_content_cache(): void
    {
        $this->assertSame('old', ContentCache::remember('probe', fn () => 'old'));

        Faq::factory()->create();

        $this->assertSame('new', ContentCache::remember('probe', fn () => 'new'));
    }
}
```

- [x] **Paso 3:** correr `php artisan test --filter=ContentModelsTest` → FALLA (las clases no existen).

- [x] **Paso 4: migraciones.**

```php
// 2026_10_21_000001_create_services_table.php
Schema::create('services', function (Blueprint $table) {
    $table->id();
    $table->string('slug')->unique();
    $table->string('title');
    $table->string('short_title', 40);
    $table->string('heading');
    $table->string('tag', 60);
    $table->text('summary');
    $table->string('cta', 60);
    $table->json('highlights');
    $table->string('icon', 40);
    $table->string('seo_title')->nullable();
    $table->string('meta_description', 320)->nullable();
    $table->unsignedInteger('sort_order')->default(0);
    $table->boolean('is_published')->default(false);
    $table->timestamps();
});

// 2026_10_21_000002_create_faqs_table.php
Schema::create('faqs', function (Blueprint $table) {
    $table->id();
    $table->string('question');
    $table->text('answer');
    $table->unsignedInteger('sort_order')->default(0);
    $table->boolean('is_published')->default(true);
    $table->boolean('show_on_home')->default(false);
    $table->timestamps();
});
Schema::create('faq_service', function (Blueprint $table) {
    $table->foreignId('faq_id')->constrained()->cascadeOnDelete();
    $table->foreignId('service_id')->constrained()->cascadeOnDelete();
    $table->unsignedInteger('sort_order')->default(0);
    $table->primary(['faq_id', 'service_id']);
});

// 2026_10_21_000003_create_service_areas_table.php
Schema::create('service_areas', function (Blueprint $table) {
    $table->id();
    $table->string('suburb', 60);
    $table->char('postcode', 4);
    $table->string('region', 10);
    $table->boolean('is_serviced')->default(true);
    $table->timestamps();
    $table->unique(['suburb', 'postcode']);
});

// 2026_10_21_000004_create_redirects_table.php
Schema::create('redirects', function (Blueprint $table) {
    $table->id();
    $table->string('from_path')->unique();
    $table->string('to_path');
    $table->unsignedSmallInteger('status_code')->default(301);
    $table->timestamps();
});
```

- [x] **Paso 5: caché, enums y modelos.**

```php
<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Public content is cached forever under a version number; any content save
 * bumps the version, so every page sees fresh content on its next request.
 */
class ContentCache
{
    private const VERSION_KEY = 'content:version';

    public static function remember(string $key, Closure $callback): mixed
    {
        return Cache::rememberForever('content:'.self::version().':'.$key, $callback);
    }

    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, self::version() + 1);
    }

    private static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 0);
    }
}
```

```php
<?php

namespace App\Enums;

/** Icons a service can use; the React side maps each value to a lucide icon. */
enum ServiceIcon: string
{
    case Repeat = 'repeat';
    case CalendarCheck = 'calendar-check';
    case KeyRound = 'key-round';
    case PartyPopper = 'party-popper';
    case Sparkles = 'sparkles';
    case House = 'house';
    case Building = 'building-2';
    case Leaf = 'leaf';
    case Sofa = 'sofa';
    case ShowerHead = 'shower-head';
}
```

```php
<?php

namespace App\Enums;

enum Region: string
{
    case North = 'north';
    case East = 'east';
    case South = 'south';
    case West = 'west';
    case Central = 'central';

    public function label(): string
    {
        return match ($this) {
            self::North => 'Northern suburbs',
            self::East => 'Eastern suburbs',
            self::South => 'Southern suburbs',
            self::West => 'Western suburbs',
            self::Central => 'City & inner suburbs',
        };
    }
}
```

`app/Models/Service.php`:

```php
<?php

namespace App\Models;

use App\Enums\ServiceIcon;
use App\Support\ContentCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Service extends Model
{
    /** @use HasFactory<\Database\Factories\ServiceFactory> */
    use HasFactory;

    protected $fillable = [
        'slug', 'title', 'short_title', 'heading', 'tag', 'summary', 'cta', 'highlights', 'icon',
        'seo_title', 'meta_description', 'sort_order', 'is_published',
    ];

    protected function casts(): array
    {
        return [
            'highlights' => 'array',
            'icon' => ServiceIcon::class,
            'is_published' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Service $service) {
            if ($service->isDirty('slug')) {
                Redirect::record('/'.$service->getOriginal('slug'), '/'.$service->slug);
            }
        });
        static::saved(fn () => ContentCache::flush());
        static::deleted(fn () => ContentCache::flush());
    }

    public function faqs(): BelongsToMany
    {
        return $this->belongsToMany(Faq::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    public function path(): string
    {
        return '/'.$this->slug;
    }

    /**
     * The shape the public React pages expect (camelCase, SEO fallbacks applied).
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'path' => $this->path(),
            'title' => $this->title,
            'shortTitle' => $this->short_title,
            'heading' => $this->heading,
            'tag' => $this->tag,
            'summary' => $this->summary,
            'cta' => $this->cta,
            'icon' => $this->icon->value,
            'highlights' => $this->highlights,
            'seoTitle' => $this->seo_title ?: "{$this->heading} | Maidora Cleaning Services",
            'metaDescription' => $this->meta_description ?: Str::limit($this->summary, 155),
            'faqs' => $this->faqs->where('is_published', true)->values()->map(fn (Faq $faq) => $faq->toPublicArray())->all(),
        ];
    }
}
```

`app/Models/Faq.php`: `$fillable = ['question', 'answer', 'sort_order', 'is_published', 'show_on_home']`, con casts booleanos. Lleva los mismos scopes `published()` y `ordered()` y los mismos hooks `saved` y `deleted` → `ContentCache::flush()`. Además:

```php
public function services(): BelongsToMany
{
    return $this->belongsToMany(Service::class)->withPivot('sort_order');
}

/** @return array{question: string, answer: string} */
public function toPublicArray(): array
{
    return ['question' => $this->question, 'answer' => $this->answer];
}
```

`app/Models/ServiceArea.php`: `$fillable = ['suburb', 'postcode', 'region', 'is_serviced']`, con casts `region => Region::class` e `is_serviced => 'boolean'`. Sin hooks de caché, porque en esta fase no hay lectura pública.

`app/Models/Redirect.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Redirect extends Model
{
    protected $fillable = ['from_path', 'to_path', 'status_code'];

    /** Point `$from` at `$to`, keeping every old URL one hop away from a live page. */
    public static function record(string $from, string $to): void
    {
        // The destination is a live page again, so it must not redirect anywhere.
        static::query()->where('from_path', $to)->delete();
        // Old URLs that pointed at `$from` now go straight to `$to`.
        static::query()->where('to_path', $from)->update(['to_path' => $to]);
        static::query()->updateOrCreate(['from_path' => $from], ['to_path' => $to, 'status_code' => 301]);
    }
}
```

Factories:
- `ServiceFactory`: `slug` = `fake()->unique()->slug(3)`, `title`, `short_title` (≤ 40), `heading`, `tag`, `summary`, `cta`, `highlights` = 3 frases, `icon` = `ServiceIcon::Sparkles`, `sort_order` = 0, `is_published` = true.
- `FaqFactory`: `question` (oración con "?"), `answer`, `is_published` = true, `show_on_home` = true.
- `ServiceAreaFactory`: `suburb` = `fake()->unique()->city()`, `postcode` = `fake()->numerify('5###')`, `region` = `Region::East`.

- [x] **Paso 6: datos del seeder.**
  - `database/seeders/content/services.php` devuelve los 4 servicios con el texto **exacto** del `SiteContent::services()` actual (title, heading, tag, summary, cta, seoTitle → `seo_title`, metaDescription → `meta_description`, highlights).
  - Se quitan `path` y `faqs`.
  - Se agregan los campos de esta tabla:

| Slug viejo | `slug` nuevo | `short_title` | `icon` | `faq_questions` (en este orden) |
|---|---|---|---|---|
| regular | `regular-house-cleaning-adelaide` | Regular cleaning | repeat | "Can I book weekly or fortnightly cleaning?", "What is included in a regular house clean?", "Do I need to be home during the cleaning?" |
| once-off | `once-off-cleaning-adelaide` | Once-off clean | calendar-check | "How much does house cleaning cost in Adelaide?", "Can I arrange only one cleaning appointment?", "Do I need to be home during the cleaning?" |
| move | `move-in-move-out-cleaning-adelaide` | Move-in / move-out | key-round | "Does Maidora provide move-out cleaning?", "Do you guarantee the return of my rental bond?", "Do I need to be home during the cleaning?" |
| event | `event-cleaning-adelaide` | Event cleaning | party-popper | "Can Maidora clean before or after an event?", "How much does house cleaning cost in Adelaide?", "Do I need to be home during the cleaning?" |

  Ejemplo de una entrada completa (las otras tres siguen la misma forma, con su texto de `SiteContent`):

```php
[
    'slug' => 'regular-house-cleaning-adelaide',
    'title' => 'Regular Domestic Cleaning',
    'short_title' => 'Regular cleaning',
    'heading' => 'Regular House Cleaning in Adelaide',
    'tag' => 'Weekly or fortnightly',
    'summary' => 'Enjoy a consistently clean and comfortable home with weekly or fortnightly cleaning. We’ll focus on the rooms and tasks that matter most to your household, creating a practical routine that helps keep your home under control.',
    'cta' => 'Explore Regular Cleaning',
    'icon' => 'repeat',
    'seo_title' => 'Regular House Cleaning Adelaide | Maidora Cleaning Services',
    'meta_description' => 'Weekly or fortnightly house cleaning in Adelaide, focused on the rooms and tasks that matter most to your household. Request a tailored quote from Maidora.',
    'highlights' => [
        'Weekly or fortnightly visits',
        'Focus on the rooms and tasks you choose',
        'A practical routine that keeps your home under control',
    ],
    'faq_questions' => [
        'Can I book weekly or fortnightly cleaning?',
        'What is included in a regular house clean?',
        'Do I need to be home during the cleaning?',
    ],
],
```

  - `content/faqs.php` devuelve las 9 FAQs de `SiteContent::faqs()`, en el mismo orden y con el texto exacto, como `['question' => …, 'answer' => …]`.
  - `content/service-areas.php` es una **lista provisoria** que el cliente confirmará (§10 del plan v2). Formato `['suburb', 'postcode', 'region']`:
    - central: Adelaide 5000, North Adelaide 5006.
    - east: Norwood 5067, Kensington 5068, Burnside 5066, Magill 5072, Campbelltown 5074.
    - south: Unley 5061, Glenelg 5045, Marion 5043, Brighton 5048, Morphett Vale 5162.
    - west: Henley Beach 5022, West Lakes 5021, Woodville 5011, Port Adelaide 5015.
    - north: Prospect 5082, Mawson Lakes 5095, Salisbury 5108, Golden Grove 5125.

- [x] **Paso 7: `ContentSeeder`** (idempotente: se puede correr en producción).

```php
<?php

namespace Database\Seeders;

use App\Models\Faq;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Support\ContentCache;
use Illuminate\Database\Seeder;

class ContentSeeder extends Seeder
{
    public function run(): void
    {
        foreach (require __DIR__.'/content/faqs.php' as $index => $faq) {
            Faq::firstOrCreate(['question' => $faq['question']], [
                'answer' => $faq['answer'],
                'sort_order' => $index,
                'show_on_home' => true,
            ]);
        }

        foreach (require __DIR__.'/content/services.php' as $index => $data) {
            $questions = $data['faq_questions'];
            unset($data['faq_questions']);

            $service = Service::firstOrCreate(['slug' => $data['slug']], [...$data, 'sort_order' => $index, 'is_published' => true]);

            if ($service->wasRecentlyCreated) {
                $ids = Faq::whereIn('question', $questions)->pluck('id', 'question');
                $service->faqs()->sync(collect($questions)->mapWithKeys(fn (string $q, int $i) => [$ids[$q] => ['sort_order' => $i]])->all());
            }
        }

        foreach (require __DIR__.'/content/service-areas.php' as [$suburb, $postcode, $region]) {
            ServiceArea::firstOrCreate(['suburb' => $suburb, 'postcode' => $postcode], ['region' => $region]);
        }

        ContentCache::flush();
    }
}
```

  `DatabaseSeeder::run()` agrega `$this->call(ContentSeeder::class);` y conserva el usuario de prueba.

- [x] **Paso 8:** `php artisan test --filter=ContentModelsTest` → PASA.
- [x] **Paso 9: checkpoint.** `php artisan test` en verde. `SiteContent` todavía existe y el sitio no cambia.

---

### Tarea 2: Páginas con esquema, borrador y revisiones

**Archivos:**
- Crear: migración `000005`, `app/Models/{Page,PageRevision}.php`, `app/Content/HomePage.php`, `app/Content/PageRepository.php`, `tests/Feature/Content/PageModelTest.php`
- Modificar: `ContentSeeder` (crea la página `home` con los valores por defecto)

**Interfaces:**
- **Consume:** `ContentCache`.
- **Produce:**
  - `HomePage::KEY = 'home'`.
  - `HomePage::HIDEABLE = ['ticker', 'approach', 'scope', 'final_cta']`.
  - `HomePage::SEO_DEFAULTS = ['title' => …, 'description' => …]`.
  - `HomePage::defaults(): array`.
  - `HomePage::rules(bool $draft = false): array`, con claves prefijadas `content.`.
  - `HomePage::hydrate(?array $stored): array`.
  - `Page::home(): Page` (firstOrCreate).
  - `Page::saveDraft(array $content, User $by): void`.
  - `Page::publish(User $by): void`.
  - `Page::discardDraft(): void`.
  - `Page::restore(PageRevision $revision, User $by): void`.
  - `Page::revisions(): HasMany` y `Page::editor(): BelongsTo` (`updated_by`).
  - `Page::MAX_REVISIONS = 30`.
  - `PageRepository::home(): array` (publicada e hidratada, cacheada).
  - `PageRepository::homeDraft(): array` (borrador o publicada, sin caché).
  - `PageRepository::homeSeo(): array{title: string, description: string}`.
  - `PageRepository::SHARED_BLOCKS = ['ticker', 'scope', 'steps', 'quote', 'faqs', 'final_cta']` y `PageRepository::sharedBlocks(): array`.

- [x] **Paso 1: tests que fallan** (`tests/Feature/Content/PageModelTest.php`).

```php
<?php

namespace Tests\Feature\Content;

use App\Content\HomePage;
use App\Content\PageRepository;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class PageModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_satisfy_the_publish_rules(): void
    {
        $validator = Validator::make(['content' => HomePage::defaults()], HomePage::rules());

        $this->assertTrue($validator->passes(), json_encode($validator->errors()->all()));
    }

    public function test_every_default_field_has_a_rule(): void
    {
        $rules = HomePage::rules();

        foreach (HomePage::defaults() as $section => $fields) {
            foreach ($fields as $field => $value) {
                $this->assertArrayHasKey("content.{$section}.{$field}", $rules);

                if (is_array($value) && isset($value[0]) && is_array($value[0])) {
                    foreach (array_keys($value[0]) as $itemKey) {
                        $this->assertArrayHasKey("content.{$section}.{$field}.*.{$itemKey}", $rules);
                    }
                }
            }
        }
    }

    public function test_only_hideable_sections_have_a_visibility_flag(): void
    {
        foreach (HomePage::defaults() as $section => $fields) {
            $this->assertSame(in_array($section, HomePage::HIDEABLE, true), array_key_exists('visible', $fields), $section);
        }
    }

    public function test_hydrate_fills_gaps_keeps_lists_whole_and_drops_unknown_keys(): void
    {
        $content = HomePage::hydrate([
            'ticker' => ['items' => ['Only one']],
            'hero' => ['title' => null, 'visible' => false, 'rogue' => 'x'],
            'unknown' => ['a' => 'b'],
        ]);

        $this->assertSame(['Only one'], $content['ticker']['items']);
        $this->assertTrue($content['ticker']['visible']);
        $this->assertSame('', $content['hero']['title']);
        $this->assertArrayNotHasKey('visible', $content['hero']);
        $this->assertArrayNotHasKey('rogue', $content['hero']);
        $this->assertArrayNotHasKey('unknown', $content);
        $this->assertSame(HomePage::defaults()['why'], $content['why']);
    }

    public function test_draft_rules_allow_empty_fields_but_publish_rules_do_not(): void
    {
        $content = HomePage::defaults();
        $content['hero']['title'] = '';

        $this->assertTrue(Validator::make(['content' => $content], HomePage::rules(draft: true))->passes());
        $this->assertFalse(Validator::make(['content' => $content], HomePage::rules())->passes());
    }

    public function test_publishing_moves_the_draft_live_and_records_a_revision(): void
    {
        $user = $this->editor();
        $page = Page::home();
        $draft = HomePage::defaults();
        $draft['hero']['title'] = 'Fresh homes, lighter weeks,';

        $this->assertSame(HomePage::defaults()['hero']['title'], app(PageRepository::class)->home()['hero']['title']);

        $page->saveDraft($draft, $user);
        $this->assertSame(HomePage::defaults()['hero']['title'], app(PageRepository::class)->home()['hero']['title']);
        $this->assertSame('Fresh homes, lighter weeks,', app(PageRepository::class)->homeDraft()['hero']['title']);

        $page->publish($user);

        $page->refresh();
        $this->assertNull($page->draft_content);
        $this->assertNotNull($page->published_at);
        $this->assertSame('Fresh homes, lighter weeks,', app(PageRepository::class)->home()['hero']['title']);
        $this->assertSame(1, $page->revisions()->count());
        $this->assertSame($user->id, $page->revisions()->first()->user_id);
    }

    public function test_publishing_without_a_draft_does_nothing(): void
    {
        $page = Page::home();

        $page->publish($this->editor());

        $this->assertSame(0, $page->revisions()->count());
    }

    public function test_restoring_a_revision_loads_it_into_the_draft(): void
    {
        $user = $this->editor();
        $page = Page::home();
        $old = HomePage::defaults();
        $old['hero']['tagline'] = 'Old tagline';
        $page->saveDraft($old, $user);
        $page->publish($user);
        $revision = $page->revisions()->first();

        $new = HomePage::defaults();
        $new['hero']['tagline'] = 'New tagline';
        $page->saveDraft($new, $user);
        $page->publish($user);

        $page->restore($revision, $user);

        $this->assertSame('Old tagline', $page->fresh()->draft_content['hero']['tagline']);
        $this->assertSame('New tagline', app(PageRepository::class)->home()['hero']['tagline']);
    }

    public function test_only_the_latest_revisions_are_kept(): void
    {
        $user = $this->editor();
        $page = Page::home();

        foreach (range(1, Page::MAX_REVISIONS + 3) as $i) {
            $content = HomePage::defaults();
            $content['hero']['tagline'] = "Tagline {$i}";
            $page->saveDraft($content, $user);
            $page->publish($user);
        }

        $this->assertSame(Page::MAX_REVISIONS, $page->revisions()->count());
        $this->assertSame('Tagline '.(Page::MAX_REVISIONS + 3), $page->revisions()->latest('id')->first()->content['hero']['tagline']);
    }

    public function test_shared_blocks_are_the_published_home_sections(): void
    {
        $blocks = app(PageRepository::class)->sharedBlocks();

        $this->assertSame(PageRepository::SHARED_BLOCKS, array_keys($blocks));
        $this->assertSame(HomePage::defaults()['steps'], $blocks['steps']);
    }
}
```

- [x] **Paso 2:** correr → FALLA.

- [x] **Paso 3: migración** `2026_10_21_000005_create_pages_tables.php`.

```php
Schema::create('pages', function (Blueprint $table) {
    $table->id();
    $table->string('key')->unique();
    $table->string('title');
    $table->json('content')->nullable();
    $table->json('draft_content')->nullable();
    $table->string('seo_title')->nullable();
    $table->string('meta_description', 320)->nullable();
    $table->timestamp('published_at')->nullable();
    $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamps();
});
Schema::create('page_revisions', function (Blueprint $table) {
    $table->id();
    $table->foreignId('page_id')->constrained()->cascadeOnDelete();
    $table->json('content');
    $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
    $table->timestamp('created_at')->nullable();
});
```

- [x] **Paso 4: `App\Content\HomePage`.** Los valores por defecto son el texto **exacto** que hoy está en `pages/home.tsx` y en las secciones.

```php
<?php

namespace App\Content;

/**
 * The editable schema of the home page (D1: structured fields per section).
 * Mirrored by `resources/js/types/content.ts` and the editor's field config
 * in `resources/js/components/admin/home-fields.ts`; change all three together.
 */
class HomePage
{
    public const KEY = 'home';

    /** Sections the owner may hide. The rest are targets of header links or CTAs. */
    public const HIDEABLE = ['ticker', 'approach', 'scope', 'final_cta'];

    public const SEO_DEFAULTS = [
        'title' => 'House Cleaning Adelaide | Maidora Cleaning Services',
        'description' => 'Looking for reliable house cleaning in Adelaide? Maidora offers regular, once-off, move-in/out and event cleaning. Request a tailored quote today.',
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function defaults(): array
    {
        return [
            'hero' => [
                'eyebrow' => 'Domestic Cleaning Services Across Adelaide',
                'title' => 'House Cleaning in Adelaide,',
                'title_emphasis' => 'Made Around Your Life',
                'tagline' => 'A cleaner home. A lighter week. More time for everything else.',
                'intro' => 'Maidora provides reliable domestic cleaning across Adelaide, including regular house cleaning, once-off cleaning, move-in and move-out cleaning, and event cleaning—all tailored to your home, schedule and priorities.',
                'primary_cta' => 'Get a Tailored Quote',
                'secondary_cta' => 'Explore Our Services',
                'badges' => ['Regular and once-off options', 'Clear cleaning scope', 'Adelaide metropolitan service'],
            ],
            'ticker' => [
                'visible' => true,
                'items' => ['Regular cleaning', 'Once-off cleaning', 'Move-in & move-out cleaning', 'Event cleaning', 'Across metropolitan Adelaide'],
            ],
            'approach' => [
                'visible' => true,
                'eyebrow' => 'Our approach',
                'title' => 'A Clean Home Should Give You Time Back',
                'quote' => 'Home should be where you relax—not where you spend every spare hour cleaning.',
                'body' => 'Maidora helps Adelaide households maintain cleaner, more comfortable homes without adding more pressure to their week. Whether you need ongoing help or support for a particular occasion, we’ll create a cleaning plan that reflects what matters most to you.',
                'not_list' => ['No confusing packages.', 'No unnecessary extras.'],
                'promise' => 'Just the right cleaning service for your home.',
                'cta' => 'Find the Right Cleaning Service',
            ],
            'services' => [
                'eyebrow' => 'Our services',
                'title' => 'Domestic Cleaning Services Across Adelaide',
                'intro' => 'From everyday upkeep to life’s bigger transitions, Maidora offers flexible home cleaning services designed for real households and real schedules.',
                'help_title' => 'Not Sure Which Service You Need?',
                'help_body' => 'Tell us about your home and what you would like cleaned. We’ll help you select the most suitable Maidora service.',
                'help_cta' => 'Help Me Choose',
            ],
            'scope' => [
                'visible' => true,
                'eyebrow' => 'What’s included',
                'title' => 'Thoughtful Cleaning, Room by Room',
                'service_title' => 'What Your Clean Can Include',
                'intro' => 'Every Maidora service is tailored to the agreed cleaning scope. Depending on your chosen service, common cleaning tasks may include the items on this list.',
                'promise' => 'You’ll know what is included before your cleaning appointment begins.',
                'cta' => 'Request a Cleaning Quote',
                'card_title' => 'Cleaning scope',
                'card_note' => 'Agreed with you before each service',
                'tasks' => [
                    ['task' => 'Kitchen surfaces and accessible appliance exteriors', 'area' => 'Kitchen'],
                    ['task' => 'Bathroom, shower, bath and toilet cleaning', 'area' => 'Bathrooms'],
                    ['task' => 'Dusting accessible surfaces', 'area' => 'Throughout'],
                    ['task' => 'Vacuuming carpets and rugs', 'area' => 'Floors'],
                    ['task' => 'Mopping hard floors', 'area' => 'Floors'],
                    ['task' => 'Bedroom and living-area cleaning', 'area' => 'Bedrooms & living'],
                    ['task' => 'General tidying of agreed areas', 'area' => 'Agreed areas'],
                ],
                'extra_task' => 'Additional tasks arranged before the service',
                'extra_label' => 'By arrangement',
            ],
            'why' => [
                'eyebrow' => 'Why Maidora',
                'title' => 'Why Adelaide Households Choose Maidora',
                'cta' => 'Experience the Maidora Difference',
                'reasons' => [
                    ['title' => 'Cleaning That Fits Your Home', 'body' => 'Your home, lifestyle and cleaning priorities are different from everyone else’s. Maidora takes the time to understand what you need before recommending a service.'],
                    ['title' => 'Clear From the Beginning', 'body' => 'We confirm the cleaning scope before the job, helping you understand what will be completed and what may require additional time.'],
                    ['title' => 'Flexible Cleaning Options', 'body' => 'Choose regular, once-off, moving or event cleaning based on what suits your household.'],
                    ['title' => 'Attention Where It Matters', 'body' => 'Tell us which rooms or tasks need the most attention, and we’ll use that information to shape your cleaning plan.'],
                    ['title' => 'Local Adelaide Service', 'body' => 'Maidora is focused on serving homes throughout Adelaide and the surrounding metropolitan area.'],
                ],
            ],
            'steps' => [
                'eyebrow' => 'How it works',
                'title' => 'How Maidora Works',
                'cta' => 'Start My Quote',
                'steps' => [
                    ['title' => 'Choose Your Cleaning Service', 'body' => 'Select regular, once-off, move-in/out or event cleaning.'],
                    ['title' => 'Tell Us About Your Home', 'body' => 'Provide your suburb, property size, preferred timing and cleaning priorities.'],
                    ['title' => 'Receive a Tailored Quote', 'body' => 'We’ll review the information and provide a quote based on the cleaning service required.'],
                    ['title' => 'Come Home to Clean', 'body' => 'Maidora takes care of the cleaning so you can spend your time somewhere better.'],
                ],
            ],
            'areas' => [
                'eyebrow' => 'Service areas',
                'title' => 'House Cleaning Throughout Adelaide',
                'paragraphs' => [
                    'Maidora provides domestic cleaning services across Adelaide and surrounding metropolitan suburbs.',
                    'We support households throughout Adelaide’s western, northern, eastern and southern suburbs, subject to scheduling and cleaner availability.',
                ],
                'note' => 'Enter your suburb when requesting a quote and we’ll confirm whether Maidora currently services your area.',
                'cta' => 'Check My Suburb',
                'map_caption' => 'Illustrative map. Availability is confirmed for each suburb.',
            ],
            'quote' => [
                'eyebrow' => 'Get a tailored quote',
                'title' => 'Tell Us About Your Home',
                'intro' => 'Tell us what you need cleaned, when you need it and where you are located. We’ll help you choose the right service and prepare a tailored quote for your home.',
                'next_steps' => [
                    'Share your suburb, property size, timing and priorities.',
                    'We review the details and confirm your cleaning scope.',
                    'You receive a quote based on the service required.',
                ],
                'privacy_note' => 'Your details are only used to respond to your request.',
            ],
            'faqs' => [
                'eyebrow' => 'FAQs',
                'title' => 'Frequently Asked Questions',
                'intro' => 'Can’t see your question? Add it to your quote request and we’ll answer it when we get back to you.',
                'link' => 'Ask in your quote request',
            ],
            'final_cta' => [
                'visible' => true,
                'kicker' => 'Ready for a Cleaner Home?',
                'title' => 'Let Maidora Give You More Time for What Matters',
                'body' => 'Tell us what you need cleaned, when you need it and where you are located. We’ll help you choose the right service and prepare a tailored quote for your home.',
                'primary_cta' => 'Get My Cleaning Quote',
                'secondary_cta' => 'Explore Cleaning Services',
                'items' => ['Regular cleaning', 'Once-off cleaning', 'Move-in/out cleaning', 'Event cleaning'],
            ],
        ];
    }

    /**
     * Drafts may be incomplete; publishing requires every field.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(bool $draft = false): array
    {
        $text = fn (int $max) => [$draft ? 'nullable' : 'required', 'string', "max:{$max}"];
        $list = fn (int $max) => [$draft ? 'nullable' : 'required', 'array', $draft ? 'min:0' : 'min:1', "max:{$max}"];
        $visible = ['required', 'boolean'];

        return [
            'content.hero.eyebrow' => $text(80),
            'content.hero.title' => $text(80),
            'content.hero.title_emphasis' => $text(60),
            'content.hero.tagline' => $text(140),
            'content.hero.intro' => $text(400),
            'content.hero.primary_cta' => $text(40),
            'content.hero.secondary_cta' => $text(40),
            'content.hero.badges' => $list(4),
            'content.hero.badges.*' => $text(50),

            'content.ticker.visible' => $visible,
            'content.ticker.items' => $list(8),
            'content.ticker.items.*' => $text(50),

            'content.approach.visible' => $visible,
            'content.approach.eyebrow' => $text(40),
            'content.approach.title' => $text(100),
            'content.approach.quote' => $text(200),
            'content.approach.body' => $text(500),
            'content.approach.not_list' => $list(4),
            'content.approach.not_list.*' => $text(80),
            'content.approach.promise' => $text(100),
            'content.approach.cta' => $text(40),

            'content.services.eyebrow' => $text(40),
            'content.services.title' => $text(100),
            'content.services.intro' => $text(300),
            'content.services.help_title' => $text(80),
            'content.services.help_body' => $text(250),
            'content.services.help_cta' => $text(40),

            'content.scope.visible' => $visible,
            'content.scope.eyebrow' => $text(40),
            'content.scope.title' => $text(100),
            'content.scope.service_title' => $text(100),
            'content.scope.intro' => $text(400),
            'content.scope.promise' => $text(150),
            'content.scope.cta' => $text(40),
            'content.scope.card_title' => $text(40),
            'content.scope.card_note' => $text(80),
            'content.scope.tasks' => $list(10),
            'content.scope.tasks.*.task' => $text(90),
            'content.scope.tasks.*.area' => $text(30),
            'content.scope.extra_task' => $text(90),
            'content.scope.extra_label' => $text(30),

            'content.why.eyebrow' => $text(40),
            'content.why.title' => $text(100),
            'content.why.cta' => $text(40),
            'content.why.reasons' => $list(6),
            'content.why.reasons.*.title' => $text(60),
            'content.why.reasons.*.body' => $text(300),

            'content.steps.eyebrow' => $text(40),
            'content.steps.title' => $text(100),
            'content.steps.cta' => $text(40),
            'content.steps.steps' => $list(4),
            'content.steps.steps.*.title' => $text(60),
            'content.steps.steps.*.body' => $text(200),

            'content.areas.eyebrow' => $text(40),
            'content.areas.title' => $text(100),
            'content.areas.paragraphs' => $list(3),
            'content.areas.paragraphs.*' => $text(400),
            'content.areas.note' => $text(200),
            'content.areas.cta' => $text(40),
            'content.areas.map_caption' => $text(120),

            'content.quote.eyebrow' => $text(40),
            'content.quote.title' => $text(100),
            'content.quote.intro' => $text(400),
            'content.quote.next_steps' => $list(4),
            'content.quote.next_steps.*' => $text(120),
            'content.quote.privacy_note' => $text(150),

            'content.faqs.eyebrow' => $text(40),
            'content.faqs.title' => $text(100),
            'content.faqs.intro' => $text(250),
            'content.faqs.link' => $text(60),

            'content.final_cta.visible' => $visible,
            'content.final_cta.kicker' => $text(80),
            'content.final_cta.title' => $text(100),
            'content.final_cta.body' => $text(400),
            'content.final_cta.primary_cta' => $text(40),
            'content.final_cta.secondary_cta' => $text(40),
            'content.final_cta.items' => $list(6),
            'content.final_cta.items.*' => $text(40),
        ];
    }

    /**
     * Stored content laid over the defaults, field by field. Unknown keys are
     * dropped, lists are taken whole and empty strings stay empty (never null),
     * so the React sections can trust the shape.
     *
     * @param  array<string, mixed>|null  $stored
     * @return array<string, array<string, mixed>>
     */
    public static function hydrate(?array $stored): array
    {
        $content = [];

        foreach (self::defaults() as $section => $fields) {
            $saved = is_array($stored[$section] ?? null) ? $stored[$section] : [];

            foreach ($fields as $field => $default) {
                if (! array_key_exists($field, $saved)) {
                    $content[$section][$field] = $default;

                    continue;
                }

                $value = $saved[$field];
                $content[$section][$field] = match (true) {
                    is_bool($default) => (bool) $value,
                    is_array($default) => is_array($value) ? array_values($value) : $default,
                    default => (string) ($value ?? ''),
                };
            }
        }

        return $content;
    }
}
```

- [x] **Paso 5: modelos.**

```php
<?php

namespace App\Models;

use App\Content\HomePage;
use App\Support\ContentCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Page extends Model
{
    public const MAX_REVISIONS = 30;

    protected $fillable = ['key', 'title', 'content', 'draft_content', 'seo_title', 'meta_description', 'published_at', 'updated_by'];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'draft_content' => 'array',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => ContentCache::flush());
    }

    public static function home(): self
    {
        return static::firstOrCreate(['key' => HomePage::KEY], [
            'title' => 'Home',
            'content' => HomePage::defaults(),
            'published_at' => now(),
        ]);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PageRevision::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @param  array<string, mixed>  $content */
    public function saveDraft(array $content, User $by): void
    {
        $this->update(['draft_content' => $content, 'updated_by' => $by->id]);
    }

    public function discardDraft(): void
    {
        $this->update(['draft_content' => null]);
    }

    public function publish(User $by): void
    {
        if ($this->draft_content === null) {
            return;
        }

        DB::transaction(function () use ($by) {
            $this->revisions()->create(['content' => $this->draft_content, 'user_id' => $by->id, 'created_at' => now()]);
            $this->update(['content' => $this->draft_content, 'draft_content' => null, 'published_at' => now(), 'updated_by' => $by->id]);

            $stale = $this->revisions()->orderByDesc('id')->pluck('id')->slice(self::MAX_REVISIONS);
            PageRevision::query()->whereIn('id', $stale)->delete();
        });
    }

    public function restore(PageRevision $revision, User $by): void
    {
        $this->saveDraft($revision->content, $by);
    }
}
```

`PageRevision`: `const UPDATED_AT = null;`, `$fillable = ['content', 'user_id', 'created_at']`, `casts: content => array, created_at => datetime`, `user(): BelongsTo`.

- [x] **Paso 6: `App\Content\PageRepository`.**

```php
<?php

namespace App\Content;

use App\Models\Page;
use App\Support\ContentCache;
use Illuminate\Support\Arr;

class PageRepository
{
    /** Home sections that service pages reuse, so they are edited once. */
    public const SHARED_BLOCKS = ['ticker', 'scope', 'steps', 'quote', 'faqs', 'final_cta'];

    /** @return array<string, array<string, mixed>> */
    public function home(): array
    {
        return ContentCache::remember('page:home', fn () => HomePage::hydrate($this->find()?->content));
    }

    /** What the editor and the preview show: the draft if there is one. */
    public function homeDraft(): array
    {
        $page = $this->find();

        return HomePage::hydrate($page?->draft_content ?? $page?->content);
    }

    /** @return array{title: string, description: string} */
    public function homeSeo(): array
    {
        return ContentCache::remember('page:home:seo', function () {
            $page = $this->find();

            return [
                'title' => $page?->seo_title ?: HomePage::SEO_DEFAULTS['title'],
                'description' => $page?->meta_description ?: HomePage::SEO_DEFAULTS['description'],
            ];
        });
    }

    /** @return array<string, array<string, mixed>> */
    public function sharedBlocks(): array
    {
        return Arr::only($this->home(), self::SHARED_BLOCKS);
    }

    private function find(): ?Page
    {
        return Page::query()->where('key', HomePage::KEY)->first();
    }
}
```

  `ContentSeeder::run()` agrega `Page::home();` antes de `ContentCache::flush()`.

- [x] **Paso 7:** `php artisan test --filter=PageModelTest` → PASA.
- [x] **Paso 8: checkpoint.** Suite completa en verde.

---

### Tarea 3: El sitio público lee servicios y FAQs de la base de datos

**Archivos:**
- Crear: `app/Content/{ServiceRepository,FaqRepository,ReservedSlugs}.php`, `app/Support/StructuredData.php`, `tests/Feature/Content/PublicContentTest.php`
- Modificar:
  - `app/Http/Controllers/PageController.php`
  - `routes/web.php`
  - `app/Support/Settings.php` (+ `publicContact()`)
  - `app/Http/Requests/StoreQuoteRequest.php`
  - `app/Models/QuoteRequest.php`
  - `database/factories/QuoteRequestFactory.php`
  - `tests/Feature/MarketingSiteTest.php`
  - `tests/Feature/Admin/BusinessSettingsTest.php`
  - `resources/js/types/site.ts`
  - `resources/js/components/site/service-icons.ts`
  - `resources/js/components/site/quote-events.ts`
  - `resources/js/components/site/sections/quote-section.tsx`
  - `resources/js/components/site/sections/services-grid.tsx`
  - `resources/js/pages/{home,service}.tsx`
- Eliminar: `app/Support/SiteContent.php`, las 4 rutas fijas de servicios, `QuoteRequest::SERVICES`

**Interfaces:**
- **Consume:** `Service::toPublicArray()`, `Faq::toPublicArray()`, `Redirect`, `ContentCache`.
- **Produce:**
  - `ServiceRepository::published(): list<array>` (sin `faqs`).
  - `ServiceRepository::find(string $slug): ?array` (con `faqs`).
  - `ServiceRepository::slugs(): list<string>`.
  - `FaqRepository::forHome(): list<array{question, answer}>`.
  - `StructuredData::business(array $services): array`.
  - `StructuredData::faqs(array $faqs): ?array` (null si no hay FAQs).
  - `Settings::publicContact(): array{email?: string, phone?: string}`.
  - `ReservedSlugs::ALL`.
  - `QuoteRequest::UNSURE = 'unsure'`.
  - Ruta `services.show` (`GET /{slug}`).
  - TS: `Service` gana `id: number`, `shortTitle: string` e `icon: ServiceIconName`, y `slug` pasa a `string`. `ServiceSlug` desaparece.

- [x] **Paso 1: actualizar los tests existentes.**
  - `MarketingSiteTest`:
    - Agregar `protected bool $seed = true;` y `protected string $seeder = \Database\Seeders\ContentSeeder::class;`.
    - En `test_each_service_page_renders`, el `where('service.slug', …)` pasa a usar el slug nuevo (igual a la ruta sin `/`).
    - El POST de cotización usa `'service' => 'regular-house-cleaning-adelaide'` y el `assertDatabaseHas` espera ese valor.
    - El del honeypot usa `'once-off-cleaning-adelaide'`.
  - `BusinessSettingsTest::test_quote_notifications_go_to_the_configured_email`: `'service' => 'unsure'`.

- [x] **Paso 2: tests nuevos que fallan** (`tests/Feature/Content/PublicContentTest.php`).

```php
<?php

namespace Tests\Feature\Content;

use App\Models\Faq;
use App\Models\Service;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicContentTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = ContentSeeder::class;

    public function test_home_lists_only_published_services_in_order(): void
    {
        Service::firstWhere('slug', 'event-cleaning-adelaide')->update(['sort_order' => -1]);
        Service::firstWhere('slug', 'move-in-move-out-cleaning-adelaide')->update(['is_published' => false]);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('services', 3)
            ->where('services.0.slug', 'event-cleaning-adelaide')
            ->where('services.0.shortTitle', 'Event cleaning')
            ->where('services.0.icon', 'party-popper')
            ->missing('services.0.faqs'));
    }

    public function test_home_faqs_are_published_home_faqs_in_order(): void
    {
        Faq::firstWhere('question', 'How much does house cleaning cost in Adelaide?')->update(['show_on_home' => false]);
        Faq::firstWhere('question', 'Can I book weekly or fortnightly cleaning?')->update(['is_published' => false]);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('faqs', 7)
            ->where('faqs.0.question', 'Can I arrange only one cleaning appointment?'));
    }

    public function test_service_page_faqs_follow_the_chosen_order(): void
    {
        $this->get('/event-cleaning-adelaide')->assertInertia(fn (Assert $page) => $page
            ->component('service')
            ->where('faqs.0.question', 'Can Maidora clean before or after an event?')
            ->where('faqs.1.question', 'How much does house cleaning cost in Adelaide?')
            ->missing('service.faqs'));
    }

    public function test_unknown_and_unpublished_services_are_not_found(): void
    {
        Service::firstWhere('slug', 'event-cleaning-adelaide')->update(['is_published' => false]);

        $this->get('/event-cleaning-adelaide')->assertNotFound();
        $this->get('/no-such-service')->assertNotFound();
    }

    public function test_an_old_slug_redirects_permanently_to_the_new_one(): void
    {
        Service::firstWhere('slug', 'event-cleaning-adelaide')->update(['slug' => 'party-cleaning-adelaide']);

        $this->get('/event-cleaning-adelaide')->assertRedirect('/party-cleaning-adelaide')->assertStatus(301);
        $this->get('/party-cleaning-adelaide')->assertOk();
    }

    public function test_edits_show_up_on_the_site_immediately(): void
    {
        $this->get('/regular-house-cleaning-adelaide'); // warm the cache

        Service::firstWhere('slug', 'regular-house-cleaning-adelaide')->update(['heading' => 'Weekly Cleaning in Adelaide']);

        $this->get('/regular-house-cleaning-adelaide')->assertInertia(fn (Assert $page) => $page->where('service.heading', 'Weekly Cleaning in Adelaide'));
    }

    public function test_structured_data_lists_published_services(): void
    {
        $this->get('/')
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('/move-in-move-out-cleaning-adelaide', false);
    }

    public function test_quote_accepts_published_services_and_unsure_only(): void
    {
        Service::firstWhere('slug', 'event-cleaning-adelaide')->update(['is_published' => false]);
        $base = ['suburb' => 'Norwood', 'name' => 'Sam', 'email' => 'sam@example.com'];

        $this->from('/')->post('/quote', [...$base, 'service' => 'unsure'])->assertSessionHasNoErrors();
        $this->from('/')->post('/quote', [...$base, 'service' => 'once-off-cleaning-adelaide'])->assertSessionHasNoErrors();
        $this->from('/')->post('/quote', [...$base, 'service' => 'event-cleaning-adelaide'])->assertSessionHasErrors('service');
    }

    public function test_quote_label_uses_the_service_title(): void
    {
        $quote = \App\Models\QuoteRequest::factory()->create(['service' => 'once-off-cleaning-adelaide']);

        $this->assertSame('Once-Off House Cleaning', $quote->serviceLabel());
        $this->assertSame('Not sure yet', \App\Models\QuoteRequest::factory()->create(['service' => 'unsure'])->serviceLabel());
    }

    public function test_other_top_level_routes_still_win(): void
    {
        $this->get('/login')->assertOk();
        $this->get('/dashboard')->assertRedirect('/admin');
    }
}
```

- [x] **Paso 3:** correr `php artisan test` → FALLAN los nuevos y los actualizados.

- [x] **Paso 4: repositorios, slugs reservados y datos estructurados.**

```php
<?php

namespace App\Content;

use App\Models\Service;
use App\Support\ContentCache;
use Illuminate\Support\Arr;

class ServiceRepository
{
    /** @return list<array<string, mixed>> Published services without their FAQs (cards, nav, footer). */
    public function published(): array
    {
        return array_map(fn (array $service) => Arr::except($service, 'faqs'), $this->all());
    }

    /** @return array<string, mixed>|null A published service with its FAQs. */
    public function find(string $slug): ?array
    {
        return collect($this->all())->firstWhere('slug', $slug);
    }

    /** @return list<string> */
    public function slugs(): array
    {
        return array_column($this->all(), 'slug');
    }

    /** @return list<array<string, mixed>> */
    private function all(): array
    {
        return ContentCache::remember('services', fn () => Service::published()->ordered()->with('faqs')->get()
            ->map(fn (Service $service) => $service->toPublicArray())
            ->all());
    }
}
```

```php
<?php

namespace App\Content;

use App\Models\Faq;
use App\Support\ContentCache;

class FaqRepository
{
    /** @return list<array{question: string, answer: string}> */
    public function forHome(): array
    {
        return ContentCache::remember('faqs:home', fn () => Faq::published()->where('show_on_home', true)->ordered()->get()
            ->map(fn (Faq $faq) => $faq->toPublicArray())
            ->all());
    }
}
```

```php
<?php

namespace App\Content;

/** Top-level paths a service slug may never take (existing or planned pages). */
final class ReservedSlugs
{
    public const ALL = [
        'admin', 'login', 'logout', 'register', 'dashboard', 'settings', 'forgot-password', 'reset-password',
        'verify-email', 'email', 'confirm-password', 'quote', 'up', 'storage', 'build',
        'services', 'prices', 'about', 'careers', 'contact', 'blog', 'privacy-policy', 'sitemap', 'robots',
    ];
}
```

  `App\Support\StructuredData` se arma moviendo `businessSchema()` y `faqSchema()` de `SiteContent`, con dos cambios:
  - `business(array $services)` recibe los servicios publicados y arma `hasOfferCatalog` con `$service['title']` y `$service['path']`.
  - `faqs(array $faqs): ?array` devuelve `null` cuando `$faqs === []`.

  `Settings::publicContact()` es el antiguo `SiteContent::contact()`, sin cambios de lógica.

- [x] **Paso 5: controlador y rutas.**

```php
<?php

namespace App\Http\Controllers;

use App\Content\FaqRepository;
use App\Content\ServiceRepository;
use App\Models\Redirect;
use App\Support\Settings;
use App\Support\StructuredData;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PageController extends Controller
{
    public function __construct(
        private readonly ServiceRepository $services,
        private readonly FaqRepository $faqs,
    ) {}

    public function home(): Response
    {
        $services = $this->services->published();
        $faqs = $this->faqs->forHome();

        return Inertia::render('home', [
            'services' => $services,
            'faqs' => $faqs,
            'contact' => Settings::publicContact(),
        ])->withViewData([
            'meta' => [
                'title' => 'House Cleaning Adelaide | Maidora Cleaning Services',
                'description' => 'Looking for reliable house cleaning in Adelaide? Maidora offers regular, once-off, move-in/out and event cleaning. Request a tailored quote today.',
                'schema' => array_values(array_filter([StructuredData::business($services), StructuredData::faqs($faqs)])),
            ],
        ]);
    }

    /** Catch-all for top-level slugs: a published service, an old URL that moved, or 404. */
    public function service(string $slug): Response|HttpResponse
    {
        $service = $this->services->find($slug);

        if ($service === null) {
            $redirect = Redirect::query()->firstWhere('from_path', "/{$slug}");
            abort_if($redirect === null, 404);

            return redirect($redirect->to_path, $redirect->status_code);
        }

        $faqs = Arr::pull($service, 'faqs');
        $services = $this->services->published();

        return Inertia::render('service', [
            'service' => $service,
            'services' => $services,
            'faqs' => $faqs,
            'contact' => Settings::publicContact(),
        ])->withViewData([
            'meta' => [
                'title' => $service['seoTitle'],
                'description' => $service['metaDescription'],
                'schema' => array_values(array_filter([StructuredData::business($services), StructuredData::faqs($faqs)])),
            ],
        ]);
    }
}
```

  `routes/web.php`:
  - Borrar las 4 rutas `services.*`.
  - Agregar **al final del archivo, después de los `require`**:

```php
// Must stay last: top-level slugs resolve to services (or their old URLs).
Route::get('{slug}', [PageController::class, 'service'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->name('services.show');
```

  `QuoteRequest`:
  - Se borra `SERVICES` y se agrega `public const UNSURE = 'unsure';`.
  - `serviceLabel()` devuelve `'Not sure yet'` para `unsure`; si no, `Service::query()->where('slug', $this->service)->value('title') ?? $this->service`.

  `QuoteRequestFactory`: `'service' => QuoteRequest::UNSURE`.

  `StoreQuoteRequest`: `'service' => ['required', 'string', Rule::in([QuoteRequest::UNSURE, ...app(ServiceRepository::class)->slugs()])]`.

  Correr `grep -rn "SiteContent\|QuoteRequest::SERVICES" app resources tests routes`: no debe quedar nada. Después, borrar `app/Support/SiteContent.php`.

- [x] **Paso 6: React.**
  - `types/site.ts`:

```ts
export type ServiceIconName =
    | 'repeat' | 'calendar-check' | 'key-round' | 'party-popper' | 'sparkles'
    | 'house' | 'building-2' | 'leaf' | 'sofa' | 'shower-head';

export interface Service {
    id: number;
    slug: string;
    path: string;
    title: string;
    shortTitle: string;
    heading: string;
    tag: string;
    summary: string;
    cta: string;
    icon: ServiceIconName;
    seoTitle: string;
    metaDescription: string;
    highlights: string[];
}
```

  - `service-icons.ts`:

```ts
import { type ServiceIconName } from '@/types/site';
import { Building2, CalendarCheck, House, KeyRound, Leaf, PartyPopper, Repeat, ShowerHead, Sofa, Sparkles, type LucideIcon } from 'lucide-react';

export const SERVICE_ICONS: Record<ServiceIconName, LucideIcon> = {
    repeat: Repeat,
    'calendar-check': CalendarCheck,
    'key-round': KeyRound,
    'party-popper': PartyPopper,
    sparkles: Sparkles,
    house: House,
    'building-2': Building2,
    leaf: Leaf,
    sofa: Sofa,
    'shower-head': ShowerHead,
};
```

  - Todos los `SERVICE_ICONS[service.slug]` pasan a `SERVICE_ICONS[service.icon]` (en `services-grid.tsx` y `service.tsx`).
  - `quote-events.ts`: `export type QuoteServiceChoice = string;`, con un comentario que aclare que es un slug de servicio o `'unsure'`.
  - `quote-section.tsx`:
    - Recibe `services: Service[]` y `defaultService?: string`.
    - Las opciones se derivan de `services`:

```tsx
const options = [
    ...services.map((service) => ({ value: service.slug, label: service.shortTitle, icon: SERVICE_ICONS[service.icon] })),
    { value: 'unsure', label: 'Not sure yet', icon: CircleHelp },
];
```

  - `home.tsx` y `service.tsx` pasan `services` a `<QuoteSection>`.

- [x] **Paso 7: base de datos local.** `php artisan migrate && php artisan db:seed --class=ContentSeeder` (MySQL de desarrollo).
- [x] **Paso 8: checkpoint.**
  - `php artisan test` en verde.
  - `npm run build` OK.
  - `npx tsc --noEmit` sin errores nuevos.
  - Probar en el navegador las 4 páginas de servicio, el formulario de cotización con un servicio preseleccionado y una URL inexistente (404).

---

### Tarea 4: La home y las secciones compartidas leen su contenido de Pages

**Archivos:**
- Crear: `resources/js/types/content.ts`, `tests/Feature/Content/HomeContentTest.php`
- Modificar: `PageController.php`, `pages/home.tsx`, `pages/service.tsx`, `components/site/sections/{service-ticker,services-grid,scope-section,why-section,steps-section,service-areas,quote-section,faq-section,final-cta}.tsx`

**Interfaces:**
- **Consume:** `PageRepository::home()`, `homeSeo()`, `sharedBlocks()`.
- **Produce:**
  - Props de `home`: `{ content: HomeContent; seo: PageSeo; services; faqs; contact; preview?: boolean }`.
  - Props de `service`: `{ blocks: SharedBlocks; service; services; faqs; contact }`.
  - Cada sección recibe `content` con la forma de su clave en `HomeContent`.

- [x] **Paso 1: tests que fallan.**

```php
<?php

namespace Tests\Feature\Content;

use App\Content\HomePage;
use App\Models\Page;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeContentTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = ContentSeeder::class;

    public function test_home_receives_the_published_content_and_seo(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->component('home')
            ->where('content.hero.title', 'House Cleaning in Adelaide,')
            ->where('content.ticker.visible', true)
            ->has('content.why.reasons', 5)
            ->where('seo.title', HomePage::SEO_DEFAULTS['title']));
    }

    public function test_published_changes_and_seo_reach_the_home(): void
    {
        $user = $this->editor();
        $page = Page::home();
        $content = HomePage::defaults();
        $content['ticker']['visible'] = false;
        $content['why']['title'] = 'Why Neighbours Choose Maidora';
        $page->saveDraft($content, $user);
        $page->publish($user);
        $page->update(['seo_title' => 'Maidora | Adelaide House Cleaning']);

        $this->get('/')
            ->assertSee('<title inertia>Maidora | Adelaide House Cleaning</title>', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('content.ticker.visible', false)
                ->where('content.why.title', 'Why Neighbours Choose Maidora')
                ->where('seo.title', 'Maidora | Adelaide House Cleaning'));
    }

    public function test_service_pages_reuse_the_shared_home_blocks(): void
    {
        $this->get('/regular-house-cleaning-adelaide')->assertInertia(fn (Assert $page) => $page
            ->where('blocks.scope.service_title', 'What Your Clean Can Include')
            ->has('blocks.steps.steps', 4)
            ->missing('blocks.hero'));
    }
}
```

- [x] **Paso 2:** correr → FALLA.

- [x] **Paso 3: controlador.**
  - Inyectar `PageRepository $pages` en `PageController`.
  - En `home()`: `$seo = $this->pages->homeSeo();`. Agregar las props `'content' => $this->pages->home()` y `'seo' => $seo`. `meta.title` y `meta.description` salen de `$seo`.
  - En `service()`: agregar `'blocks' => $this->pages->sharedBlocks()`.

- [x] **Paso 4: tipos** (`types/content.ts`), que espejan `HomePage::defaults()`.

```ts
export interface HomeContent {
    hero: { eyebrow: string; title: string; title_emphasis: string; tagline: string; intro: string; primary_cta: string; secondary_cta: string; badges: string[] };
    ticker: { visible: boolean; items: string[] };
    approach: { visible: boolean; eyebrow: string; title: string; quote: string; body: string; not_list: string[]; promise: string; cta: string };
    services: { eyebrow: string; title: string; intro: string; help_title: string; help_body: string; help_cta: string };
    scope: {
        visible: boolean; eyebrow: string; title: string; service_title: string; intro: string; promise: string; cta: string;
        card_title: string; card_note: string; tasks: { task: string; area: string }[]; extra_task: string; extra_label: string;
    };
    why: { eyebrow: string; title: string; cta: string; reasons: { title: string; body: string }[] };
    steps: { eyebrow: string; title: string; cta: string; steps: { title: string; body: string }[] };
    areas: { eyebrow: string; title: string; paragraphs: string[]; note: string; cta: string; map_caption: string };
    quote: { eyebrow: string; title: string; intro: string; next_steps: string[]; privacy_note: string };
    faqs: { eyebrow: string; title: string; intro: string; link: string };
    final_cta: { visible: boolean; kicker: string; title: string; body: string; primary_cta: string; secondary_cta: string; items: string[] };
}

export type HomeSectionKey = keyof HomeContent;

/** Home sections that service pages reuse (`PageRepository::SHARED_BLOCKS`). */
export type SharedBlocks = Pick<HomeContent, 'ticker' | 'scope' | 'steps' | 'quote' | 'faqs' | 'final_cta'>;

export interface PageSeo {
    title: string;
    description: string;
}
```

- [x] **Paso 5: secciones.** El patrón es el mismo en todas:
  - Cada constante de texto (`ITEMS`, `TASKS`, `REASONS`, `STEPS`, `NEXT_STEPS`, `SERVICES`) y cada string literal de contenido pasa a leerse de `content`.
  - El JSX, las clases y las animaciones no cambian.
  - Como el contenido ahora es editable y puede repetirse, las `key` de las listas pasan a ser el índice (`key={index}`) en lugar del texto.

  Ejemplos:

```tsx
// service-ticker.tsx
export function ServiceTicker({ content }: { content: HomeContent['ticker'] }) {
    if (!content.visible) return null;
    // TickerRow recibe `items={content.items}`
}

// scope-section.tsx: la página de servicio usa el título alternativo.
export function ScopeSection({ content, variant = 'home' }: { content: HomeContent['scope']; variant?: 'home' | 'service' }) {
    if (!content.visible) return null;
    const title = variant === 'service' ? content.service_title : content.title;
}
```

  Mapeo campo → lugar:

| Sección | Campos |
|---|---|
| Hero (`home.tsx`) | `eyebrow` → `<Eyebrow>`. `title` y `title_emphasis` → los dos `MaskedWords`. `tagline` → la frase en itálica. `intro` → el párrafo. `primary_cta` y `secondary_cta` → los textos de los botones (los `href` no cambian). `badges` → la lista con checks |
| Approach (`home.tsx`) | `visible` (si es `false`, no se renderiza). `eyebrow`, `title`, `quote` → el blockquote. `body`, `not_list` → los ítems con ✕. `promise` → el ítem con destello. `cta` |
| ServicesGrid | `eyebrow`, `title`, `intro` y el bloque "Not sure": `help_title`, `help_body`, `help_cta` |
| ScopeSection | `eyebrow`, `title` / `service_title`, `intro`, `promise` → la caja mint. `cta`, `card_title`, `card_note`, `tasks[]` → `task` y `area`. `extra_task`, `extra_label` |
| WhySection | `eyebrow`, `title`, `cta`, `reasons[]` |
| StepsSection | `eyebrow`, `title`, `cta`, `steps[]` (el último sigue llevando el destello: `index === steps.length - 1`) |
| ServiceAreas | `eyebrow`, `title`, `paragraphs[]` (un `<p>` por ítem; el segundo y siguientes llevan `mt-4`). `note`, `cta`, `map_caption`. Las regiones del mapa quedan en código |
| QuoteSection | `eyebrow`, `title`, `intro`, `next_steps[]`, `privacy_note` |
| FaqSection | `eyebrow`, `title`, `intro`, `link` |
| FinalCta | `visible`, `kicker`, `title` → `MaskedWords`. `body`, `primary_cta`, `secondary_cta`, `items[]` |

- [x] **Paso 6: páginas.**
  - `home.tsx`:
    - Recibe `content` y `seo`.
    - `<Head title={seo.title}>` + `<meta … content={seo.description} />`.
    - Pasa a cada sección su `content.<clave>`.
  - `service.tsx`:
    - Recibe `blocks: SharedBlocks`.
    - `<ServiceTicker content={blocks.ticker} />` y `<ScopeSection content={blocks.scope} variant="service" />`.
    - `<StepsSection content={blocks.steps} />` y `<QuoteSection content={blocks.quote} services={services} defaultService={service.slug} />`.
    - `<FaqSection content={blocks.faqs} faqs={faqs} />` y `<FinalCta content={blocks.final_cta} />`.

- [x] **Paso 7:** `php artisan test --filter=HomeContentTest` → PASA.
- [x] **Paso 8: checkpoint.**
  - Suite completa en verde.
  - `npm run build` y `npm run build:ssr` OK; `npx tsc --noEmit` sin errores.
  - Comparar a ojo `/` y una página de servicio con la línea base: no debe cambiar nada.

---

### Tarea 5: Biblioteca de medios y `<SiteImage>`

**Archivos:**
- Instalar: `composer require spatie/laravel-medialibrary:^11.0`
- Crear:
  - Migración de Spatie publicada (renombrarla a `2026_10_21_000006_create_media_table.php`) y migración `000007`.
  - `app/Models/Asset.php`, `app/Rules/AssetHasAltText.php`.
  - `app/Http/Controllers/Admin/AssetController.php`, `app/Http/Requests/Admin/UpdateAssetRequest.php`.
  - `resources/js/types/media.ts`, `resources/js/lib/http.ts`.
  - `resources/js/components/site/site-image.tsx`.
  - `resources/js/components/admin/{focal-point-picker,media-picker,image-field}.tsx`, `resources/js/pages/admin/media/index.tsx`.
  - `tests/Feature/Admin/MediaLibraryTest.php`.
- Modificar:
  - `app/Models/Service.php` (relación `image` + clave `image` en `toPublicArray`).
  - `app/Models/Page.php` (relación `ogImage`).
  - `app/Content/PageRepository.php` (`homeSeo()` incluye `image`).
  - `PageController.php` (`meta.image`).
  - `resources/views/app.blade.php`.
  - `routes/admin.php`, `AppServiceProvider.php` (Gate `delete-content`), `HandleInertiaRequests.php` (`auth.can.deleteContent`).
  - `resources/js/types/index.ts`, `resources/js/types/site.ts` (`image` en `Service`), `resources/js/types/content.ts` (`image` en `PageSeo`).
  - `components/admin/admin-nav.ts`.
  - `.env.example` (`MEDIA_DISK=public`).

**Interfaces:**
- **Consume:** `Service`, `Page`.
- **Produce:**
  - `Asset::fromUpload(UploadedFile $file, ?User $by): Asset`.
  - `Asset::replaceFile(UploadedFile $file): void`.
  - `Asset::toImage(): array{id: int, url: string, srcset: ?string, width: int, height: int, alt: string, focal: array{x: int, y: int}}`.
  - `Asset::toLibraryItem(): array` (lo de `toImage()` + `title`, `thumb`, `usageCount`, `createdAt`).
  - `Asset::usages(): list<array{label: string, href: string}>`.
  - Regla `new AssetHasAltText`.
  - Gate `delete-content` (solo owner).
  - Rutas:
    - `admin.media.index` (GET `/admin/media`).
    - `admin.media.picker` (GET `/admin/media/picker`, JSON).
    - `admin.media.store` (POST).
    - `admin.media.update` (PUT `/admin/media/{asset}`).
    - `admin.media.replace` (POST `/admin/media/{asset}/replace`).
    - `admin.media.destroy` (DELETE, `can:delete-content`).
  - TS:
    - `SiteImageData` = la forma de `toImage()`.
    - `<SiteImage image sizes? priority? className? />`.
    - `<ImageField value onChange label error />`, con `value: SiteImageData | null`.
    - `getJson<T>(url)` y `postForm<T>(url, body)`.

- [x] **Paso 1: instalar y preparar.**

```bash
composer require spatie/laravel-medialibrary:^11.0
php artisan vendor:publish --provider="Spatie\MediaLibrary\MediaLibraryServiceProvider" --tag="medialibrary-migrations"
php artisan storage:link
```

  - Renombrar la migración publicada a `2026_10_21_000006_create_media_table.php`.
  - Agregar `MEDIA_DISK=public` a `.env` y `.env.example`.

- [x] **Paso 2: tests que fallan** (`tests/Feature/Admin/MediaLibraryTest.php`).

```php
<?php

namespace Tests\Feature\Admin;

use App\Models\Asset;
use App\Models\Service;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function upload(int $width = 1600, int $height = 1000): Asset
    {
        $this->actingAs($this->editor())->post('/admin/media', [
            'files' => [UploadedFile::fake()->image('kitchen.jpg', $width, $height)],
        ]);

        return Asset::latest('id')->firstOrFail();
    }

    public function test_staff_can_upload_several_images(): void
    {
        $this->actingAs($this->editor())->post('/admin/media', [
            'files' => [UploadedFile::fake()->image('a.jpg', 1600, 1000), UploadedFile::fake()->image('b.png', 1200, 1200)],
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(2, Asset::count());
        $asset = Asset::first();
        $this->assertSame(1600, $asset->width);
        $this->assertTrue($asset->getFirstMedia('file')->hasGeneratedConversion('thumb'));
        $this->assertNull($asset->alt);
    }

    public function test_uploads_must_be_large_enough_images(): void
    {
        $this->actingAs($this->editor())->post('/admin/media', [
            'files' => [UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'), UploadedFile::fake()->image('tiny.jpg', 300, 200)],
        ])->assertSessionHasErrors(['files.0', 'files.1']);

        $this->assertSame(0, Asset::count());
    }

    public function test_alt_text_and_focal_point_can_be_edited(): void
    {
        $asset = $this->upload();

        $this->actingAs($this->editor())->put("/admin/media/{$asset->id}", [
            'title' => 'Kitchen bench', 'alt' => 'A clean kitchen bench in morning light', 'focal_x' => 30, 'focal_y' => 70,
        ])->assertSessionHasNoErrors();

        $image = $asset->fresh()->toImage();
        $this->assertSame('A clean kitchen bench in morning light', $image['alt']);
        $this->assertSame(['x' => 30, 'y' => 70], $image['focal']);

        $this->actingAs($this->editor())->put("/admin/media/{$asset->id}", ['alt' => '', 'focal_x' => 120, 'focal_y' => 50])
            ->assertSessionHasErrors(['alt', 'focal_x']);
    }

    public function test_replacing_a_file_keeps_the_asset(): void
    {
        $asset = $this->upload();

        $this->actingAs($this->editor())->post("/admin/media/{$asset->id}/replace", [
            'file' => UploadedFile::fake()->image('new.jpg', 2000, 1500),
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Asset::count());
        $this->assertSame(2000, $asset->fresh()->width);
        $this->assertCount(1, $asset->fresh()->getMedia('file'));
    }

    public function test_only_the_owner_deletes_and_only_unused_images(): void
    {
        $this->seed(ContentSeeder::class);
        $asset = $this->upload();

        $this->actingAs($this->editor())->delete("/admin/media/{$asset->id}")->assertForbidden();

        Service::first()->update(['image_asset_id' => $asset->id]);
        $this->actingAs($this->owner())->delete("/admin/media/{$asset->id}")->assertSessionHas('error');
        $this->assertModelExists($asset);

        Service::first()->update(['image_asset_id' => null]);
        $this->actingAs($this->owner())->delete("/admin/media/{$asset->id}")->assertSessionHas('success');
        $this->assertModelMissing($asset);
    }

    public function test_usages_list_where_an_image_appears(): void
    {
        $this->seed(ContentSeeder::class);
        $asset = $this->upload();
        $service = Service::first();
        $service->update(['image_asset_id' => $asset->id]);

        $this->assertSame([['label' => "Service: {$service->title}", 'href' => "/admin/services/{$service->id}/edit"]], $asset->usages());
    }

    public function test_library_page_and_picker_list_assets(): void
    {
        $asset = $this->upload();
        $asset->update(['alt' => 'Folded towels']);

        $this->actingAs($this->editor())->get('/admin/media')->assertInertia(fn (Assert $page) => $page
            ->component('admin/media/index')
            ->has('assets.data', 1)
            ->where('assets.data.0.alt', 'Folded towels'));

        $this->actingAs($this->editor())->getJson('/admin/media/picker?search=towels')
            ->assertOk()
            ->assertJsonPath('data.0.id', $asset->id)
            ->assertJsonStructure(['data' => [['id', 'url', 'thumb', 'alt', 'width', 'height', 'focal']], 'next_page_url']);
    }

    public function test_guests_and_users_without_a_role_cannot_use_the_library(): void
    {
        $this->get('/admin/media')->assertRedirect('/login');
        $this->actingAs(\App\Models\User::factory()->create())->get('/admin/media')->assertForbidden();
    }

    public function test_a_service_image_becomes_its_social_image(): void
    {
        $this->seed(ContentSeeder::class);
        $asset = $this->upload();
        $asset->update(['alt' => 'Sunlit living room']);
        Service::firstWhere('slug', 'regular-house-cleaning-adelaide')->update(['image_asset_id' => $asset->id]);

        $this->get('/regular-house-cleaning-adelaide')
            ->assertSee('<meta property="og:image"', false)
            ->assertInertia(fn (Assert $page) => $page->where('service.image.alt', 'Sunlit living room'));
    }
}
```

- [x] **Paso 3:** correr → FALLA.

- [x] **Paso 4: migración `000007`.**

```php
Schema::create('assets', function (Blueprint $table) {
    $table->id();
    $table->string('title')->nullable();
    $table->string('alt', 200)->nullable();
    $table->unsignedTinyInteger('focal_x')->default(50);
    $table->unsignedTinyInteger('focal_y')->default(50);
    $table->unsignedInteger('width')->default(0);
    $table->unsignedInteger('height')->default(0);
    $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamps();
});
Schema::table('services', function (Blueprint $table) {
    $table->foreignId('image_asset_id')->nullable()->after('icon')->constrained('assets')->nullOnDelete();
});
Schema::table('pages', function (Blueprint $table) {
    $table->foreignId('og_image_id')->nullable()->after('meta_description')->constrained('assets')->nullOnDelete();
});
```

- [x] **Paso 5: modelo `Asset`.**

```php
<?php

namespace App\Models;

use App\Support\ContentCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Asset extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $fillable = ['title', 'alt', 'focal_x', 'focal_y', 'width', 'height', 'uploaded_by'];

    protected $attributes = ['focal_x' => 50, 'focal_y' => 50];

    protected static function booted(): void
    {
        static::saved(fn () => ContentCache::flush());
        static::deleted(fn () => ContentCache::flush());
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('file')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // Admin grids need the thumbnail right away; the large WebP set can queue.
        $this->addMediaConversion('thumb')->format('webp')->fit(Fit::Max, 480, 480)->nonQueued();
        $this->addMediaConversion('web')->format('webp')->fit(Fit::Max, 2400, 2400)->withResponsiveImages();
    }

    public static function fromUpload(UploadedFile $file, ?User $by): self
    {
        [$width, $height] = getimagesize($file->getRealPath());

        $asset = static::create([
            'title' => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
            'width' => $width,
            'height' => $height,
            'uploaded_by' => $by?->id,
        ]);
        $asset->addMedia($file)->toMediaCollection('file');

        return $asset;
    }

    public function replaceFile(UploadedFile $file): void
    {
        [$width, $height] = getimagesize($file->getRealPath());

        $this->addMedia($file)->toMediaCollection('file'); // singleFile() drops the old one
        $this->update(['width' => $width, 'height' => $height]);
    }

    /** @return array{id: int, url: string, srcset: ?string, width: int, height: int, alt: string, focal: array{x: int, y: int}} */
    public function toImage(): array
    {
        $media = $this->getFirstMedia('file');
        $ready = $media?->hasGeneratedConversion('web') ?? false;

        return [
            'id' => $this->id,
            'url' => $ready ? $media->getUrl('web') : (string) $media?->getUrl(),
            'srcset' => $ready ? ($media->getSrcset('web') ?: null) : null,
            'width' => $this->width,
            'height' => $this->height,
            'alt' => (string) $this->alt,
            'focal' => ['x' => $this->focal_x, 'y' => $this->focal_y],
        ];
    }

    /** @return array<string, mixed> */
    public function toLibraryItem(): array
    {
        return [
            ...$this->toImage(),
            'title' => $this->title,
            'thumb' => (string) $this->getFirstMedia('file')?->getUrl('thumb'),
            'usageCount' => count($this->usages()),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }

    /** @return list<array{label: string, href: string}> */
    public function usages(): array
    {
        $services = Service::query()->where('image_asset_id', $this->id)->get(['id', 'title'])
            ->map(fn (Service $service) => ['label' => "Service: {$service->title}", 'href' => "/admin/services/{$service->id}/edit"]);
        $pages = Page::query()->where('og_image_id', $this->id)->get(['id', 'title'])
            ->map(fn (Page $page) => ['label' => "{$page->title} page (social image)", 'href' => '/admin/pages/home']);

        return [...$services, ...$pages];
    }
}
```

  - `Service`:
    - `image_asset_id` va a `$fillable`.
    - Se agrega `image(): BelongsTo` (`Asset::class`, `image_asset_id`).
    - `toPublicArray()` agrega `'image' => $this->image?->toImage()`.
    - `ServiceRepository::all()` hace eager-load `with(['faqs', 'image.media'])`.
  - `Page`:
    - `og_image_id` va a `$fillable`.
    - Se agrega `ogImage(): BelongsTo`.
  - `PageRepository::homeSeo()` agrega `'image' => $page?->ogImage?->toImage()`.
  - `PageController`:
    - Home: `meta.image` = `$seo['image']['url'] ?? null`.
    - Servicio: `meta.image` = `$service['image']['url'] ?? null`.
  - `app.blade.php`, dentro de `@isset($meta)`:

```blade
@if (! empty($meta['image']))
    <meta property="og:image" content="{{ $meta['image'] }}">
    <meta name="twitter:card" content="summary_large_image">
@endif
@if (! empty($meta['noindex']))
    <meta name="robots" content="noindex, nofollow">
@endif
```

- [x] **Paso 6: regla, permisos y controlador.**

```php
<?php

namespace App\Rules;

use App\Models\Asset;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Images placed on the website must describe themselves (WCAG, SEO). */
class AssetHasAltText implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null && blank(Asset::query()->whereKey($value)->value('alt'))) {
            $fail('Add alt text to this image in the Media library before using it.');
        }
    }
}
```

  - `AppServiceProvider`: `Gate::define('delete-content', fn (User $user) => $user->isOwner());`.
  - `HandleInertiaRequests`: `'deleteContent' => (bool) $request->user()?->can('delete-content')`, dentro de `auth.can`.
  - `types/index.ts`: `can: { manageSettings: boolean; deleteContent: boolean }`.

  `AssetController`:
  - `index(Request)`: `Asset::with('media')->latest()`, filtrado por `search` (title o alt con `like`), `paginate(48)->withQueryString()->through(fn ($a) => $a->toLibraryItem())`. Renderiza `admin/media/index` con `assets` y `filters`.
  - `picker(Request)`: la misma consulta, `paginate(24)`. Responde `response()->json(['data' => …items, 'next_page_url' => …])`.
  - `store(Request)`:
    - Valida `files` → `required|array|max:20` y `files.*` → `required|image|mimes:jpg,jpeg,png,webp|max:15360|dimensions:min_width=800`.
    - Llama a `Asset::fromUpload()` por archivo.
    - Si `wantsJson()`, responde `{ data: [toLibraryItem…] }`. Si no, `back()->with('success', 'Uploaded N image(s).')`.
  - `update(UpdateAssetRequest, Asset)`:
    - Reglas: `title` → `nullable|string|max:120`; `alt` → `required|string|max:200`; `focal_x` y `focal_y` → `required|integer|between:0,100`.
    - Responde `back()->with('success', 'Image details saved.')`.
  - `replace(Request, Asset)`: valida `file` con las mismas reglas que `files.*`, llama a `replaceFile()` y responde `back()->with('success', 'Image replaced.')`.
  - `destroy(Asset)`:
    - Si `usages() !== []`, responde `back()->with('error', 'This image is still used by: '.implode(', ', array_column($usages, 'label')).'.')`.
    - Si no, `delete()` + `back()->with('success', 'Image deleted.')`.

  Rutas en el grupo del admin, en este orden (`picker` antes de `{asset}`):

```php
Route::get('media', [AssetController::class, 'index'])->name('admin.media.index');
Route::get('media/picker', [AssetController::class, 'picker'])->name('admin.media.picker');
Route::post('media', [AssetController::class, 'store'])->name('admin.media.store');
Route::put('media/{asset}', [AssetController::class, 'update'])->name('admin.media.update');
Route::post('media/{asset}/replace', [AssetController::class, 'replace'])->name('admin.media.replace');
Route::delete('media/{asset}', [AssetController::class, 'destroy'])->middleware('can:delete-content')->name('admin.media.destroy');
```

- [x] **Paso 7:** `php artisan test --filter=MediaLibraryTest` → PASA.

- [x] **Paso 8: React.**
  - `types/media.ts`:

```ts
export interface SiteImageData {
    id: number;
    url: string;
    srcset: string | null;
    width: number;
    height: number;
    alt: string;
    focal: { x: number; y: number };
}

export interface LibraryAsset extends SiteImageData {
    title: string | null;
    thumb: string;
    usageCount: number;
    createdAt: string;
}
```

  - Agregar `image: SiteImageData | null` a `Service` (`types/site.ts`) y a `PageSeo` (`types/content.ts`).
  - `lib/http.ts`:

```ts
/** Minimal JSON helpers for admin widgets that live outside Inertia's page cycle (the media picker). */
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

const baseHeaders = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

export class ValidationError extends Error {
    constructor(public errors: Record<string, string[]>) {
        super('The given data was invalid.');
    }
}

async function parse<T>(response: Response): Promise<T> {
    if (response.status === 422) throw new ValidationError((await response.json()).errors);
    if (!response.ok) throw new Error(`Request failed (${response.status})`);

    return response.json() as Promise<T>;
}

export async function getJson<T>(url: string): Promise<T> {
    return parse<T>(await fetch(url, { headers: baseHeaders, credentials: 'same-origin' }));
}

export async function postForm<T>(url: string, body: FormData): Promise<T> {
    return parse<T>(await fetch(url, { method: 'POST', body, credentials: 'same-origin', headers: { ...baseHeaders, 'X-XSRF-TOKEN': xsrfToken() } }));
}
```

  - `components/site/site-image.tsx`:

```tsx
import { cn } from '@/lib/utils';
import { type SiteImageData } from '@/types/media';

/** Responsive, focal-point aware image. Masks and duotone variants arrive in phase 2. */
export function SiteImage({ image, sizes = '100vw', priority = false, className }: { image: SiteImageData; sizes?: string; priority?: boolean; className?: string }) {
    return (
        <img
            src={image.url}
            srcSet={image.srcset ?? undefined}
            sizes={image.srcset ? sizes : undefined}
            width={image.width}
            height={image.height}
            alt={image.alt}
            loading={priority ? 'eager' : 'lazy'}
            decoding="async"
            fetchPriority={priority ? 'high' : 'auto'}
            style={{ objectPosition: `${image.focal.x}% ${image.focal.y}%` }}
            className={cn('object-cover', className)}
        />
    );
}
```

  - `focal-point-picker.tsx`:
    - Muestra la imagen con un punto (anillo teal + destello).
    - Con clic o arrastre (pointer events con `setPointerCapture`), calcula `x` e `y` en % redondeado y llama a `onChange({ x, y })`.
    - Con las flechas del teclado mueve el punto de a 1 % (5 % con Shift).
    - Tiene `role="slider"` con `aria-valuetext="30% from left, 70% from top"`.
    - Debajo muestra tres vistas previas recortadas (1:1, 4:3 y 16:9) con `object-position`, para que el dueño vea el efecto.
  - `pages/admin/media/index.tsx`:
    - `PageHeader`: eyebrow "Content", título "Media library" y botón "Upload images".
    - Zona de soltar archivos (drag & drop + input `multiple`) que sube con `router.post(route('admin.media.store'), { files }, { forceFormData: true })` y muestra el progreso.
    - Buscador (`router.get` con `search`, `preserveState`).
    - Grilla responsive de miniaturas con insignia "Alt text missing" (`bg-sand`) y "Used ×N".
    - Al hacer clic se abre un `Sheet` lateral con:
      - Imagen grande y `FocalPointPicker`.
      - Campos `title` y `alt`, con la ayuda "Describe what the photo shows, e.g. 'Freshly made bed with linen throw'".
      - Botones "Replace file" y "Save".
      - Lista "Used on" con enlaces.
      - "Delete" solo si `auth.can.deleteContent`, con `confirm()`.
    - Estado vacío ilustrado con el destello y la acción "Upload your first photos".
  - `media-picker.tsx`:
    - Es un `Dialog` que al abrirse carga `getJson(route('admin.media.picker', { search }))`, con búsqueda con debounce de 300 ms y "Load more" (`next_page_url`).
    - Permite subir dentro del diálogo con `postForm(route('admin.media.store'), formData)`, que agrega lo subido al principio.
    - Elegir una imagen sin `alt` muestra un aviso en línea: "Add alt text first", con enlace a `/admin/media`.
    - Al elegir, llama a `onSelect(asset)` y cierra.
  - `image-field.tsx`:
    - Muestra la miniatura actual (relación 4:3 con `object-position` según el focal) y los botones "Choose image" / "Change" / "Remove".
    - Con valor `null`, muestra un recuadro punteado con "Choose image".
    - Usa `MediaPicker`.

- [x] **Paso 9: navegación.**
  - En `admin-nav.ts`, nuevo grupo `Content`, entre Overview y Settings, con `{ title: 'Media', href: '/admin/media', icon: Images }`.
  - La paleta de comandos lo toma sola de `useAdminNav()`.

- [x] **Paso 10: checkpoint.**
  - Suite completa en verde.
  - `npm run build` OK.
  - Prueba manual: subir 3 fotos, editar el alt y el punto focal, reemplazar una y verificar que la miniatura cambia.

---

### Tarea 6: Admin de Services (y piezas reutilizables del editor)

**Archivos:**
- Instalar: `npm i @dnd-kit/core @dnd-kit/sortable @dnd-kit/utilities @radix-ui/react-switch`
- Crear:
  - `components/ui/{textarea,switch}.tsx`.
  - `components/admin/{page-header,form-section,sortable,list-field,seo-fields,icon-picker,faq-picker}.tsx`.
  - `hooks/{use-unsaved-changes,use-save-shortcut}.ts`.
  - `app/Http/Controllers/Admin/ServiceController.php`, `app/Http/Requests/Admin/ServiceRequest.php`.
  - `pages/admin/services/{index,edit}.tsx`.
  - `tests/Feature/Admin/ServiceAdminTest.php`.
- Modificar: `routes/admin.php`, `pages/admin/business.tsx` (usa `PageHeader`, `FormSection` y `Field`), `admin-nav.ts`

**Interfaces:**
- **Consume:** `Service`, `Faq`, `ReservedSlugs`, `AssetHasAltText`, `ImageField`, `ContentCache`.
- **Produce:**
  - Rutas `admin.services.{index,create,store,edit,update,destroy}`, más `admin.services.reorder` (PUT `/admin/services/order`) y `admin.services.publish` (PATCH `/admin/services/{service}/publish`).
  - Componentes reutilizables (los usan las tareas 7–9):
    - `PageHeader({ eyebrow, title, description?, actions? })`.
    - `FormSection({ title, description, children })`.
    - `Field({ id, label, error?, hint?, counter?: { value: string; max: number }, wide?, children })`.
    - `SortableList<T extends { id: number | string }>({ items, onReorder(ids), renderItem(item, handle) })`.
    - `DragHandle`.
    - `ListField({ id, value: string[], onChange, max, itemMax, addLabel, errors?: Record<string, string>, errorKey })`.
    - `SeoFields({ path, title, description, fallbackTitle, fallbackDescription, onChange, errors })`.
    - `IconPicker({ value, onChange })`.
    - `FaqPicker({ all, value: number[], onChange })`.
    - `useUnsavedChanges(isDirty: boolean): void`.
    - `useSaveShortcut(save: () => void): void`.
    - `Textarea`, `Switch`.

- [x] **Paso 1: tests que fallan** (`tests/Feature/Admin/ServiceAdminTest.php`).

```php
<?php

namespace Tests\Feature\Admin;

use App\Models\Asset;
use App\Models\Faq;
use App\Models\Service;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ServiceAdminTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = ContentSeeder::class;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'slug' => 'window-cleaning-adelaide',
            'title' => 'Window Cleaning',
            'short_title' => 'Window cleaning',
            'heading' => 'Window Cleaning in Adelaide',
            'tag' => 'Inside and out',
            'summary' => 'Streak-free windows, tracks and sills.',
            'cta' => 'Explore Window Cleaning',
            'icon' => 'sparkles',
            'highlights' => ['Streak-free glass', 'Tracks and sills'],
            'faq_ids' => [],
            'image_asset_id' => null,
            'seo_title' => null,
            'meta_description' => null,
            'is_published' => true,
        ], $overrides);
    }

    public function test_index_lists_services_in_order(): void
    {
        $this->actingAs($this->editor())->get('/admin/services')->assertInertia(fn (Assert $page) => $page
            ->component('admin/services/index')
            ->has('services', 4)
            ->where('services.0.slug', 'regular-house-cleaning-adelaide')
            ->where('services.0.path', '/regular-house-cleaning-adelaide'));
    }

    public function test_staff_can_create_a_service_with_ordered_faqs(): void
    {
        $faqs = Faq::ordered()->take(2)->pluck('id')->reverse()->values()->all();

        $this->actingAs($this->editor())
            ->post('/admin/services', $this->payload(['faq_ids' => $faqs]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/services/'.Service::max('id').'/edit');

        $service = Service::firstWhere('slug', 'window-cleaning-adelaide');
        $this->assertSame($faqs, $service->faqs->pluck('id')->all());
        $this->assertSame(4, $service->sort_order);
        $this->get('/window-cleaning-adelaide')->assertOk();
    }

    public function test_slugs_are_validated(): void
    {
        $editor = $this->editor();

        foreach (['admin', 'regular-house-cleaning-adelaide', 'Not A Slug', 'about'] as $slug) {
            $this->actingAs($editor)->post('/admin/services', $this->payload(['slug' => $slug]))->assertSessionHasErrors('slug');
        }
    }

    public function test_images_need_alt_text(): void
    {
        $asset = Asset::create(['width' => 1600, 'height' => 1000]);

        $this->actingAs($this->editor())
            ->post('/admin/services', $this->payload(['image_asset_id' => $asset->id]))
            ->assertSessionHasErrors('image_asset_id');
    }

    public function test_edit_page_has_everything_the_editor_needs(): void
    {
        $service = Service::firstWhere('slug', 'move-in-move-out-cleaning-adelaide');

        $this->actingAs($this->editor())->get("/admin/services/{$service->id}/edit")->assertInertia(fn (Assert $page) => $page
            ->component('admin/services/edit')
            ->where('service.slug', 'move-in-move-out-cleaning-adelaide')
            ->has('service.faq_ids', 3)
            ->has('allFaqs', 9)
            ->has('icons', 10)
            ->where('reservedSlugs', \App\Content\ReservedSlugs::ALL));
    }

    public function test_updates_reach_the_website(): void
    {
        $service = Service::firstWhere('slug', 'event-cleaning-adelaide');
        $this->get('/event-cleaning-adelaide');

        $this->actingAs($this->editor())
            ->put("/admin/services/{$service->id}", $this->payload(['slug' => 'event-cleaning-adelaide', 'heading' => 'Party Cleaning in Adelaide']))
            ->assertSessionHasNoErrors();

        $this->get('/event-cleaning-adelaide')->assertInertia(fn (Assert $page) => $page->where('service.heading', 'Party Cleaning in Adelaide'));
    }

    public function test_services_can_be_reordered_and_unpublished(): void
    {
        $ids = Service::ordered()->pluck('id')->reverse()->values()->all();
        $editor = $this->editor();

        $this->actingAs($editor)->put('/admin/services/order', ['ids' => $ids])->assertSessionHasNoErrors();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('services.0.slug', 'event-cleaning-adelaide'));

        $this->actingAs($editor)->patch("/admin/services/{$ids[0]}/publish", ['is_published' => false]);
        $this->get('/event-cleaning-adelaide')->assertNotFound();
    }

    public function test_only_the_owner_can_delete(): void
    {
        $service = Service::first();

        $this->actingAs($this->editor())->delete("/admin/services/{$service->id}")->assertForbidden();
        $this->actingAs($this->owner())->delete("/admin/services/{$service->id}")->assertRedirect('/admin/services');
        $this->assertModelMissing($service);
    }
}
```

- [x] **Paso 2:** correr → FALLA.

- [x] **Paso 3: backend.**

  `ServiceRequest::rules()`:

```php
return [
    'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
        Rule::unique('services', 'slug')->ignore($this->route('service')), Rule::notIn(ReservedSlugs::ALL)],
    'title' => ['required', 'string', 'max:80'],
    'short_title' => ['required', 'string', 'max:40'],
    'heading' => ['required', 'string', 'max:120'],
    'tag' => ['required', 'string', 'max:60'],
    'summary' => ['required', 'string', 'max:600'],
    'cta' => ['required', 'string', 'max:60'],
    'icon' => ['required', Rule::enum(ServiceIcon::class)],
    'highlights' => ['required', 'array', 'min:1', 'max:6'],
    'highlights.*' => ['required', 'string', 'max:120'],
    'image_asset_id' => ['nullable', 'integer', 'exists:assets,id', new AssetHasAltText],
    'faq_ids' => ['present', 'array', 'max:8'],
    'faq_ids.*' => ['integer', 'distinct', 'exists:faqs,id'],
    'seo_title' => ['nullable', 'string', 'max:70'],
    'meta_description' => ['nullable', 'string', 'max:170'],
    'is_published' => ['required', 'boolean'],
];
```

  Mensajes propios:
  - `slug.not_in` → "This address is reserved for another page."
  - `slug.regex` → "Use lowercase letters, numbers and dashes only."

  `ServiceController`:
  - `index()`: renderiza `admin/services/index` con `services` = `Service::ordered()->with('image.media')->get()`, mapeado a `{ id, title, slug, path, tag, icon, is_published, thumb }` (`thumb` = URL de la miniatura de la imagen, o `null`).
  - `create()` y `edit(Service)`: renderizan `admin/services/edit` con:
    - `service`: `null` o `{ id, …campos, highlights, image: image?->toImage(), faq_ids: faqs->pluck('id') }`.
    - `allFaqs`: `Faq::ordered()->get(['id', 'question', 'is_published'])`.
    - `icons`: `array_column(ServiceIcon::cases(), 'value')`.
    - `reservedSlugs`: `ReservedSlugs::ALL`.
  - `store(ServiceRequest)`: crea con `sort_order = (Service::max('sort_order') ?? -1) + 1` y llama a `syncFaqs()`. Luego `redirect()->route('admin.services.edit', $service)->with('success', 'Service created.')`.
  - `update(ServiceRequest, Service)`: `update()` + `syncFaqs()` + `back()->with('success', 'Service saved.')`.
  - `reorder(Request)`:
    - Valida `ids` → `required|array` e `ids.*` → `integer|exists:services,id`.
    - `Service::whereKey($id)->update(['sort_order' => $index])` por cada id, dentro de una transacción.
    - `ContentCache::flush()` (un `update` masivo no dispara eventos) + `back()`.
  - `publish(Request, Service)`: valida `is_published` boolean, hace `update()` y responde `back()->with('success', $service->is_published ? 'Service published.' : 'Service hidden from the website.')`.
  - `destroy(Service)`: `delete()` + `redirect()->route('admin.services.index')->with('success', 'Service deleted.')`.
  - `syncFaqs()`:

```php
private function syncFaqs(Service $service, array $ids): void
{
    $service->faqs()->sync(collect($ids)->values()->mapWithKeys(fn (int $id, int $index) => [$id => ['sort_order' => $index]])->all());
    ContentCache::flush(); // pivot changes fire no model events
}
```

  Rutas (`order` antes del `resource`):

```php
Route::put('services/order', [ServiceController::class, 'reorder'])->name('admin.services.reorder');
Route::patch('services/{service}/publish', [ServiceController::class, 'publish'])->name('admin.services.publish');
Route::delete('services/{service}', [ServiceController::class, 'destroy'])->middleware('can:delete-content')->name('admin.services.destroy');
Route::resource('services', ServiceController::class)->except(['show', 'destroy'])->names('admin.services');
```

- [x] **Paso 4:** `php artisan test --filter=ServiceAdminTest` → PASA.

- [x] **Paso 5: piezas reutilizables.**
  - `ui/textarea.tsx`: el `Textarea` de shadcn, con las mismas clases base que `ui/input.tsx` y `min-h-24`.
  - `ui/switch.tsx`: el `Switch` de shadcn sobre `@radix-ui/react-switch`. `data-[state=checked]:bg-teal-deep`, con el pulgar en `bg-paper`.
  - `page-header.tsx`: se extrae el `<header>` de `business.tsx` (eyebrow `text-teal-deep` en mayúsculas, `h1` `font-display text-4xl`, descripción `text-ink-soft`, acciones a la derecha).
  - `form-section.tsx`: se extraen `Section` (renombrado `FormSection`) y `Field` de `business.tsx`. `Field` gana `counter` y muestra `12/60` a la derecha del label (`text-red-700` si se pasa del máximo).
  - `business.tsx` pasa a importar `PageHeader`, `FormSection` y `Field`, sin cambio visual.
  - `sortable.tsx`:

```tsx
import { closestCenter, DndContext, KeyboardSensor, PointerSensor, useSensor, useSensors, type DragEndEvent } from '@dnd-kit/core';
import { arrayMove, SortableContext, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { GripVertical } from 'lucide-react';
import { type HTMLAttributes, type ReactNode } from 'react';

type Handle = HTMLAttributes<HTMLButtonElement>;

export function DragHandle(props: Handle) {
    return (
        <button type="button" aria-label="Drag to reorder" className="text-ink-soft hover:text-teal-deep cursor-grab touch-none rounded p-1 active:cursor-grabbing" {...props}>
            <GripVertical className="size-4" />
        </button>
    );
}

function SortableRow({ id, children }: { id: number | string; children: (handle: Handle) => ReactNode }) {
    const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({ id });

    return (
        <li ref={setNodeRef} style={{ transform: CSS.Transform.toString(transform), transition }} className={isDragging ? 'relative z-10 opacity-90 shadow-lg' : undefined}>
            {children({ ...attributes, ...listeners })}
        </li>
    );
}

/** Drag (or keyboard: space, arrows, space) to reorder; reports the new id order. */
export function SortableList<T extends { id: number | string }>({ items, onReorder, renderItem, className }: {
    items: T[];
    onReorder: (ids: T['id'][]) => void;
    renderItem: (item: T, handle: Handle) => ReactNode;
    className?: string;
}) {
    const sensors = useSensors(useSensor(PointerSensor, { activationConstraint: { distance: 4 } }), useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }));

    const onDragEnd = ({ active, over }: DragEndEvent) => {
        if (!over || active.id === over.id) return;
        const ids = items.map((item) => item.id);
        onReorder(arrayMove(ids, ids.indexOf(active.id as T['id']), ids.indexOf(over.id as T['id'])));
    };

    return (
        <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={onDragEnd}>
            <SortableContext items={items.map((item) => item.id)} strategy={verticalListSortingStrategy}>
                <ul className={className}>
                    {items.map((item) => (
                        <SortableRow key={item.id} id={item.id}>
                            {(handle) => renderItem(item, handle)}
                        </SortableRow>
                    ))}
                </ul>
            </SortableContext>
        </DndContext>
    );
}
```

  - `list-field.tsx`:
    - Usa `SortableList` sobre `value.map((text, index) => ({ id: index, text }))`. Al reordenar, recompone el array con el nuevo orden de índices.
    - Cada fila tiene `DragHandle`, `Input` (`maxLength={itemMax}`) y un botón quitar (`X`, `aria-label="Remove item"`).
    - Debajo va el botón "+ {addLabel}", deshabilitado al llegar a `max`.
    - El error de cada ítem sale de `errors[`${errorKey}.${index}`]` y el error general de `errors[errorKey]`.
  - `seo-fields.tsx`:
    - Dos campos: "Search title" (contador /60, placeholder = `fallbackTitle`) y "Search description" (`Textarea`, contador /155, placeholder = `fallbackDescription`).
    - Debajo, la vista previa del resultado de Google: URL `maidora.com.au › {path sin /}` en `text-ink-soft`, título en `#1a0dab` (único color fuera de los tokens, permitido porque imita a Google) truncado a 60, y la descripción truncada a 155.
    - Nota "Leave empty to use the default".
  - `icon-picker.tsx`: grilla de botones (`role="radiogroup"`) con cada `SERVICE_ICONS[name]`. El seleccionado lleva `bg-teal-deep text-white` y los demás `bg-mint text-teal-deep`.
  - `faq-picker.tsx`:
    - Muestra las FAQs elegidas en un `SortableList`: pregunta, un `Badge` "Hidden" si `!is_published` y el botón quitar.
    - Debajo, un `Select` "Add a question…" con las FAQs no elegidas. Máximo 8.
  - `use-unsaved-changes.ts`:

```ts
import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

const MESSAGE = 'You have unsaved changes. Leave without saving?';

/** Warns before closing the tab or visiting another page while a form is dirty. Saves (non-GET visits) pass through. */
export function useUnsavedChanges(isDirty: boolean) {
    const dirty = useRef(isDirty);
    dirty.current = isDirty;

    useEffect(() => {
        const onBeforeUnload = (event: BeforeUnloadEvent) => {
            if (dirty.current) event.preventDefault();
        };
        window.addEventListener('beforeunload', onBeforeUnload);
        const removeRouterGuard = router.on('before', (event) => {
            if (dirty.current && event.detail.visit.method === 'get' && !window.confirm(MESSAGE)) event.preventDefault();
        });

        return () => {
            window.removeEventListener('beforeunload', onBeforeUnload);
            removeRouterGuard();
        };
    }, []);
}
```

  - `use-save-shortcut.ts`: escucha `keydown`. Con `(event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's'`, hace `preventDefault()` y llama a `save()`. Guarda `save` en una ref para no re-suscribirse en cada render.

- [x] **Paso 6: pantallas.**
  - `services/index.tsx`:
    - `PageHeader` (eyebrow "Content", título "Services", descripción "What you offer, in the order it appears on the website.", acción "New service").
    - Tarjeta `paper` con `SortableList`. Cada fila lleva:
      - `DragHandle`.
      - Miniatura 56 px o el ícono del servicio sobre `bg-mint`.
      - Título (`font-display`), `tag` y `path`.
      - `Switch` "Published", que llama a `router.patch(route('admin.services.publish', id), { is_published }, { preserveScroll: true })`.
      - Enlace "Edit".
    - Al reordenar se actualiza el estado local al instante y se llama a `router.put(route('admin.services.reorder'), { ids }, { preserveScroll: true })`.
    - Las filas entran con `fadeUp` escalonado.
    - Estado vacío: destello + "Add your first service".
  - `services/edit.tsx`: formulario `useForm` con todos los campos del `ServiceRequest`. `image` se guarda en estado aparte y se envía `image_asset_id`. Layout de dos columnas en `lg`:
    - **Columna principal (tarjetas `FormSection`):**
      - **Basics:** `title`, `short_title` (hint "Used in the quote form and menus") y `slug`.
        - El `slug` lleva el prefijo `maidora.com.au/` y, al crear, se autogenera desde `title` hasta que el usuario lo toque.
        - Si el slug está en `reservedSlugs`, se avisa en el cliente.
        - Al editar un slug existente aparece el aviso "Changing the address creates an automatic redirect from the old one."
      - **Card & page header:** `tag`, `heading`, `summary` (`Textarea`, contador /600), `cta` e `IconPicker`.
      - **Ideal for:** `ListField` de `highlights` (máx. 6).
      - **Photo:** `ImageField`, con el hint "Used when the page is shared on social media. It will also appear on the redesigned page."
      - **FAQs:** `FaqPicker`.
    - **Columna lateral (`sticky top-24`):**
      - Tarjeta "Publish": `Switch` `is_published`, el estado ("Live on the website" / "Hidden"), "View on site ↗" si está publicado, el botón "Save" (spinner + `disabled={!isDirty}`) y "Delete service" solo si `auth.can.deleteContent`, con `confirm()`.
      - Tarjeta "Search & sharing": `SeoFields` con `path = '/' + slug`, `fallbackTitle = heading + ' | Maidora Cleaning Services'` y `fallbackDescription` = el resumen truncado.
    - `useUnsavedChanges(isDirty)` y `useSaveShortcut(submit)`.
    - Después de un `store` exitoso, el redirect lleva a `edit`.
  - `admin-nav.ts`: en el grupo Content, antes de Media, `{ title: 'Services', href: '/admin/services', icon: BrushCleaning }`. Si esa versión de lucide no tiene `BrushCleaning`, usar `Sparkles`.

- [x] **Paso 7: checkpoint.**
  - Suite completa en verde.
  - `npm run build` y `npx tsc --noEmit` OK.
  - Revisión visual a 1440 y 375 px del índice y del editor.
  - Prueba manual:
    - Crear un servicio, cambiarle el slug y comprobar que la URL vieja redirige.
    - Ordenar los servicios y comprobar el orden en la home.
    - Intentar salir con cambios sin guardar y comprobar que aparece el aviso.

---

### Tarea 7: Admin de FAQs

**Archivos:**
- Crear: `app/Http/Controllers/Admin/FaqController.php`, `app/Http/Requests/Admin/FaqRequest.php`, `pages/admin/faqs/index.tsx`, `tests/Feature/Admin/FaqAdminTest.php`
- Modificar: `routes/admin.php`, `admin-nav.ts`

**Interfaces:**
- **Consume:** `Faq`, `SortableList`, `PageHeader`, `Field`, `Textarea`, `Switch`, `ContentCache`.
- **Produce:** rutas `admin.faqs.index` (GET `/admin/faqs`), `admin.faqs.store` (POST), `admin.faqs.update` (PUT `/admin/faqs/{faq}`), `admin.faqs.reorder` (PUT `/admin/faqs/order`) y `admin.faqs.destroy` (DELETE, `can:delete-content`).

- [x] **Paso 1: tests que fallan.**

```php
<?php

namespace Tests\Feature\Admin;

use App\Models\Faq;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FaqAdminTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = ContentSeeder::class;

    public function test_index_lists_faqs_with_the_services_that_use_them(): void
    {
        $this->actingAs($this->editor())->get('/admin/faqs')->assertInertia(fn (Assert $page) => $page
            ->component('admin/faqs/index')
            ->has('faqs', 9)
            ->where('faqs.0.question', 'How much does house cleaning cost in Adelaide?')
            ->where('faqs.0.services', ['Once-Off House Cleaning', 'Event Cleaning']));
    }

    public function test_staff_can_add_and_edit_faqs(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->post('/admin/faqs', [
            'question' => 'Do you bring your own supplies?', 'answer' => 'Yes, we bring everything needed.',
            'is_published' => true, 'show_on_home' => true,
        ])->assertSessionHasNoErrors();

        $faq = Faq::firstWhere('question', 'Do you bring your own supplies?');
        $this->assertSame(9, $faq->sort_order);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('faqs', 10));

        $this->actingAs($editor)->put("/admin/faqs/{$faq->id}", [
            'question' => 'Do you bring your own supplies?', 'answer' => 'Yes.', 'is_published' => true, 'show_on_home' => false,
        ])->assertSessionHasNoErrors();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('faqs', 9));
    }

    public function test_faqs_are_validated(): void
    {
        $this->actingAs($this->editor())->post('/admin/faqs', ['question' => '', 'answer' => str_repeat('a', 1501)])
            ->assertSessionHasErrors(['question', 'answer', 'is_published', 'show_on_home']);
    }

    public function test_faqs_can_be_reordered(): void
    {
        $ids = Faq::ordered()->pluck('id')->reverse()->values()->all();

        $this->actingAs($this->editor())->put('/admin/faqs/order', ['ids' => $ids])->assertSessionHasNoErrors();

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('faqs.0.question', 'Which Adelaide suburbs do you service?'));
    }

    public function test_unpublished_faqs_leave_service_pages(): void
    {
        Faq::firstWhere('question', 'Can Maidora clean before or after an event?')->update(['is_published' => false]);

        $this->get('/event-cleaning-adelaide')->assertInertia(fn (Assert $page) => $page->has('faqs', 2));
    }

    public function test_only_the_owner_can_delete(): void
    {
        $faq = Faq::first();

        $this->actingAs($this->editor())->delete("/admin/faqs/{$faq->id}")->assertForbidden();
        $this->actingAs($this->owner())->delete("/admin/faqs/{$faq->id}")->assertSessionHas('success');
        $this->assertModelMissing($faq);
        $this->assertDatabaseMissing('faq_service', ['faq_id' => $faq->id]);
    }
}
```

- [x] **Paso 2:** correr → FALLA.

- [x] **Paso 3: backend.**
  - `FaqRequest`: `question` → `required|string|max:200`; `answer` → `required|string|max:1500`; `is_published` → `required|boolean`; `show_on_home` → `required|boolean`.
  - `FaqController`:
    - `index()`: renderiza `admin/faqs/index` con `faqs` = `Faq::ordered()->with(['services' => fn ($q) => $q->ordered()])->get()`, mapeado a `{ id, question, answer, is_published, show_on_home, services: titles[] }`.
    - `store()`: `sort_order = (Faq::max('sort_order') ?? -1) + 1` y `back()->with('success', 'Question added.')`.
    - `update()`: `back()->with('success', 'Question saved.')`.
    - `reorder()`: igual que en servicios, con `ContentCache::flush()`.
    - `destroy()`: `back()->with('success', 'Question deleted.')`.
  - Rutas, con `faqs/order` antes de `faqs/{faq}`:

```php
Route::get('faqs', [FaqController::class, 'index'])->name('admin.faqs.index');
Route::post('faqs', [FaqController::class, 'store'])->name('admin.faqs.store');
Route::put('faqs/order', [FaqController::class, 'reorder'])->name('admin.faqs.reorder');
Route::put('faqs/{faq}', [FaqController::class, 'update'])->name('admin.faqs.update');
Route::delete('faqs/{faq}', [FaqController::class, 'destroy'])->middleware('can:delete-content')->name('admin.faqs.destroy');
```

- [x] **Paso 4:** `php artisan test --filter=FaqAdminTest` → PASA.

- [x] **Paso 5: pantalla** `faqs/index.tsx`.
  - `PageHeader` (eyebrow "Content", título "FAQs", acción "Add question").
  - Filtros con indicador deslizante (`layoutId`): All · On the home page · Hidden.
  - `SortableList` de filas. Cada fila lleva:
    - `DragHandle` y la pregunta (`font-display`).
    - Chips de los servicios que la usan (`bg-mint`).
    - Insignias "Home" / "Hidden".
    - Botón "Edit".
  - El orden solo se puede arrastrar con el filtro "All"; con otro filtro activo, los handles se ocultan.
  - "Add question" y "Edit" abren un `Dialog` con un `useForm` propio:
    - `question` (contador /200) y `answer` (`Textarea`, contador /1500).
    - `Switch` "Published" y "Show on the home page".
    - Nota "Link questions to a service from the service editor."
    - "Delete" solo para el owner.
  - Al guardar se cierra el diálogo y aparece el toast vía flash.
- [x] **Paso 6: navegación.** En Content, después de Services: `{ title: 'FAQs', href: '/admin/faqs', icon: MessageCircleQuestion }`.
- [x] **Paso 7: checkpoint.** Suite en verde, build OK y revisión visual a 1440 y 375 px.

---

### Tarea 8: Admin de Service areas

**Archivos:**
- Crear: `app/Http/Controllers/Admin/ServiceAreaController.php`, `app/Http/Requests/Admin/ServiceAreaRequest.php`, `pages/admin/service-areas/index.tsx`, `tests/Feature/Admin/ServiceAreaAdminTest.php`
- Modificar: `routes/admin.php`, `admin-nav.ts`

**Interfaces:**
- **Consume:** `ServiceArea`, `Region`, `PageHeader`, `Field`, `Switch`.
- **Produce:** rutas `admin.areas.index` (GET `/admin/service-areas`), `admin.areas.store` (POST), `admin.areas.update` (PUT `/admin/service-areas/{area}`) y `admin.areas.destroy` (DELETE, `can:delete-content`). El parámetro `{area}` se enlaza a `ServiceArea` con `Route::model('area', ServiceArea::class)` en `AppServiceProvider::boot()`.

- [x] **Paso 1: tests que fallan.**

```php
<?php

namespace Tests\Feature\Admin;

use App\Models\ServiceArea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ServiceAreaAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_groups_suburbs_by_region(): void
    {
        ServiceArea::factory()->create(['suburb' => 'Norwood', 'postcode' => '5067', 'region' => 'east']);
        ServiceArea::factory()->create(['suburb' => 'Glenelg', 'postcode' => '5045', 'region' => 'south', 'is_serviced' => false]);

        $this->actingAs($this->editor())->get('/admin/service-areas')->assertInertia(fn (Assert $page) => $page
            ->component('admin/service-areas/index')
            ->has('regions', 5)
            ->where('regions.1.value', 'east')
            ->where('regions.1.label', 'Eastern suburbs')
            ->where('regions.1.areas.0.suburb', 'Norwood')
            ->where('regions.2.areas.0.is_serviced', false));
    }

    public function test_staff_can_add_and_edit_suburbs(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->post('/admin/service-areas', ['suburb' => 'Prospect', 'postcode' => '5082', 'region' => 'north', 'is_serviced' => true])
            ->assertSessionHasNoErrors();

        $area = ServiceArea::firstWhere('suburb', 'Prospect');
        $this->actingAs($editor)->put("/admin/service-areas/{$area->id}", ['suburb' => 'Prospect', 'postcode' => '5082', 'region' => 'north', 'is_serviced' => false])
            ->assertSessionHasNoErrors();

        $this->assertFalse($area->fresh()->is_serviced);
    }

    public function test_suburbs_are_validated(): void
    {
        ServiceArea::factory()->create(['suburb' => 'Unley', 'postcode' => '5061']);
        $editor = $this->editor();

        $this->actingAs($editor)->post('/admin/service-areas', ['suburb' => '', 'postcode' => '3000', 'region' => 'mars', 'is_serviced' => true])
            ->assertSessionHasErrors(['suburb', 'postcode', 'region']);
        $this->actingAs($editor)->post('/admin/service-areas', ['suburb' => 'Unley', 'postcode' => '5061', 'region' => 'south', 'is_serviced' => true])
            ->assertSessionHasErrors('suburb');
    }

    public function test_only_the_owner_can_delete(): void
    {
        $area = ServiceArea::factory()->create();

        $this->actingAs($this->editor())->delete("/admin/service-areas/{$area->id}")->assertForbidden();
        $this->actingAs($this->owner())->delete("/admin/service-areas/{$area->id}")->assertSessionHas('success');
        $this->assertModelMissing($area);
    }
}
```

- [x] **Paso 2:** correr → FALLA.

- [x] **Paso 3: backend.**
  - `ServiceAreaRequest`:
    - `suburb` → `required|string|max:60`, más `Rule::unique('service_areas')->where('postcode', $this->input('postcode'))->ignore($this->route('area'))`.
    - `postcode` → `required|regex:/^5\d{3}$/`.
    - `region` → `required|Rule::enum(Region::class)`.
    - `is_serviced` → `required|boolean`.
    - Mensajes:
      - `postcode.regex` → "Use a 4-digit South Australian postcode (5xxx)."
      - `suburb.unique` → "This suburb is already on the list."
  - `ServiceAreaController::index()`: `regions` = una entrada por cada `Region::cases()`, con la forma `{ value, label, areas: [{ id, suburb, postcode, is_serviced }] }`, ordenadas por suburbio. `store`, `update` y `destroy` hacen `back()->with('success', …)`.
  - Rutas:

```php
Route::get('service-areas', [ServiceAreaController::class, 'index'])->name('admin.areas.index');
Route::post('service-areas', [ServiceAreaController::class, 'store'])->name('admin.areas.store');
Route::put('service-areas/{area}', [ServiceAreaController::class, 'update'])->name('admin.areas.update');
Route::delete('service-areas/{area}', [ServiceAreaController::class, 'destroy'])->middleware('can:delete-content')->name('admin.areas.destroy');
```

- [x] **Paso 4:** `php artisan test --filter=ServiceAreaAdminTest` → PASA.

- [x] **Paso 5: pantalla** `service-areas/index.tsx`.
  - `PageHeader`: eyebrow "Content", título "Service areas" y descripción "Suburbs Maidora covers. Soon this list powers the suburb checker on the website."
  - Formulario en línea arriba: suburb, postcode, `Select` de region y "Add suburb". Después de agregar, el foco vuelve a suburb para cargar varios seguidos.
  - Buscador que filtra en el cliente.
  - Grilla de 5 columnas en `xl` (1 en móvil), una por región, con título y contador.
  - Cada suburbio es un chip: `bg-mint` si está atendido, o `bg-sand line-through` si está en pausa.
  - Al hacer clic en un chip se abre un `Dialog` para editar sus campos, con el `Switch` "We currently service this suburb" y "Delete" (solo owner).
  - Los chips entran y salen con `AnimatePresence` + `layout`.
- [x] **Paso 6: navegación.** En Content, después de FAQs: `{ title: 'Service areas', href: '/admin/service-areas', icon: MapPin }`.
- [x] **Paso 7: checkpoint.** Suite en verde, build OK y revisión visual.

---

### Tarea 9: Editor de la Home con borrador, vista previa en vivo y revisiones

**Archivos:**
- Crear:
  - `app/Http/Controllers/Admin/HomePageController.php`.
  - `resources/js/components/site/preview.ts`.
  - `resources/js/components/admin/{home-fields.ts,section-form.tsx,repeater-field.tsx}`.
  - `resources/js/pages/admin/pages/home.tsx`.
  - `tests/Feature/Admin/HomePageEditorTest.php`.
- Modificar: `routes/admin.php`, `resources/js/pages/home.tsx` (usa `usePreviewContent`), `admin-nav.ts`, `pages/admin/dashboard.tsx` (acceso rápido)

**Interfaces:**
- **Consume:** `Page`, `HomePage`, `PageRepository`, `ServiceRepository`, `FaqRepository`, `AssetHasAltText`, `ListField`, `SortableList`, `SeoFields`, `ImageField`, `useUnsavedChanges`, `useSaveShortcut`.
- **Produce:**
  - Rutas:
    - `admin.pages.home.edit` (GET `/admin/pages/home`).
    - `admin.pages.home.draft` (PUT `/admin/pages/home/draft`).
    - `admin.pages.home.publish` (POST `/admin/pages/home/publish`).
    - `admin.pages.home.discard` (DELETE `/admin/pages/home/draft`).
    - `admin.pages.home.restore` (POST `/admin/pages/home/revisions/{revision}/restore`).
    - `admin.pages.home.preview` (GET `/admin/pages/home/preview`).
    - `admin.pages.home.seo` (PUT `/admin/pages/home/seo`).
  - `PREVIEW_MESSAGE = 'maidora:preview'` y `usePreviewContent<T>(content: T, enabled: boolean): T`.
  - `RepeaterField<T>({ value, onChange, max, addLabel, newItem, renderItem(item, update, index) })`.
  - `HOME_SECTIONS: HomeSectionConfig[]` y `<SectionForm section content onChange errors />`.

- [x] **Paso 1: tests que fallan.**

```php
<?php

namespace Tests\Feature\Admin;

use App\Content\HomePage;
use App\Models\Asset;
use App\Models\Page;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomePageEditorTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = ContentSeeder::class;

    private function content(array $hero = []): array
    {
        $content = HomePage::defaults();
        $content['hero'] = array_merge($content['hero'], $hero);

        return $content;
    }

    public function test_editor_opens_with_content_revisions_and_preview_url(): void
    {
        $this->actingAs($this->editor())->get('/admin/pages/home')->assertInertia(fn (Assert $page) => $page
            ->component('admin/pages/home')
            ->where('page.content.hero.title', 'House Cleaning in Adelaide,')
            ->where('page.hasDraft', false)
            ->where('hideable', HomePage::HIDEABLE)
            ->where('previewUrl', route('admin.pages.home.preview'))
            ->has('revisions', 0));
    }

    public function test_a_draft_stays_private_until_published(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->put('/admin/pages/home/draft', ['content' => $this->content(['title' => 'Draft title,'])])
            ->assertSessionHasNoErrors();

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('content.hero.title', 'House Cleaning in Adelaide,'));
        $this->actingAs($editor)->get('/admin/pages/home/preview')
            ->assertSee('noindex', false)
            ->assertInertia(fn (Assert $page) => $page->component('home')->where('preview', true)->where('content.hero.title', 'Draft title,'));
        $this->actingAs($editor)->get('/admin/pages/home')->assertInertia(fn (Assert $page) => $page->where('page.hasDraft', true));
    }

    public function test_drafts_may_be_incomplete_but_publishing_may_not(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->put('/admin/pages/home/draft', ['content' => $this->content(['title' => ''])])->assertSessionHasNoErrors();
        $this->actingAs($editor)->post('/admin/pages/home/publish', ['content' => $this->content(['title' => ''])])
            ->assertSessionHasErrors('content.hero.title');

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('content.hero.title', 'House Cleaning in Adelaide,'));
    }

    public function test_publishing_updates_the_site_and_records_a_revision(): void
    {
        $content = $this->content(['title' => 'Fresh homes,']);
        $content['ticker']['visible'] = false;

        $this->actingAs($this->editor())->post('/admin/pages/home/publish', ['content' => $content])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('content.hero.title', 'Fresh homes,')
            ->where('content.ticker.visible', false));
        $this->assertSame(1, Page::home()->revisions()->count());
        $this->assertNull(Page::home()->draft_content);
    }

    public function test_a_revision_can_be_restored_into_the_draft(): void
    {
        $editor = $this->editor();
        $this->actingAs($editor)->post('/admin/pages/home/publish', ['content' => $this->content(['tagline' => 'First'])]);
        $first = Page::home()->revisions()->first();
        $this->actingAs($editor)->post('/admin/pages/home/publish', ['content' => $this->content(['tagline' => 'Second'])]);

        $this->actingAs($editor)->post("/admin/pages/home/revisions/{$first->id}/restore")->assertSessionHas('success');

        $this->assertSame('First', Page::home()->draft_content['hero']['tagline']);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('content.hero.tagline', 'Second'));
    }

    public function test_a_draft_can_be_discarded(): void
    {
        $editor = $this->editor();
        $this->actingAs($editor)->put('/admin/pages/home/draft', ['content' => $this->content(['title' => 'Nope,'])]);

        $this->actingAs($editor)->delete('/admin/pages/home/draft')->assertSessionHas('success');

        $this->assertNull(Page::home()->draft_content);
    }

    public function test_seo_changes_apply_immediately(): void
    {
        $asset = Asset::create(['width' => 1600, 'height' => 1000, 'alt' => 'Bright lounge room']);

        $this->actingAs($this->editor())->put('/admin/pages/home/seo', [
            'seo_title' => 'Maidora | House Cleaning Adelaide', 'meta_description' => 'Tailored home cleaning across Adelaide.', 'og_image_id' => $asset->id,
        ])->assertSessionHasNoErrors();

        $this->get('/')
            ->assertSee('<title inertia>Maidora | House Cleaning Adelaide</title>', false)
            ->assertInertia(fn (Assert $page) => $page->where('seo.image.alt', 'Bright lounge room'));
    }

    public function test_the_preview_and_editor_are_staff_only(): void
    {
        $this->get('/admin/pages/home/preview')->assertRedirect('/login');
        $this->actingAs(\App\Models\User::factory()->create())->get('/admin/pages/home')->assertForbidden();
    }
}
```

- [x] **Paso 2:** correr → FALLA.

- [x] **Paso 3: backend.**

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Content\FaqRepository;
use App\Content\HomePage;
use App\Content\PageRepository;
use App\Content\ServiceRepository;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageRevision;
use App\Rules\AssetHasAltText;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomePageController extends Controller
{
    public function edit(): Response
    {
        $page = Page::home()->load(['editor:id,name', 'ogImage.media']);

        return Inertia::render('admin/pages/home', [
            'page' => [
                'content' => HomePage::hydrate($page->draft_content ?? $page->content),
                'hasDraft' => $page->draft_content !== null,
                'publishedAt' => $page->published_at?->toIso8601String(),
                'updatedAt' => $page->updated_at?->toIso8601String(),
                'updatedBy' => $page->editor?->name,
            ],
            'seo' => [
                'title' => $page->seo_title,
                'description' => $page->meta_description,
                'image' => $page->ogImage?->toImage(),
            ],
            'seoDefaults' => HomePage::SEO_DEFAULTS,
            'revisions' => $page->revisions()->with('user:id,name')->latest('id')->take(20)->get()
                ->map(fn (PageRevision $revision) => [
                    'id' => $revision->id,
                    'createdAt' => $revision->created_at?->toIso8601String(),
                    'user' => $revision->user?->name,
                ]),
            'hideable' => HomePage::HIDEABLE,
            'previewUrl' => route('admin.pages.home.preview'),
        ]);
    }

    public function saveDraft(Request $request): RedirectResponse
    {
        $data = $request->validate(['content' => ['required', 'array'], ...HomePage::rules(draft: true)]);
        Page::home()->saveDraft(HomePage::hydrate($data['content']), $request->user());

        return back();
    }

    public function publish(Request $request): RedirectResponse
    {
        $data = $request->validate(['content' => ['required', 'array'], ...HomePage::rules()]);
        $page = Page::home();
        $page->saveDraft(HomePage::hydrate($data['content']), $request->user());
        $page->publish($request->user());

        return back()->with('success', 'Home page published.');
    }

    public function discard(): RedirectResponse
    {
        Page::home()->discardDraft();

        return back()->with('success', 'Draft discarded.');
    }

    public function restore(Request $request, PageRevision $revision): RedirectResponse
    {
        $page = Page::home();
        abort_unless($revision->page_id === $page->id, 404);
        $page->restore($revision, $request->user());

        return back()->with('success', 'Revision loaded into your draft. Publish to make it live.');
    }

    public function updateSeo(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'seo_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:170'],
            'og_image_id' => ['nullable', 'integer', 'exists:assets,id', new AssetHasAltText],
        ]);
        Page::home()->update($data);

        return back()->with('success', 'Search & sharing details saved.');
    }

    /** The public home rendered with the draft; the editor streams unsaved edits in via postMessage. */
    public function preview(PageRepository $pages, ServiceRepository $services, FaqRepository $faqs): Response
    {
        $seo = $pages->homeSeo();

        return Inertia::render('home', [
            'content' => $pages->homeDraft(),
            'seo' => $seo,
            'services' => $services->published(),
            'faqs' => $faqs->forHome(),
            'contact' => Settings::publicContact(),
            'preview' => true,
        ])->withViewData(['meta' => ['title' => 'Preview · '.$seo['title'], 'description' => $seo['description'], 'noindex' => true]]);
    }
}
```

  Rutas:

```php
Route::prefix('pages/home')->name('admin.pages.home.')->controller(HomePageController::class)->group(function () {
    Route::get('/', 'edit')->name('edit');
    Route::get('preview', 'preview')->name('preview');
    Route::put('draft', 'saveDraft')->name('draft');
    Route::delete('draft', 'discard')->name('discard');
    Route::post('publish', 'publish')->name('publish');
    Route::put('seo', 'updateSeo')->name('seo');
    Route::post('revisions/{revision}/restore', 'restore')->name('restore');
});
```

- [x] **Paso 4:** `php artisan test --filter=HomePageEditorTest` → PASA.

- [x] **Paso 5: vista previa del lado público.**
  - `components/site/preview.ts`:

```ts
import { useEffect, useState } from 'react';

export const PREVIEW_MESSAGE = 'maidora:preview';

/**
 * In the admin's preview iframe, unsaved editor content arrives via postMessage
 * and replaces the server props, so the page updates as the owner types.
 */
export function usePreviewContent<T>(content: T, enabled: boolean): T {
    const [live, setLive] = useState(content);

    useEffect(() => setLive(content), [content]);

    useEffect(() => {
        if (!enabled) return;

        const onMessage = (event: MessageEvent) => {
            if (event.origin !== window.location.origin || event.data?.type !== PREVIEW_MESSAGE) return;
            setLive(event.data.content as T);
        };
        window.addEventListener('message', onMessage);
        window.parent.postMessage({ type: `${PREVIEW_MESSAGE}:ready` }, window.location.origin);

        return () => window.removeEventListener('message', onMessage);
    }, [enabled]);

    return live;
}
```

  - `pages/home.tsx`: recibe `preview?: boolean` y hace `const live = usePreviewContent(content, Boolean(preview));`. Todas las secciones leen de `live`.

- [x] **Paso 6: configuración de campos** (`home-fields.ts`). Espeja `HomePage::rules()`; los máximos tienen que coincidir.

```ts
import { type HomeSectionKey } from '@/types/content';

export type TextField = { key: string; label: string; type: 'text' | 'textarea'; max: number; hint?: string };
export type ListFieldDef = { key: string; label: string; type: 'list'; max: number; itemMax: number; addLabel: string; hint?: string };
export type RepeaterFieldDef = { key: string; label: string; type: 'repeater'; max: number; addLabel: string; itemFields: TextField[] };
export type FieldDef = TextField | ListFieldDef | RepeaterFieldDef;

export interface HomeSectionConfig {
    key: HomeSectionKey;
    label: string;
    description: string;
    fields: FieldDef[];
}

const text = (key: string, label: string, max: number, hint?: string): TextField => ({ key, label, type: 'text', max, hint });
const area = (key: string, label: string, max: number, hint?: string): TextField => ({ key, label, type: 'textarea', max, hint });
const list = (key: string, label: string, max: number, itemMax: number, addLabel: string, hint?: string): ListFieldDef => ({ key, label, type: 'list', max, itemMax, addLabel, hint });
const eyebrow = text('eyebrow', 'Small heading', 40);

export const HOME_SECTIONS: HomeSectionConfig[] = [
    {
        key: 'hero', label: 'Hero', description: 'The first thing visitors see.',
        fields: [
            text('eyebrow', 'Small heading', 80),
            text('title', 'Headline', 80),
            text('title_emphasis', 'Headline, highlighted part', 60, 'Shown in teal italics after the headline.'),
            text('tagline', 'Tagline', 140),
            area('intro', 'Introduction', 400),
            text('primary_cta', 'Main button', 40),
            text('secondary_cta', 'Second button', 40),
            list('badges', 'Highlights under the buttons', 4, 50, 'Add highlight'),
        ],
    },
    { key: 'ticker', label: 'Scrolling banner', description: 'The dark band that scrolls sideways.', fields: [list('items', 'Phrases', 8, 50, 'Add phrase')] },
    {
        key: 'approach', label: 'Our approach', description: '“A clean home should give you time back.”',
        fields: [eyebrow, text('title', 'Title', 100), area('quote', 'Quote', 200), area('body', 'Text', 500), list('not_list', '“No …” list', 4, 80, 'Add line'), text('promise', 'Promise', 100), text('cta', 'Button', 40)],
    },
    {
        key: 'services', label: 'Services', description: 'The cards come from Services; edit the copy around them here.',
        fields: [eyebrow, text('title', 'Title', 100), area('intro', 'Introduction', 300), text('help_title', '“Not sure” title', 80), area('help_body', '“Not sure” text', 250), text('help_cta', '“Not sure” button', 40)],
    },
    {
        key: 'scope', label: 'What’s included', description: 'Also shown on every service page.',
        fields: [
            eyebrow, text('title', 'Title (home page)', 100), text('service_title', 'Title (service pages)', 100), area('intro', 'Introduction', 400),
            text('promise', 'Promise', 150), text('cta', 'Button', 40), text('card_title', 'Checklist title', 40), text('card_note', 'Checklist note', 80),
            { key: 'tasks', label: 'Checklist', type: 'repeater', max: 10, addLabel: 'Add task', itemFields: [text('task', 'Task', 90), text('area', 'Room tag', 30)] },
            text('extra_task', 'Last line', 90), text('extra_label', 'Last line tag', 30),
        ],
    },
    {
        key: 'why', label: 'Why Maidora', description: 'The dark numbered list.',
        fields: [eyebrow, text('title', 'Title', 100), text('cta', 'Button', 40), { key: 'reasons', label: 'Reasons', type: 'repeater', max: 6, addLabel: 'Add reason', itemFields: [text('title', 'Title', 60), area('body', 'Text', 300)] }],
    },
    {
        key: 'steps', label: 'How it works', description: 'Also shown on every service page.',
        fields: [eyebrow, text('title', 'Title', 100), text('cta', 'Button', 40), { key: 'steps', label: 'Steps', type: 'repeater', max: 4, addLabel: 'Add step', itemFields: [text('title', 'Title', 60), area('body', 'Text', 200)] }],
    },
    {
        key: 'areas', label: 'Service areas', description: 'The map section.',
        fields: [eyebrow, text('title', 'Title', 100), list('paragraphs', 'Paragraphs', 3, 400, 'Add paragraph'), area('note', 'Note', 200), text('cta', 'Button', 40), text('map_caption', 'Map caption', 120)],
    },
    {
        key: 'quote', label: 'Quote form', description: 'The text beside the form. Also shown on every service page.',
        fields: [eyebrow, text('title', 'Title', 100), area('intro', 'Introduction', 400), list('next_steps', 'What happens next', 4, 120, 'Add step'), text('privacy_note', 'Privacy note', 150)],
    },
    { key: 'faqs', label: 'FAQs', description: 'Questions come from FAQs; edit the copy beside them here.', fields: [eyebrow, text('title', 'Title', 100), area('intro', 'Introduction', 250), text('link', 'Link text', 60)] },
    {
        key: 'final_cta', label: 'Final call to action', description: 'The teal block before the footer. Also shown on service pages.',
        fields: [text('kicker', 'Small heading', 80), text('title', 'Title', 100), area('body', 'Text', 400), text('primary_cta', 'Main button', 40), text('secondary_cta', 'Second button', 40), list('items', 'Service list', 6, 40, 'Add item')],
    },
];
```

  > Los campos `textarea` de la hero (`intro`) y de las otras secciones usan `area(...)`. Si algún máximo de esta lista no coincide con `HomePage::rules()`, gana el de PHP y hay que corregir este archivo.

- [x] **Paso 7: componentes del editor.**
  - `repeater-field.tsx`:
    - `SortableList` de tarjetas `bg-linen` con `DragHandle`, el número de ítem, `renderItem(item, update, index)` y el botón quitar.
    - "+ {addLabel}" al final, deshabilitado al llegar a `max`.
    - Los ids estables se generan con un contador en una ref (no con el índice) para que dnd-kit no se confunda al quitar ítems.
  - `section-form.tsx`:
    - Recibe `{ section: HomeSectionConfig; value: Record<string, unknown>; onChange(next); errors: Record<string, string> }`.
    - Por cada `FieldDef` renderiza:
      - `Field` + `Input` o `Textarea`, con `counter`.
      - `ListField`, con `errorKey = content.{section}.{key}`.
      - `RepeaterField`, cuyos `itemFields` se renderizan como inputs con `counter`. El error de cada uno sale de `errors['content.{section}.{key}.{i}.{itemKey}']`.
  - `pages/admin/pages/home.tsx`:
    - **Estado:** `useForm({ content: page.content })`.
    - **Barra superior fija:**
      - Título "Home page".
      - Pastilla de estado: "Published" (`bg-mint`) · "Unpublished changes" (`bg-sand`) · "Saving…" · "Saved 10:42". Va animada con `AnimatePresence`.
      - Botones: "Preview" (alterna el panel en `lg` o abre `previewUrl` en una pestaña nueva en móvil), "History", "Search & sharing", "Discard draft" (solo si `hasDraft`, con `confirm`) y **"Publish"** (primario).
    - **Columna izquierda (≈ 260 px):** lista de las 11 secciones de `HOME_SECTIONS`, con un indicador deslizante (`layoutId`) en la activa. Las secciones de `hideable` tienen un botón ojo (`Eye`/`EyeOff`) que alterna `content.{key}.visible`; las ocultas se ven atenuadas con la etiqueta "Hidden". Un punto rojo marca las secciones con errores.
    - **Centro:** `SectionForm` de la sección activa, en una tarjeta `paper` con título y descripción, y una transición `fadeUp` al cambiar de sección.
    - **Derecha (`lg`, ≈ 45 % del ancho):**
      - Un `iframe` de `previewUrl` con el selector de ancho Desktop/Mobile (100 % · 390 px), redondeado y con borde `line`.
      - En cada cambio de `data.content` (debounce de 150 ms), y cuando llega el mensaje `maidora:preview:ready`, se ejecuta `iframe.contentWindow.postMessage({ type: PREVIEW_MESSAGE, content: data.content }, window.location.origin)`.
      - Al cambiar de sección se hace scroll en el iframe hasta el ancla correspondiente si existe (`#services`, `#why-maidora`, `#how-it-works`, `#service-areas`, `#quote`, `#faqs`), con `iframe.contentWindow.document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' })`.
    - **Autoguardado:**
      - 1500 ms después del último cambio: `router.put(route('admin.pages.home.draft'), { content: data.content }, { preserveState: true, preserveScroll: true, only: ['page', 'flash'], onStart: saving, onSuccess: () => { setDefaults(); markSaved(); } })`.
      - `useSaveShortcut` guarda en el momento.
      - `useUnsavedChanges(isDirty)` cubre el intervalo antes del autoguardado.
    - **Publicar:** `post(route('admin.pages.home.publish'), { preserveScroll: true, onError: ir a la primera sección con error })`.
    - **History:** un `Sheet` con la lista de revisiones ("Published 21 Oct, 10:42 · by Sam") y el botón "Restore" → `router.post(route('admin.pages.home.restore', id))`. Después de restaurar, se recarga el formulario con `page.content` (`reset` con los nuevos valores por defecto).
    - **Search & sharing:**
      - Un `Sheet` con un `useForm` propio: `SeoFields` (`path '/'`; los valores por defecto salen de `seoDefaults`) + `ImageField` "Social sharing image" + "Save".
      - Aviso: "These changes go live as soon as you save."
  - `admin-nav.ts`: en Content, primero, `{ title: 'Home page', href: '/admin/pages/home', icon: House }`.
  - `dashboard.tsx`: en "Quick links", agregar "Edit the home page" y "Services" antes de los existentes.

- [x] **Paso 8: checkpoint.**
  - Suite en verde.
  - `npm run build` y `npm run build:ssr` OK; `npx tsc --noEmit` sin errores.
  - Prueba manual:
    - Escribir en el título de la hero y verlo cambiar en la vista previa sin guardar.
    - Esperar el autoguardado.
    - Ocultar el banner y verlo desaparecer en la vista previa.
    - Publicar y ver el cambio en `/` en otra pestaña.
    - Restaurar la revisión anterior y volver a publicar.
  - Revisión visual a 1440 px y a 375 px (en 375 px, sin el panel de vista previa).

---

### Tarea 10: Cierre de la fase

**Archivos:**
- Modificar: `docs/plans/2026-10-20-maidora-v2-plan.md` (§9: marcar la Fase 1 como hecha y anotar lo que pasó a la Fase 2).

- [x] **Paso 1: limpieza.** `grep -rn "SiteContent\|ServiceSlug\|QuoteRequest::SERVICES\|services\.regular" app resources routes tests` no debe devolver nada.
- [x] **Paso 2: comparación visual.**
  1. Con la base local recién sembrada (`php artisan migrate:fresh --seed`, luego `php artisan maidora:make-owner`), repetir las capturas del Paso 0 de la Tarea 1 con las mismas condiciones.
  2. Comparar contra `storage/app/baseline/`. Deben ser idénticas; si no, corregir antes de cerrar.
- [x] **Paso 3: verificación completa.**
  - `php artisan test` en verde.
  - `npm run build` y `npm run build:ssr` OK.
  - `npx tsc --noEmit` sin errores.
  - `npx eslint` sin errores nuevos en los archivos tocados.
  - `vendor/bin/pint --test` sobre `app/`, `database/` y `tests/`.
- [x] **Paso 4: recorrido de aceptación** como owner y como editor, a 1440 y 375 px:
  - Editar un servicio y verlo en el sitio.
  - Reordenar servicios y FAQs.
  - Cambiar un slug y comprobar la redirección.
  - Subir una foto con alt y punto focal, y asignarla a un servicio.
  - Editar la home con vista previa en vivo, publicar y restaurar una revisión.
  - Cargar un suburbio.
  - Como editor, comprobar que no aparece "Delete" y que la ruta responde 403.

---

## Criterio de aceptación de la fase
- El sitio público se ve **idéntico** a la línea base, pero servicios, FAQs y todos los textos de la home salen de la base de datos.
- `SiteContent` ya no existe.
- El dueño puede, desde `/admin`:
  - Crear, editar, ordenar, publicar y ocultar servicios. Un cambio de slug crea su redirección 301.
  - Crear, editar, ordenar y ocultar FAQs, y decidir cuáles van en la home.
  - Editar cada sección de la home con vista previa en vivo, guardar borradores automáticamente, publicar, descartar y volver a una revisión anterior.
  - Subir fotos con alt text y punto focal, reemplazarlas y ver dónde se usan.
  - Gestionar los suburbios atendidos por región.
- Solo el owner borra. Los editores reciben 403.
- `php artisan test` en verde; `npm run build` y `npm run build:ssr` OK; sin errores nuevos de `tsc` ni de eslint.
