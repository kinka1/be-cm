<?php

namespace App\Services\Pos\Sync;

use RuntimeException;

/**
 * Business rejection of one sync entry: not recorded, the tablet shows it to the cashier.
 */
class SyncRejected extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
