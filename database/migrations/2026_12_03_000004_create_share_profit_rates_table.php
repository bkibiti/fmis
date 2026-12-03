<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per year: what percentage of the year's loan profit is shared out to members by shares.
 * The rest stays with the group. Set in Settings; starts at 50% for the current year.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('share_profit_rates')) {
            Schema::create('share_profit_rates', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('year')->unique();
                $table->decimal('percent', 5, 2);
                $table->foreignId('updated_by')->nullable();
                $table->timestamps();
            });
        }

        $year = (int) now('Africa/Dar_es_Salaam')->year;
        if (! DB::table('share_profit_rates')->where('year', $year)->exists()) {
            DB::table('share_profit_rates')->insert([
                'year' => $year,
                'percent' => 50,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('share_profit_rates');
    }
};
