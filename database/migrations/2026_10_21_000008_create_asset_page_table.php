<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Which library images a page's sections use (published or draft), so they can't be deleted from under it. */
    public function up(): void
    {
        Schema::create('asset_page', function (Blueprint $table) {
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->primary(['asset_id', 'page_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_page');
    }
};
