<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A cleaner's phone and home address, for the owner's reference (2026-12-14).
 * On the crew, not the user: a cleaner without the jobs app has no account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crews', function (Blueprint $table) {
            $table->string('phone', 40)->nullable()->after('members');
            $table->string('address', 200)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('crews', fn (Blueprint $table) => $table->dropColumn(['phone', 'address']));
    }
};
