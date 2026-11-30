<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Family & Friends fines unpaid contributions a defined TZS amount per unpaid month, not a
 * percentage of the outstanding balance. Existing settings keep the penalty amount they already
 * charge today (monthly_amount * penalty_percent / 100, rounded to the nearest 100). `notes`
 * was never used for anything and is dropped along with `penalty_percent`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribution_settings', function (Blueprint $table) {
            $table->decimal('penalty_amount', 12, 2)->nullable()->after('penalty_percent');
        });

        DB::table('contribution_settings')->get(['id', 'monthly_amount', 'penalty_percent'])->each(function ($setting) {
            DB::table('contribution_settings')->where('id', $setting->id)->update([
                'penalty_amount' => round((float) $setting->monthly_amount * (float) $setting->penalty_percent / 100, -2),
            ]);
        });

        Schema::table('contribution_settings', function (Blueprint $table) {
            $table->decimal('penalty_amount', 12, 2)->nullable(false)->change();
            $table->dropColumn(['penalty_percent', 'notes']);
        });
    }

    public function down(): void
    {
        Schema::table('contribution_settings', function (Blueprint $table) {
            $table->decimal('penalty_percent', 5, 2)->default(0)->after('monthly_amount');
            $table->text('notes')->nullable();
        });

        DB::table('contribution_settings')->get(['id', 'monthly_amount', 'penalty_amount'])->each(function ($setting) {
            $monthly = (float) $setting->monthly_amount;
            $percent = $monthly > 0 ? round((float) $setting->penalty_amount / $monthly * 100, 2) : 0;
            DB::table('contribution_settings')->where('id', $setting->id)->update(['penalty_percent' => $percent]);
        });

        Schema::table('contribution_settings', function (Blueprint $table) {
            $table->dropColumn('penalty_amount');
        });
    }
};
