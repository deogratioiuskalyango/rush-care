<?php

namespace Botble\RushCare\Commands;

use Botble\RushCare\Services\RefillReminderService;
use Illuminate\Console\Command;

class SendRefillRemindersCommand extends Command
{
    protected $signature = 'rush-care:refill-reminders';

    protected $description = 'Send the reorder reminders customers asked for that are due today';

    public function handle(RefillReminderService $reminders): int
    {
        $this->info('Reminders sent: '.$reminders->sendDue());

        return self::SUCCESS;
    }
}
