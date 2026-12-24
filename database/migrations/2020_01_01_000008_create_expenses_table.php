<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Baseline: see 2020_01_01_000001_create_users_table.php. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('expenses')) {
            return;
        }

        Schema::create('expenses', function (Blueprint $table) {
            $table->increments('id');
            $table->decimal('amount', 20, 2);
            $table->integer('expense_category_id');
            $table->string('expense_description', 200);
            $table->integer('payment_method_id')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->integer('updated_by');
            $table->index('expense_category_id', 'fk_accexpense_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
