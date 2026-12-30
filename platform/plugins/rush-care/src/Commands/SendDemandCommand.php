<?php

namespace Botble\RushCare\Commands;

use Botble\RushCare\Domain\Demand\WeeklyDemand;
use Botble\RushCare\Services\DemandSender;
use Illuminate\Console\Command;
use Throwable;

class SendDemandCommand extends Command
{
    protected $signature = 'rush-care:send-demand {--week= : Monday of the week (yyyy-mm-dd); default: last finished week} {--dry-run : Print what would be sent}';

    protected $description = 'Send one week of sales totals (per product, no customer data) to PharmaOS';

    public function handle(DemandSender $sender): int
    {
        $week = $this->option('week') ?: WeeklyDemand::lastCompleteWeek(new \DateTimeImmutable);

        try {
            if ($this->option('dry-run')) {
                $this->line(json_encode(['observations' => WeeklyDemand::observations($sender->soldLines($week), $week)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

                return self::SUCCESS;
            }
            $s = $sender->send($week);
        } catch (Throwable $e) {
            report($e);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Week of {$week}: {$s['observations']} products, {$s['accepted']} accepted, {$s['duplicate']} already sent.");
        foreach ($s['refused'] as $line) {
            $this->warn("Refused: {$line}");
        }

        return $s['refused'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
