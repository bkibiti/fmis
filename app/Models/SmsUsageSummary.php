<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * One month's permanent SMS counts, by status. Updated at send time (see SmsSender) and
 * never touched by the sms_messages log clean-up, so history and billing figures survive it.
 */
class SmsUsageSummary extends Model
{
    protected $table = 'sms_usage_summary';

    protected $fillable = ['period', 'status', 'messages', 'segments'];

    /**
     * `period` is deliberately not date-cast: Eloquent's date cast always writes the model's
     * full datetime format, which MySQL truncates to a date on a DATE column but SQLite
     * (tests) stores verbatim -- breaking the plain "Y-m-d" comparisons record() relies on.
     * Parse it with Carbon where a Carbon instance is needed.
     */
    protected function casts(): array
    {
        return [
            'messages' => 'integer',
            'segments' => 'integer',
        ];
    }

    /** Add one message's counts to its month's row, creating the row if needed. */
    public static function record(DateTimeInterface $sentAt, string $status, int $segments): void
    {
        $period = $sentAt->format('Y-m-01');

        static::query()->getConnection()->transaction(function () use ($period, $status, $segments) {
            $row = static::query()->where('period', $period)->where('status', $status)->lockForUpdate()->first();

            if ($row) {
                $row->increment('messages');
                $row->increment('segments', $segments);

                return;
            }

            $row = new static;
            $row->period = $period;
            $row->status = $status;
            $row->messages = 1;
            $row->segments = $segments;
            $row->save();
        });
    }
}
