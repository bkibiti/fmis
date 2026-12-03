<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shares: members buy shares (default TZS 1,000 each) through Record payment with the
 * "Shares" payment type. Each payment stores how many shares it bought, so a later change of
 * share price never changes shares already bought. Year-end loan profit is shared out by
 * shares and the months they were held (see ShareService).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payments', 'shares')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->unsignedInteger('shares')->nullable()->after('amount');
            });
        }

        $now = now();

        if (! DB::table('payment_types')->where('ledger_role', 'shares')->exists()) {
            DB::table('payment_types')->insert([
                'name' => 'Shares',
                'description' => 'Buying shares (hisa). Shares share the year-end loan profit.',
                'ledger_role' => 'shares',
                'is_active' => true,
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // settings.id has no AUTO_INCREMENT (legacy table), so pick the next free id.
        if (! DB::table('settings')->where('name', 'share_price')->exists()) {
            DB::table('settings')->insert([
                'id' => (int) DB::table('settings')->max('id') + 1,
                'name' => 'share_price',
                'display_name' => 'Share price (TZS)',
                'value' => '1000',
                'updated_by' => null,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('name', 'share_price')->delete();

        $typeId = DB::table('payment_types')->where('ledger_role', 'shares')->value('id');
        if ($typeId && ! DB::table('payments')->where('payment_type_id', $typeId)->exists()) {
            DB::table('payment_types')->where('id', $typeId)->delete();
        }

        if (Schema::hasColumn('payments', 'shares')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn('shares');
            });
        }
    }
};
