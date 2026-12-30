<?php

namespace Botble\RushCare\Models\Concerns;

use LogicException;

/** Ledger rows are inserted once. A correction is a new row, never an update or delete. */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(fn ($model) => throw new LogicException(static::class.' is append-only: add a new row instead of updating.'));
        static::deleting(fn ($model) => throw new LogicException(static::class.' is append-only: rows cannot be deleted.'));
    }
}
