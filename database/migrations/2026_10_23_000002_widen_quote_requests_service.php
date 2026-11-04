<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `service` holds a service slug, which the admin allows up to 80 characters; the
 * original 20 rejected every real slug ("regular-house-cleaning-adelaide") on MySQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_requests', function (Blueprint $table) {
            $table->string('service', 80)->change();
        });
    }

    public function down(): void
    {
        Schema::table('quote_requests', function (Blueprint $table) {
            $table->string('service', 20)->change();
        });
    }
};
