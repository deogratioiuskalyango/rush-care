<?php

namespace Botble\RushCare\Commands;

use Botble\RushCare\Domain\EveningSummary;
use Botble\RushCare\Services\EveningSummaryService;
use DateTimeImmutable;
use Illuminate\Console\Command;
use Throwable;

class SendEveningSummariesCommand extends Command
{
    protected $signature = 'rush-care:evening-summaries
        {--shop= : Only this shop id}
        {--date= : Business date (yyyy-mm-dd); with --shop}
        {--preview : Print the message for --shop instead of sending}';

    protected $description = 'Send the evening summary to each shop whose closing time has passed (once per day)';

    public function handle(EveningSummaryService $summaries): int
    {
        if ($this->option('preview')) {
            $payload = $summaries->build((string) $this->option('shop'), (string) ($this->option('date') ?: now('Africa/Kampala')->toDateString()));
            $t = fn (string $key, array $r) => trans('plugins/rush-care::counter.summary.'.$key, $r);
            $this->line(EveningSummary::text($payload, $t));
            $this->line('');
            $this->line('SMS: '.EveningSummary::sms($payload, $t));

            return self::SUCCESS;
        }

        $shops = $this->option('shop') ? [(string) $this->option('shop')] : $summaries->dueShops(new DateTimeImmutable);
        $failed = 0;
        foreach ($shops as $shopId) {
            try {
                $result = $summaries->send($shopId, $this->option('date') ?: null);
            } catch (Throwable $e) {
                report($e);
                $result = 'failed';
            }
            $failed += $result === 'failed' ? 1 : 0;
            $this->line("{$shopId}: {$result}");
        }
        $this->info(count($shops).' shop(s) checked.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
