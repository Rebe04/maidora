<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_requests', function (Blueprint $table) {
            $table->id();
            $table->string('service', 20);
            $table->string('frequency', 20)->nullable();
            $table->string('suburb', 80);
            $table->string('bedrooms', 5)->nullable();
            $table->string('bathrooms', 5)->nullable();
            $table->date('preferred_date')->nullable();
            $table->text('priorities')->nullable();
            $table->string('name', 100);
            $table->string('email', 150);
            $table->string('phone', 30)->nullable();
            $table->string('status', 20)->default('new')->index();
            $table->text('source_url')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_requests');
    }
};
