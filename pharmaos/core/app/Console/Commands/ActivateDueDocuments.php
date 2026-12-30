<?php

namespace App\Console\Commands;

use App\Models\Organisation;
use App\Services\Documents\DocumentControl;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** Daily: approved document versions whose effective date has come become effective. */
class ActivateDueDocuments extends Command
{
    protected $signature = 'pharmaos:documents:activate';

    protected $description = 'Make approved document versions effective on their effective date';

    public function handle(TenantContext $context, DocumentControl $control): int
    {
        $orgIds = TenantContext::system(fn (string $c) => Organisation::on($c)->pluck('id'));
        $total = 0;
        foreach ($orgIds as $orgId) {
            // Each org runs under its own RLS context on the app connection, not as the owner.
            $total += $context->run($orgId, fn () => $control->activateDue());
        }
        $this->info("{$total} document version(s) made effective.");

        return self::SUCCESS;
    }
}
