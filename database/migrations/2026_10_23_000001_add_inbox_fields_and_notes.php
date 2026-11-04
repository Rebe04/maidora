<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Fase 5: what the owner tracks on a lead, and internal notes on every inbox item. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_requests', function (Blueprint $table) {
            // In cents, like the price rules.
            $table->unsignedInteger('estimated_value')->nullable()->after('status');
            $table->foreignId('assigned_to')->nullable()->after('estimated_value')->constrained('users')->nullOnDelete();
            $table->timestamp('status_changed_at')->nullable()->after('assigned_to');
            // utm_* parameters of the page the request was sent from.
            $table->json('utm')->nullable()->after('source_url');
        });

        // Existing requests: their last change is the best estimate of when they reached their status.
        DB::table('quote_requests')->whereNull('status_changed_at')->update(['status_changed_at' => DB::raw('updated_at')]);

        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->morphs('notable');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notes');

        Schema::table('quote_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_to');
            $table->dropColumn(['estimated_value', 'status_changed_at', 'utm']);
        });
    }
};
