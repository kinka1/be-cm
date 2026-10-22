<?php

namespace App\Services\Pos\Sync;

use RuntimeException;

/**
 * The entry cannot be processed yet (e.g. its session has not arrived); the tablet resends it later.
 */
class SyncRetry extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
