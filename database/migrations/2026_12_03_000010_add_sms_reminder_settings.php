<?php

use App\Services\Sms\AutoReminders;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Settings for the automatic SMS: on/off, days before and after the due date,
 * and the day of the month for the arrears summary.
 *
 * A first run that failed may have left "sms_auto" with id 0; it is given a proper id.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('settings')->where('id', 0)->where('name', 'sms_auto')->exists()) {
            DB::table('settings')->where('id', 0)->where('name', 'sms_auto')
                ->update(['id' => (int) DB::table('settings')->max('id') + 1]);
        }

        foreach (AutoReminders::SETTINGS as $name => $value) {
            if (! DB::table('settings')->where('name', $name)->exists()) {
                // settings.id is not auto-increment on this database, so give the next id by hand
                DB::table('settings')->insert([
                    'id' => (int) DB::table('settings')->max('id') + 1,
                    'name' => $name,
                    'value' => $value,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('name', array_keys(AutoReminders::SETTINGS))->delete();
    }
};
