<?php

namespace Tests\Feature\Bookings;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Crew;
use App\Models\User;
use App\Notifications\CleanerInvitation;
use App\Support\CleanerAccounts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CleanerAccountsTest extends TestCase
{
    use RefreshDatabase;

    private const EXPIRED = 'That link has run out or was already used. If you’ve chosen your password, sign in below; if not, ask the office for a new link.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-02 08:00'));
        Notification::fake();
    }

    private function cleanerPayload(array $overrides = []): array
    {
        return array_merge([
            'solo' => true,
            'name' => 'Ana Smith',
            'email' => null,
            'color' => 'rose',
            'is_active' => true,
            'hours' => [['weekday' => 1, 'start' => '08:00', 'end' => '16:00'], ['weekday' => 2, 'start' => '08:00', 'end' => '12:00']],
        ], $overrides);
    }

    private function cleaner(): User
    {
        return User::factory()->create(['name' => 'Ana Smith', 'role' => UserRole::Cleaner]);
    }

    public function test_adding_a_cleaner_with_an_email_creates_them_their_account_and_an_invitation(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->post('/admin/crews', $this->cleanerPayload(['email' => 'Ana@Example.com']))->assertSessionHas('success');

        $crew = Crew::query()->sole();
        $this->assertTrue($crew->solo);
        $this->assertSame('Ana Smith', $crew->name);
        $this->assertSame([1, 2], $crew->hours->pluck('weekday')->all());
        $ana = User::query()->where('email', 'ana@example.com')->sole();
        $this->assertSame(UserRole::Cleaner, $ana->role);
        $this->assertSame('Ana Smith', $ana->name);
        $this->assertSame([$ana->id], $crew->cleaners->pluck('id')->all());
        Notification::assertSentTo($ana, CleanerInvitation::class);

        $this->actingAs($owner)->get('/admin/crews')->assertInertia(fn (Assert $page) => $page
            ->where('crews.0.solo', true)
            ->where('crews.0.cleaners', [['id' => $ana->id, 'name' => 'Ana Smith', 'email' => 'ana@example.com', 'active' => false]]));
    }

    public function test_a_cleaner_without_an_email_has_no_account_until_one_is_added(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->post('/admin/crews', $this->cleanerPayload())->assertSessionHas('success', 'Ana Smith is added.');
        $crew = Crew::query()->sole();
        $this->assertTrue($crew->solo);
        $this->assertSame(1, User::query()->count());
        Notification::assertNothingSent();
        $this->actingAs($owner)->get('/admin/crews')->assertInertia(fn (Assert $page) => $page->has('crews.0.cleaners', 0));

        // Renamed, and given an email later: their account is created and invited.
        $this->actingAs($owner)->put("/admin/crews/{$crew->id}", $this->cleanerPayload(['name' => 'Ana Lee', 'email' => 'ana@example.com']))->assertSessionHasNoErrors();
        $ana = User::query()->where('email', 'ana@example.com')->sole();
        $this->assertSame('Ana Lee', $ana->name);
        $this->assertTrue($crew->cleaners()->whereKey($ana->id)->exists());
        Notification::assertSentTo($ana, CleanerInvitation::class);
    }

    public function test_renaming_a_cleaner_renames_their_account_but_keeps_its_email(): void
    {
        $crew = Crew::factory()->create(['name' => 'Ana Smith', 'solo' => true]);
        $ana = $this->cleaner();
        $crew->cleaners()->attach($ana);

        $this->actingAs($this->owner())->put("/admin/crews/{$crew->id}", $this->cleanerPayload(['name' => 'Ana Lee', 'email' => 'other@example.com']))->assertSessionHasNoErrors();

        $this->assertSame('Ana Lee', $crew->fresh()->name);
        $this->assertSame('Ana Lee', $ana->fresh()->name);
        $this->assertSame($ana->email, $ana->fresh()->email);
        $this->assertFalse(User::query()->where('email', 'other@example.com')->exists());
        Notification::assertNothingSent();
    }

    public function test_a_staff_email_is_refused_and_nothing_is_saved(): void
    {
        $this->actingAs($this->owner())->post('/admin/crews', $this->cleanerPayload(['email' => $this->editor()->email]))->assertSessionHasErrors('email');

        $this->assertSame(0, Crew::query()->count());
    }

    public function test_only_the_owner_adds_cleaners_and_a_team_takes_no_email(): void
    {
        $this->actingAs($this->editor())->post('/admin/crews', $this->cleanerPayload())->assertForbidden();

        $this->actingAs($this->owner())->post('/admin/crews', $this->cleanerPayload(['solo' => false, 'name' => 'Team Ana', 'email' => 'ana@example.com', 'members' => 'Ana, Ben']))
            ->assertSessionHas('success', 'Team added.');
        $team = Crew::query()->sole();
        $this->assertFalse($team->solo);
        $this->assertSame('Ana, Ben', $team->members);
        $this->assertFalse(User::query()->where('email', 'ana@example.com')->exists());

        // Its cleaners are added on the team; a cleaner who works alone isn't a team.
        $solo = Crew::factory()->create(['solo' => true]);
        $this->actingAs($this->owner())->post("/admin/crews/{$solo->id}/cleaners", ['name' => 'Ben', 'email' => 'ben@example.com'])->assertNotFound();
    }

    public function test_deleting_a_cleaner_closes_their_account_unless_they_have_upcoming_bookings(): void
    {
        $owner = $this->owner();
        $crew = Crew::factory()->create(['name' => 'Ana Smith', 'solo' => true]);
        $ana = $this->cleaner();
        $crew->cleaners()->attach($ana);
        $booking = Booking::factory()->at(CarbonImmutable::parse('2026-11-04 09:00'))->create(['crew_id' => $crew->id, 'status' => BookingStatus::Confirmed]);

        $this->actingAs($owner)->delete("/admin/crews/{$crew->id}")
            ->assertSessionHas('error', 'Ana Smith has 1 upcoming booking. Move them to someone else, or pause Ana Smith instead.');

        $booking->delete();
        $this->actingAs($owner)->delete("/admin/crews/{$crew->id}")->assertSessionHas('success', 'Ana Smith is deleted.');
        $this->assertNull(Crew::query()->find($crew->id));
        $this->assertNull(User::query()->find($ana->id));
    }

    public function test_the_welcome_link_leads_to_choosing_a_password_once(): void
    {
        $ana = $this->cleaner();
        $url = CleanerAccounts::welcomeUrl($ana);

        // The invitation carries it, for a week.
        $mail = (new CleanerInvitation)->toMail($ana);
        $this->assertStringStartsWith(route('crew.welcome', $ana->id), $mail->actionUrl);
        $this->assertStringContainsString('7 days', implode(' ', $mail->outroLines));

        $location = $this->get($url)->assertRedirect()->headers->get('Location');
        $this->assertMatchesRegularExpression('#/reset-password/[^/?]+\?email=#', $location);
        preg_match('#/reset-password/([^/?]+)#', $location, $token);

        $this->post('/reset-password', ['token' => $token[1], 'email' => $ana->email, 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1'])
            ->assertRedirect('/login')->assertSessionHasNoErrors();
        $ana->refresh();
        $this->assertTrue(Hash::check('brand-new-pass-1', $ana->password));
        $this->assertNotNull($ana->activated_at);

        // Used: it no longer opens a reset.
        $this->get($url)->assertRedirect('/login')->assertSessionHas('status', self::EXPIRED);
    }

    public function test_an_expired_tampered_or_non_cleaner_welcome_link_is_refused(): void
    {
        $ana = $this->cleaner();
        $url = CleanerAccounts::welcomeUrl($ana);

        $this->get(str_replace('check=', 'check=0', $url))->assertRedirect('/login')->assertSessionHas('status', self::EXPIRED);
        $this->get(CleanerAccounts::welcomeUrl($this->editor()))->assertRedirect('/login')->assertSessionHas('status', self::EXPIRED);

        $this->travel(6)->days();
        $this->get($url)->assertRedirect()->assertRedirectContains('/reset-password/');
        $this->travel(2)->days();
        $this->get($url)->assertRedirect('/login')->assertSessionHas('status', self::EXPIRED);
    }

    public function test_the_owner_copies_a_fresh_invite_link(): void
    {
        $crew = Crew::factory()->create(['solo' => true]);
        $ana = $this->cleaner();
        $crew->cleaners()->attach($ana);

        $url = $this->actingAs($this->owner())->getJson("/admin/crews/{$crew->id}/cleaners/{$ana->id}/link")->assertOk()->json('url');
        $this->assertStringStartsWith(route('crew.welcome', $ana->id), $url);

        $this->actingAs($this->editor())->getJson("/admin/crews/{$crew->id}/cleaners/{$ana->id}/link")->assertForbidden();
        $this->actingAs($this->owner())->getJson('/admin/crews/'.Crew::factory()->create()->id."/cleaners/{$ana->id}/link")->assertNotFound();

        auth()->logout();
        $this->get($url)->assertRedirectContains('/reset-password/');
    }

    public function test_a_cleaner_is_active_from_their_first_sign_in(): void
    {
        $ana = $this->cleaner();
        $ana->update(['password' => 'secret-password-1']);
        $editor = $this->editor();
        $editor->update(['password' => 'secret-password-2']);

        $this->post('/login', ['email' => $ana->email, 'password' => 'secret-password-1'])->assertRedirect('/crew');
        $this->assertNotNull($ana->fresh()->activated_at);

        // Staff aren't "invited" or "active" cleaners.
        auth()->logout();
        $this->post('/login', ['email' => $editor->email, 'password' => 'secret-password-2']);
        $this->assertNull($editor->fresh()->activated_at);
    }
}
