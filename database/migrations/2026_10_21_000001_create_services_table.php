<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('short_title', 40);
            $table->string('heading');
            $table->string('tag', 60);
            $table->text('summary');
            $table->string('cta', 60);
            $table->json('highlights');
            $table->string('icon', 40);
            // Recurring services ask "how often?" (weekly / fortnightly) in the quote form.
            $table->boolean('asks_frequency')->default(false);
            $table->string('seo_title')->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
