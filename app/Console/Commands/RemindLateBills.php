<?php

namespace App\Console\Commands;

use App\Services\BillTracker;
use Illuminate\Console\Command;

/**
 * Daily: everyone who can update the Bill Tracker gets ONE notification saying
 * how many open bills have waited the red-alert days or more at one step. An
 * unread one is refreshed instead of a second being added.
 */
class RemindLateBills extends Command
{
    protected $signature = 'bill-tracker:remind';

    protected $description = 'Notify Supply Chain General about bills waiting too long at one step';

    public function handle(BillTracker $tracker): int
    {
        $this->info($tracker->remindLate().' person(s) reminded.');

        return self::SUCCESS;
    }
}
