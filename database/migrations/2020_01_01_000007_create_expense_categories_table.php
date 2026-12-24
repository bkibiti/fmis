<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Baseline: see 2020_01_01_000001_create_users_table.php. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('expense_categories')) {
            return;
        }

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 45)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_categories');
    }
};
