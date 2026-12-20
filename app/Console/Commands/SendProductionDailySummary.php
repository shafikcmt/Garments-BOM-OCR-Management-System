<?php

namespace App\Console\Commands;

use App\Models\AppSetting;
use App\Services\ProductionDailySummaryMailer;
use Illuminate\Console\Command;

/** Daily: emails the production summary to everyone who holds "receive daily summary mail". */
class SendProductionDailySummary extends Command
{
    protected $signature = 'production:send-daily-summary {--date= : Report date (Y-m-d). Default: newest day with a DPR} {--scheduled : Run from the scheduler: send once a day at the time set on the Mail Recipients screen}';

    protected $description = 'Email the daily production summary to the assigned management users';

    public function handle(ProductionDailySummaryMailer $mailer): int
    {
        if ($this->option('scheduled')) {
            $now = \App\Support\LocalTime::now();
            $time = (string) AppSetting::get('production_mail.send_time', '19:30');
            $time = preg_match('/^\d{2}:\d{2}$/', $time) ? $time : '19:30';
            $due = $now->copy()->setTimeFromTimeString($time);

            // Send once a day, in the hour that starts at the chosen time.
            if (AppSetting::get('production_mail.enabled', '1') !== '1'
                || $now->lt($due) || $now->gte($due->copy()->addHour())
                || AppSetting::get('production_mail.last_sent') === $now->toDateString()) {
                return self::SUCCESS;
            }
            AppSetting::put('production_mail.last_sent', $now->toDateString());
        }

        $result = $mailer->send($this->option('date') ?: null);
        $this->line($result['message']);

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
