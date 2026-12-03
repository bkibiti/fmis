<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('contributions:refresh')->daily();
Schedule::command('loans:refresh')->daily();

// Automatic SMS reminders. Checked every 5 minutes; they go out once a day, as soon as the
// send time set on SMS > Reminders has passed in Tanzania (whatever the server's own clock says).
Schedule::command('sms:reminders --scheduled')->everyFiveMinutes()->withoutOverlapping();
