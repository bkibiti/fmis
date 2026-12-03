<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every SMS the app sends (or logs in test mode): who to, the text, why it was sent and
 * what MobiShastra answered. "reference" lets automatic reminders avoid sending twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sms_messages')) {
            return;
        }

        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->nullable()->index();
            $table->string('phone', 20);
            $table->text('message');
            $table->string('type', 40)->default('custom');
            $table->string('reference', 100)->nullable()->index();
            $table->string('status', 10); // sent, failed, test
            $table->string('response_code', 10)->nullable();
            $table->string('response', 255)->nullable();
            $table->unsignedTinyInteger('segments')->default(1);
            $table->foreignId('sent_by')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_messages');
    }
};
