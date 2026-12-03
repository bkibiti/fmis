<?php

use App\Models\SmsTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Editable wording for the automatic SMS, filled with the default Swahili text.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sms_templates')) {
            Schema::create('sms_templates', function (Blueprint $table) {
                $table->id();
                $table->string('key', 40)->unique();
                $table->text('body');
                $table->boolean('enabled')->default(true);
                $table->foreignId('updated_by')->nullable();
                $table->timestamps();
            });
        }

        foreach (SmsTemplate::DEFAULTS as $key => $default) {
            if (! DB::table('sms_templates')->where('key', $key)->exists()) {
                DB::table('sms_templates')->insert([
                    'key' => $key,
                    'body' => $default[3],
                    'enabled' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_templates');
    }
};
