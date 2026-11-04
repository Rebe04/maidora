<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The cleaner's checklist for a service ("My jobs"), apart from the "Ideal for" reasons
 * the website shows (which it used to borrow). Services that already exist get the
 * launch list for their slug; the owner edits it from there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->json('checklist')->nullable()->after('highlights');
        });

        foreach (require database_path('seeders/content/services.php') as $service) {
            DB::table('services')->where('slug', $service['slug'])->update(['checklist' => json_encode($service['checklist'])]);
        }
    }

    public function down(): void
    {
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('checklist'));
    }
};
