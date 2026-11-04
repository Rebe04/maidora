<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_areas', function (Blueprint $table) {
            $table->id();
            $table->string('suburb', 60);
            $table->char('postcode', 4);
            $table->string('region', 10);
            $table->boolean('is_serviced')->default(true);
            $table->timestamps();
            $table->unique(['suburb', 'postcode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_areas');
    }
};
