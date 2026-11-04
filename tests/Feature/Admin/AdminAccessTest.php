<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\QuoteRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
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

    public function test_appearance_settings_page_is_removed(): void
    {
        $this->actingAs(User::factory()->create())->get('/settings/appearance')->assertNotFound();
    }

    public function test_dashboard_shows_quote_stats_and_permissions(): void
    {
        QuoteRequest::factory()->count(3)->create();
        QuoteRequest::factory()->create(['status' => 'won']);

        $this->actingAs(User::factory()->create(['role' => UserRole::Owner]))
            ->get('/admin')
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/dashboard')
                ->where('stats.newQuotes', 3)
                ->where('stats.quotesThisMonth', 4)
                ->has('recent', 4)
                ->where('auth.can.manageSettings', true));

        $this->actingAs(User::factory()->create(['role' => UserRole::Editor]))
            ->get('/admin')
            ->assertInertia(fn (Assert $page) => $page->where('auth.can.manageSettings', false));
    }
}
