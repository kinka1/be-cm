<?php

namespace App\Services\Pos\Sync;

use Illuminate\Support\Facades\Validator;

trait ValidatesSyncPayload
{
    /*
     * Values outside these bounds would make the insert fail with a database error on every
     * resend, blocking the tablet's queue. Rejecting them as invalid_payload lets the queue move on.
     */

    /** Fits decimal(15,2) money columns. */
    private const MAX_AMOUNT = 1000000000000;

    /** Fits decimal(12,4) quantity columns. */
    private const MAX_QUANTITY = 10000;

    /** Inside the MySQL TIMESTAMP range (1970-2038), e.g. a tablet clock reset to 1970. */
    private const DATE_WINDOW = ['after_or_equal:2000-01-01', 'before:2038-01-19'];

    private function validatePayload(array $payload, array $rules): array
    {
        $validator = Validator::make($payload, $rules);

        if ($validator->fails()) {
            throw new SyncRejected('invalid_payload', 'Data tidak valid: '.$validator->errors()->first());
        }

        return $validator->validated();
    }
}
