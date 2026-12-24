<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Test-only equivalent of the real (hand-managed) `expense_categories` table. See the note in
 * 2025_01_01_000001_create_users_table.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 45);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_categories');
    }
};
