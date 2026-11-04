<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hourly pricing (Fase 7H): a service is priced per cleaner-hour with a
 * minimum, `price_from` becomes the price for that minimum (empty: minimum ×
 * rate), and there may be a booking fee on each new booking. Rooms no longer
 * add to the price (they only suggest how many hours to book), and extras are
 * charged by their time. Money in cents, time in minutes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->unsignedInteger('hourly_rate')->nullable()->after('asks_frequency');
            $table->unsignedSmallInteger('min_minutes')->nullable()->after('hourly_rate');
            $table->unsignedInteger('booking_fee')->default(0)->after('price_from');
        });
        // A "from" price for 1 bedroom and 1 bathroom isn't a price for the minimum hours: the owner enters it again.
        DB::table('services')->update(['price_from' => null]);
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn(['price_per_bedroom', 'price_per_bathroom']));

        Schema::table('price_extras', fn (Blueprint $table) => $table->dropColumn('price'));

        Schema::table('bookings', function (Blueprint $table) {
            // The part of `price_estimate` that is the booking fee, so a regular clean's later visits leave it out.
            $table->unsignedInteger('booking_fee')->default(0)->after('price_final');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('booking_fee'));

        Schema::table('price_extras', function (Blueprint $table) {
            $table->unsignedInteger('price')->default(0)->after('description');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->unsignedInteger('price_per_bedroom')->nullable()->after('price_from');
            $table->unsignedInteger('price_per_bathroom')->nullable()->after('price_per_bedroom');
        });
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn(['hourly_rate', 'min_minutes', 'booking_fee']));
    }
};
