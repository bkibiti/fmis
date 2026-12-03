<?php

namespace App\Console\Commands;

use App\Models\SmsTemplate;
use App\Services\Sms\AutoReminders;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sms:reminders {--dry-run : Show what would be sent without sending or logging} {--date= : Run as if today were this date (YYYY-MM-DD)} {--scheduled : Used by the scheduler: only runs once a day, after the send time set on the Reminders page}')]
#[Description('Send the automatic SMS reminders for today (contributions, arrears, loans, penalties)')]
class SendSmsReminders extends Command
{
    public function handle(AutoReminders $reminders): int
    {
        if ($this->option('scheduled')) {
            if (! AutoReminders::isDue()) {
                return self::SUCCESS;
            }
            AutoReminders::markRun();
        }

        $date = $this->option('date')
            ? CarbonImmutable::parse($this->option('date'), AutoReminders::TZ)
            : null;

        $result = $reminders->run($date, (bool) $this->option('dry-run'));

        if ($result['skipped_reason']) {
            $this->components->warn($result['skipped_reason']);

            return self::SUCCESS;
        }

        foreach ($result['preview'] as $line) {
            $this->line($line);
        }

        $rows = [];
        foreach ($result['counts'] as $key => $c) {
            $rows[] = [SmsTemplate::DEFAULTS[$key][0] ?? $key, $c['sent'], $c['test'], $c['failed'], $c['skipped']];
        }

        if ($rows === []) {
            $this->components->info('Nothing to send today.');
        } else {
            $this->table(['Message', 'Sent', 'Test mode', 'Failed', 'Skipped'], $rows);
        }

        return self::SUCCESS;
    }
}
