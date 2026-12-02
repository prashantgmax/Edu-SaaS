<?php

use App\Services\Membership\MembershipExpiryService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Scheduled jobs (run `php artisan schedule:run` every minute from cron /
| Task Scheduler in each environment — deployment, Phase 37).
*/
Schedule::command('eams:payments:reconcile')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('eams:member-files:prune')->hourly()->withoutOverlapping();
Schedule::command('eams:elections:advance')->everyMinute()->withoutOverlapping();
Schedule::command('eams:approvals:expire')->everyFifteenMinutes()->withoutOverlapping();
// Off until the rules are confirmed (BD-05): without them the command only reports that it is off.
Schedule::command('eams:memberships:expire')->dailyAt('00:30')->timezone((string) config('eams.display_timezone', 'Asia/Kolkata'))->withoutOverlapping()
    ->when(fn (): bool => MembershipExpiryService::isEnabled());
