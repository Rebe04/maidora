<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->string('alt', 200)->nullable();
            $table->unsignedTinyInteger('focal_x')->default(50);
            $table->unsignedTinyInteger('focal_y')->default(50);
            $table->unsignedInteger('width')->default(0);
            $table->unsignedInteger('height')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('image_asset_id')->nullable()->after('icon')->constrained('assets')->nullOnDelete();
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->foreignId('og_image_id')->nullable()->after('meta_description')->constrained('assets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('og_image_id');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('image_asset_id');
        });

        Schema::dropIfExists('assets');
    }
};
