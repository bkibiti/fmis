<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * sms_usage_summary (see create_sms_usage_summary_table) is only kept up to date by
 * SmsSender from here on. This backfills it once from whatever is still in sms_messages,
 * so SMS sent before that tracking existed are not missing from history and billing.
 */
return new class extends Migration
{
    public function up(): void
    {
        $messages = DB::table('sms_messages')->select('status', 'segments', 'created_at')->get();

        $rows = $messages
            ->groupBy(fn ($message) => CarbonImmutable::parse($message->created_at)->startOfMonth()->toDateString().'|'.$message->status)
            ->map(function ($group, $key) {
                [$period, $status] = explode('|', $key);

                return [
                    'period' => $period,
                    'status' => $status,
                    'messages' => $group->count(),
                    'segments' => (int) $group->sum('segments'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            })
            ->values()
            ->all();

        if ($rows !== []) {
            DB::table('sms_usage_summary')->upsert($rows, ['period', 'status'], ['messages', 'segments', 'updated_at']);
        }
    }

    public function down(): void
    {
        // Not reversible: by the time this rolls back, SmsSender may already have added
        // real counts on top of the backfill, and the two can no longer be told apart.
    }
};
