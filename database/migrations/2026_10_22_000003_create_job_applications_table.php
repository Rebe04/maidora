<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Applications from the Careers page; CVs live on the private disk, only their path is stored. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('email', 150);
            $table->string('phone', 30);
            $table->string('suburb', 80);
            // {mon: ['am', 'pm'], …}: only days with at least one slot.
            $table->json('availability');
            $table->text('experience')->nullable();
            $table->boolean('right_to_work');
            $table->boolean('has_licence');
            $table->boolean('has_car');
            $table->string('police_check', 10);
            $table->string('cv_path')->nullable();
            $table->string('cv_name')->nullable();
            $table->string('status', 20)->default('new')->index();
            $table->text('source_url')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_applications');
    }
};
