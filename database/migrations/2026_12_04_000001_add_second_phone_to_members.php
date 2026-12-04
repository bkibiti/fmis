<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A second mobile number per member (for SMS only, never for login) and which number(s)
 * SMS go to: main, second or both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            if (! Schema::hasColumn('members', 'phone2')) {
                $table->string('phone2', 20)->nullable()->after('phone');
            }
            if (! Schema::hasColumn('members', 'sms_to')) {
                $table->string('sms_to', 10)->default('main')->after('phone2');
            }
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn(['phone2', 'sms_to']);
        });
    }
};
