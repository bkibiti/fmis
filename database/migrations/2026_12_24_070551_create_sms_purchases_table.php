<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SMS credit bought from the provider: how many and what was paid. SMS credit on the
 * Usage and set-up page is this total minus the segments actually sent (see sms_usage_summary),
 * so it survives the message log clean-up.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sms_purchases')) {
            return;
        }

        Schema::create('sms_purchases', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('sms_count');
            $table->decimal('price', 12, 2);
            $table->date('purchased_on');
            $table->string('notes', 255)->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_purchases');
    }
};
