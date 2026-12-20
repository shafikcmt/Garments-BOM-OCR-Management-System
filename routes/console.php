<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('po:check-missing-pi-alerts')->dailyAt('09:00')->timezone('Asia/Dhaka');
// TnA tasks from auto-apply templates first, so the reminder that follows counts them.
Schedule::command('tna:apply')->dailyAt('08:15')->timezone('Asia/Dhaka');
Schedule::command('followups:remind')->dailyAt('08:30')->timezone('Asia/Dhaka');
// Supplier bills that have waited too long at one step (Bill Tracker).
Schedule::command('bill-tracker:remind')->dailyAt('09:15')->timezone('Asia/Dhaka');

// Vendors past their expiry date become inactive (and the change is audited).
Schedule::call(fn () => app(\App\Services\VendorMaster::class)->expireOverdue())->name('vendors:expire')->dailyAt('00:30')->timezone('Asia/Dhaka');

// Daily production summary for management (the newest day that has a DPR).
// Runs every minute; the command itself sends once a day at the time chosen on Production > Mail Recipients (default 19:30).
Schedule::command('production:send-daily-summary --scheduled')->everyMinute()->withoutOverlapping()->timezone('Asia/Dhaka');
