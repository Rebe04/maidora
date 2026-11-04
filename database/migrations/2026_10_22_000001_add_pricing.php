<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "From $X" pricing (D2): each service has a starting price (1 bedroom,
 * 1 bathroom) plus an amount per extra bedroom and bathroom, all in cents.
 * Extras (oven, windows…) have their own table. FAQs can show on Prices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->unsignedInteger('price_from')->nullable()->after('asks_frequency');
            $table->unsignedInteger('price_per_bedroom')->nullable()->after('price_from');
            $table->unsignedInteger('price_per_bathroom')->nullable()->after('price_per_bedroom');
        });

        Schema::create('price_extras', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('description', 200)->nullable();
            $table->unsignedInteger('price');
            $table->string('unit', 40)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        Schema::table('faqs', function (Blueprint $table) {
            $table->boolean('show_on_prices')->default(false)->after('show_on_home');
        });
    }

    public function down(): void
    {
        Schema::table('faqs', fn (Blueprint $table) => $table->dropColumn('show_on_prices'));
        Schema::dropIfExists('price_extras');
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn(['price_from', 'price_per_bedroom', 'price_per_bathroom']));
    }
};
