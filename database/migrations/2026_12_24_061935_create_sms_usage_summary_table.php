<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permanent, month-by-month SMS counts, kept forever for history and billing. Updated at
 * send time (see SmsSender), so clearing out sms_messages with the log clean-up never
 * loses a count.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sms_usage_summary')) {
            return;
        }

        Schema::create('sms_usage_summary', function (Blueprint $table) {
            $table->id();
            $table->date('period'); // first day of the month
            $table->string('status', 10); // sent, failed, test
            $table->unsignedInteger('messages')->default(0);
            $table->unsignedInteger('segments')->default(0);
            $table->timestamps();

            $table->unique(['period', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_usage_summary');
    }
};
