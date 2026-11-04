<?php

namespace Tests\Feature;

use App\Content\PublicPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    public function test_an_unknown_page_renders_the_branded_404(): void
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('error')
                ->where('status', 404)
                ->has('services', 4)
                ->has('contact'));
    }

    public function test_reserved_paths_404_instead_of_reaching_the_service_route(): void
    {
        // `sitemap` is reserved for Fase 6 and has no route yet.
        $this->get('/sitemap')->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 404));
        $this->get('/careers')->assertOk()->assertInertia(fn (Assert $page) => $page->component('careers'));
    }

    public function test_the_404_page_also_shows_in_debug_mode(): void
    {
        config(['app.debug' => true]);

        $this->get('/no-such-page')->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('error'));
    }

    public function test_a_server_error_renders_the_branded_500_without_debug(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_test/boom', fn () => throw new RuntimeException('Boom'));

        $this->get('/_test/boom')
            ->assertStatus(500)
            ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 500));
    }

    public function test_debug_mode_keeps_laravels_error_page_for_server_errors(): void
    {
        config(['app.debug' => true]);
        Route::middleware('web')->get('/_test/boom', fn () => throw new RuntimeException('Boom'));

        $this->get('/_test/boom')->assertStatus(500)->assertDontSee('"component":"error"', false);
    }

    public function test_maintenance_renders_the_branded_503(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_test/down', fn () => throw new HttpException(503));

        $this->get('/_test/down')->assertStatus(503)->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 503));
    }

    public function test_json_requests_keep_json_errors(): void
    {
        $this->getJson('/no-such-page')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_an_expired_form_goes_back_with_a_note(): void
    {
        Route::middleware('web')->post('/_test/expired', fn () => throw new HttpException(419));
        Route::middleware('web')->put('/_test/expired', fn () => throw new HttpException(419));

        $this->from('/contact')->post('/_test/expired')->assertRedirect('/contact')->assertSessionHas('error');
        // 303, so the browser follows a PUT with a GET.
        $this->from('/contact')->put('/_test/expired')->assertStatus(303)->assertRedirect('/contact');
    }

    public function test_a_deep_unknown_path_404s_with_the_shared_props_and_asset_version(): void
    {
        $this->get('/no/such/page')
            ->assertNotFound()
            // Shared props only exist when `HandleInertiaRequests` ran, and it also sets the asset version.
            ->assertInertia(fn (Assert $page) => $page
                ->component('error')
                ->has('flash')
                ->has('ziggy'));
    }

    public function test_the_admin_keeps_laravels_own_errors(): void
    {
        $this->actingAs($this->editor())->get('/admin/pages/no-such-page')->assertNotFound()->assertDontSee('"component":"error"', false);
    }

    public function test_the_page_still_renders_when_the_layout_data_cannot_load(): void
    {
        $this->app->bind(PublicPages::class, fn () => throw new RuntimeException('Database is down'));

        $this->get('/no/such/page')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('error')->where('services', [])->where('contact', []));
    }

    public function test_maintenance_keeps_the_retry_after_header(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_test/down', fn () => throw new HttpException(503, headers: ['Retry-After' => '60']));

        $this->get('/_test/down')->assertStatus(503)->assertHeader('Retry-After', '60');
    }
}
