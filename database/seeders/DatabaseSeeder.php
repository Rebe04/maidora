<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * The launch content and photos. Safe to re-run in production: neither brings back
     * what the owner changed. Test accounts are separate (DemoSeeder).
     */
    public function run(): void
    {
        $this->call([ContentSeeder::class, PhotoSeeder::class, ClientLogoSeeder::class]);
    }
}
