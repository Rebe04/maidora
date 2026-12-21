<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a customer asked for on the website (2026-12-21): the days that suit them, an
 * arrival window and when to start. Online bookings are requests the office arranges
 * by phone, so these are kept apart from the time the booking is placed at.
 * Bookings made by the office leave them empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            // ["any"], or ISO weekdays (1 = Monday).
            $table->json('preferred_days')->nullable()->after('utm');
            $table->string('preferred_window', 30)->nullable()->after('preferred_days');
            // Null with preferred days: as soon as possible.
            $table->date('preferred_date')->nullable()->after('preferred_window');
            // Cleans a week the customer wants (weekly only).
            $table->unsignedTinyInteger('visits_per_week')->default(1)->after('preferred_date');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn(['preferred_days', 'preferred_window', 'preferred_date', 'visits_per_week']));
    }
};
