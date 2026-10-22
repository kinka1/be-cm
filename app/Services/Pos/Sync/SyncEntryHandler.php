<?php

namespace App\Services\Pos\Sync;

interface SyncEntryHandler
{
    /**
     * Process one entry inside the caller's DB transaction.
     * Returns extra result fields (at least `server_id`).
     *
     * @throws SyncRejected|SyncRetry
     */
    public function handle(SyncContext $context, string $localId, array $payload): array;
}
