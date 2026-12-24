<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Test-only equivalent of the real (hand-managed) `expenses` table. See the note in
 * 2025_01_01_000001_create_users_table.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->increments('id');
            $table->decimal('amount', 20, 2);
            $table->unsignedInteger('expense_category_id');
            $table->string('expense_description', 200)->nullable();
            $table->unsignedInteger('payment_method_id')->nullable();
            $table->unsignedInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
