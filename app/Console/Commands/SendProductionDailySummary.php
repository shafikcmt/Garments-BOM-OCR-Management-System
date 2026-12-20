<?php

namespace App\Console\Commands;

use App\Services\ProductionDailySummaryMailer;
use Illuminate\Console\Command;

/** Daily: emails the production summary to everyone who holds "receive daily summary mail". */
class SendProductionDailySummary extends Command
{
    protected $signature = 'production:send-daily-summary {--date= : Report date (Y-m-d). Default: newest day with a DPR}';

    protected $description = 'Email the daily production summary to the assigned management users';

    public function handle(ProductionDailySummaryMailer $mailer): int
    {
        $result = $mailer->send($this->option('date') ?: null);
        $this->line($result['message']);

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
