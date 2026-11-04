<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Crew;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_one_verified_account_per_role_with_the_cleaner_working_alone(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame(
            array_map(fn (UserRole $role) => $role->value, UserRole::cases()),
            User::query()->orderBy('id')->get()->map(fn (User $user) => $user->role->value)->all(),
        );
        $this->assertSame(0, User::query()->whereNull('email_verified_at')->count());

        $crew = Crew::query()->sole();
        $this->assertSame('Demo Cleaner', $crew->name);
        $this->assertTrue($crew->solo);
        $this->assertSame([1, 2, 3, 4, 5], $crew->hours->pluck('weekday')->all());
        $this->assertSame([DemoSeeder::CLEANER], $crew->cleaners->pluck('email')->all());

        $this->actingAs(User::firstWhere('email', 'owner.demo@example.com'))->get('/admin')->assertOk();
        $this->actingAs(User::firstWhere('email', 'editor.demo@example.com'))->get('/admin')->assertOk();
        $this->actingAs(User::firstWhere('email', DemoSeeder::CLEANER))->get('/crew')->assertOk();
    }

    public function test_re_running_it_keeps_existing_accounts_and_passwords(): void
    {
        $this->seed(DemoSeeder::class);
        $passwords = User::query()->pluck('password', 'email');

        $this->seed(DemoSeeder::class);

        $this->assertEquals($passwords, User::query()->pluck('password', 'email'));
        $this->assertSame(1, Crew::query()->count());
        $this->assertSame(5, Crew::query()->first()->hours()->count());
    }
}
