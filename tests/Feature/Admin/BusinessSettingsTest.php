<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Mail\QuoteRequested;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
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

        $this->actingAs($owner)->get('/admin/business')->assertOk();
        $this->actingAs($owner)->from('/admin/business')->put('/admin/business', $this->payload())
            ->assertRedirect('/admin/business')
            ->assertSessionHasNoErrors();

        $this->assertSame('0400 000 000', Settings::business()['phone']);
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('contact.phone', '0400 000 000')
            ->where('contact.email', 'hello@maidora.com.au'));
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
        Mail::fake();
        Settings::set(['business.notification_email' => 'leads@example.com']);

        $this->from('/')->post('/quote', ['service' => 'unsure', 'suburb' => 'Norwood', 'name' => 'Sam', 'email' => 'sam@example.com']);

        Mail::assertQueued(QuoteRequested::class, fn (QuoteRequested $mail) => $mail->hasTo('leads@example.com'));
    }
}
