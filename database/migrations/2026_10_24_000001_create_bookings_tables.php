<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 7: online bookings. Customers and their addresses, the crews that do
 * the work (weekly hours, time off), one-off bookings and recurring series,
 * and a history of what happened to each booking. Money is in cents; dates
 * and times are in the app's timezone, like the rest of the app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            // Stored lowercase: one customer per email address.
            $table->string('email', 190)->unique();
            $table->string('phone', 40)->nullable();
            $table->timestamp('last_booked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('line1', 150);
            $table->string('line2', 150)->nullable();
            $table->string('suburb', 80);
            $table->string('postcode', 10)->nullable();
            $table->string('state', 3)->default('SA');
            // Encrypted (key safe codes, alarm): text, since the ciphertext is longer than the input.
            $table->text('access_instructions')->nullable();
            $table->string('parking', 200)->nullable();
            $table->string('pets', 200)->nullable();
            $table->timestamps();
        });

        Schema::create('crews', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('color', 20);
            $table->string('members', 200)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // A crew's working hours on each weekday (ISO: 1 = Monday); no row = day off.
        Schema::create('crew_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crew_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->unique(['crew_id', 'weekday']);
        });

        // Leave, sick days and public holidays; no crew = the whole business is closed.
        Schema::create('time_off', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crew_id')->nullable()->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('reason', 120)->nullable();
            $table->timestamps();
            $table->index(['starts_at', 'ends_at']);
        });

        Schema::create('booking_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            // Restricted: deleting an address must never silently delete its history.
            $table->foreignId('address_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('service_title', 120);
            $table->string('frequency', 20);
            $table->unsignedTinyInteger('weekday');
            $table->string('window_key', 30);
            // The usual planned start; visits keep it when the team is free.
            $table->time('start_time');
            $table->foreignId('crew_id')->nullable()->constrained()->nullOnDelete();
            $table->string('bedrooms', 3);
            $table->string('bathrooms', 3);
            $table->json('extras')->nullable();
            $table->unsignedInteger('price')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('status', 20)->default('active');
            // The last date visits have been created for.
            $table->date('generated_until')->nullable();
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 12)->unique();
            // Deleting a customer deletes their bookings through the models first (so notes go too).
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('address_id')->constrained()->restrictOnDelete();
            $table->foreignId('series_id')->nullable()->constrained('booking_series')->nullOnDelete();
            // A copy of the title, so a renamed or deleted service doesn't change past bookings.
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('service_title', 120);
            $table->string('bedrooms', 3);
            $table->string('bathrooms', 3);
            $table->string('frequency', 20)->default('once');
            // [{id, name, price, minutes}], as chosen when booking.
            $table->json('extras')->nullable();
            $table->string('window_key', 30);
            $table->string('window_label', 40);
            // The planned start and end; the customer is only told the arrival window.
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->foreignId('crew_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('price_estimate')->nullable();
            $table->unsignedInteger('price_final')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->text('customer_notes')->nullable();
            $table->string('source', 20);
            // A series visit that clashed with time off, or was moved by hand outside the rules.
            $table->boolean('needs_attention')->default(false);
            $table->string('attention_reason', 200)->nullable();
            // Changed on its own: "this and future visits" edits of its series leave it alone.
            $table->boolean('edited_individually')->default(false);
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by', 20)->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->string('source_url', 500)->nullable();
            $table->json('utm')->nullable();
            $table->timestamps();
            $table->index(['crew_id', 'starts_at']);
            $table->index(['status', 'starts_at']);
            $table->index(['series_id', 'starts_at']);
        });

        Schema::create('booking_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            // No user: the customer (through their link) or the system did it.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            $table->json('data')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('services', function (Blueprint $table) {
            $table->boolean('is_bookable')->default(false)->after('is_published');
            // Minutes for one crew: a 1-bedroom, 1-bathroom home, plus each extra room.
            $table->unsignedSmallInteger('duration_base')->nullable()->after('is_bookable');
            $table->unsignedSmallInteger('duration_per_bedroom')->nullable()->after('duration_base');
            $table->unsignedSmallInteger('duration_per_bathroom')->nullable()->after('duration_per_bedroom');
        });

        Schema::table('price_extras', function (Blueprint $table) {
            $table->unsignedSmallInteger('duration_minutes')->default(0)->after('price');
        });

        Schema::table('quote_requests', function (Blueprint $table) {
            $table->foreignId('booking_id')->nullable()->after('assigned_to')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('quote_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('booking_id'));
        Schema::table('price_extras', fn (Blueprint $table) => $table->dropColumn('duration_minutes'));
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn(['is_bookable', 'duration_base', 'duration_per_bedroom', 'duration_per_bathroom']));

        Schema::dropIfExists('booking_events');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('booking_series');
        Schema::dropIfExists('time_off');
        Schema::dropIfExists('crew_hours');
        Schema::dropIfExists('crews');
        Schema::dropIfExists('addresses');
        Schema::dropIfExists('customers');
    }
};
