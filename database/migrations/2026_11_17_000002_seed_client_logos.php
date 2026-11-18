<?php

use Database\Seeders\ClientLogoSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Places the launch client logos on the home page during the deploy's `migrate`
 * (no seeder runs there). The seeder is idempotent and never overwrites logos the
 * owner has already set. Tests seed what they need themselves.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        (new ClientLogoSeeder)->run();
    }

    public function down(): void
    {
        // The logos stay in the media library; the owner removes them from Pages if unwanted.
    }
};
