<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Crew;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Test accounts for trying the site before launch: one per role, with the cleaner
 * working alone (Monday to Friday, 8:00–17:00), so online bookings have someone
 * to go to. Each password is random and printed only when the account is created;
 * re-running it leaves existing accounts alone. Delete them all before launch.
 *
 *     php artisan db:seed --class=DemoSeeder --force
 */
class DemoSeeder extends Seeder
{
    public const CLEANER = 'cleaner.demo@example.com';

    /** @var array<string, array{string, UserRole}> */
    public const ACCOUNTS = [
        'owner.demo@example.com' => ['Demo Owner', UserRole::Owner],
        'editor.demo@example.com' => ['Demo Editor', UserRole::Editor],
        self::CLEANER => ['Demo Cleaner', UserRole::Cleaner],
    ];

    public function run(): void
    {
        $created = [];
        foreach (self::ACCOUNTS as $email => [$name, $role]) {
            if (User::query()->where('email', $email)->exists()) {
                continue;
            }
            $password = Str::password(16, symbols: false);
            User::query()->forceCreate(['name' => $name, 'email' => $email, 'password' => $password, 'role' => $role, 'email_verified_at' => now()]);
            $created[] = [$role->value, $email, $password];
        }

        $cleaner = Crew::query()->firstOrCreate(['name' => self::ACCOUNTS[self::CLEANER][0]], ['color' => 'teal', 'solo' => true]);
        if ($cleaner->wasRecentlyCreated) {
            foreach (range(1, 5) as $weekday) {
                $cleaner->hours()->create(['weekday' => $weekday, 'starts_at' => '08:00:00', 'ends_at' => '17:00:00']);
            }
        }
        $cleaner->cleaners()->syncWithoutDetaching(User::query()->where('email', self::CLEANER)->pluck('id'));

        if ($created !== []) {
            $this->command?->table(['Role', 'Email', 'Password'], $created);
            $this->command?->warn('Save these passwords now: they are not shown again.');
        }
    }
}
