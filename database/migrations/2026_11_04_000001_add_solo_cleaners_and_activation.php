<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Most cleaners work alone: a solo crew is that cleaner (the admin shows the
 * person, not a team). `activated_at` is when a cleaner first chose their
 * password or signed in, so the admin can tell "Invited" from "Active".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crews', function (Blueprint $table) {
            $table->boolean('solo')->default(false)->after('is_active');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('activated_at')->nullable()->after('email_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('activated_at'));
        Schema::table('crews', fn (Blueprint $table) => $table->dropColumn('solo'));
    }
};
