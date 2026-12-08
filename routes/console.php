<?php

use App\Models\PendingRegistration;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Registrations that were never confirmed.
 *
 * `PendingRegistration` is prunable, so this is what actually clears out the
 * rows a bot — or someone who changed their mind — left behind.
 */
Schedule::command('model:prune', ['--model' => [PendingRegistration::class]])
    ->daily()
    ->description('Delete registrations whose email was never confirmed');

/*
 * Drivers who are late with the monthly fee.
 *
 * Nightly rather than checked on request: the block has to arrive even for a
 * driver who has not opened the app, and the notification it writes is how they
 * find out.
 */
Schedule::command('drivers:enforce-subscriptions')
    ->dailyAt('02:00')
    ->description('Block drivers whose monthly subscription fee is overdue');
