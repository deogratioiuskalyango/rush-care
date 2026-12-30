<?php

namespace Botble\RushCare\Commands;

use Botble\RushCare\Services\StorefrontStock;
use Illuminate\Console\Command;

class StorefrontStockCommand extends Command
{
    protected $signature = 'rush-care:storefront-stock';

    protected $description = 'Set website stock from the storefront shop\'s sellable batches (catches batches that expire overnight)';

    public function handle(StorefrontStock $stock): int
    {
        if (StorefrontStock::shopId() === null) {
            $this->warn('RUSH_CARE_STOREFRONT_SHOP_ID is not set; nothing to do.');

            return self::SUCCESS;
        }
        $this->info('Website products updated: '.$stock->sync());

        return self::SUCCESS;
    }
}
