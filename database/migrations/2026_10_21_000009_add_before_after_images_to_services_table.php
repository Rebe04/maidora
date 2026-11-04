<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** E11: a before/after pair per service, shown only once both real photos exist. */
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('before_image_id')->nullable()->after('image_asset_id')->constrained('assets')->nullOnDelete();
            $table->foreignId('after_image_id')->nullable()->after('before_image_id')->constrained('assets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('after_image_id');
            $table->dropConstrainedForeignId('before_image_id');
        });
    }
};
