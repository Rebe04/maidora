<?php

namespace Tests;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Load the launch content before each test. (RefreshDatabase's `$seed`
     * only runs on the first migration of the in-memory database, so it can't
     * be relied on per test class.)
     */
    protected bool $seedContent = false;

    protected function setUp(): void
    {
        parent::setUp();

        // Pages render without a Vite build or dev server (new pages aren't in an old manifest).
        $this->withoutVite();

        if ($this->seedContent) {
            $this->seed(ContentSeeder::class);
        }
    }

    protected function owner(): User
    {
        return User::factory()->create(['role' => UserRole::Owner]);
    }

    protected function editor(): User
    {
        return User::factory()->create(['role' => UserRole::Editor]);
    }
}
