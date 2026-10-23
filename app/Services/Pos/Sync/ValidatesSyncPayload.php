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

    /**
     * Shown to the cashier (spec 4.5), so every rule the handlers use has an Indonesian message.
     * Field names stay technical (:attribute is Laravel's default display).
     * Guard for new rules: test_invalid_payload_messages_are_in_indonesian (PosSyncTest).
     */
    private const MESSAGES = [
        'required' => ':attribute wajib diisi.',
        'required_if' => ':attribute wajib diisi.',
        'present' => ':attribute wajib dikirim.',
        'uuid' => ':attribute harus berupa UUID.',
        'integer' => ':attribute harus berupa bilangan bulat.',
        'numeric' => ':attribute harus berupa angka.',
        'string' => ':attribute harus berupa teks.',
        'array' => ':attribute harus berupa daftar.',
        'date' => ':attribute harus berupa tanggal.',
        'after_or_equal' => ':attribute harus pada atau setelah :date.',
        'before' => ':attribute harus sebelum :date.',
        'in' => ':attribute tidak dikenal.',
        'gt' => ':attribute harus lebih dari :value.',
        'min' => [
            'numeric' => ':attribute minimal :min.',
            'string' => ':attribute minimal :min karakter.',
            'array' => ':attribute minimal :min item.',
            'file' => ':attribute minimal :min kilobita.',
        ],
        'max' => [
            'numeric' => ':attribute maksimal :max.',
            'string' => ':attribute maksimal :max karakter.',
            'array' => ':attribute maksimal :max item.',
            'file' => ':attribute maksimal :max kilobita.',
        ],
    ];

    private function validatePayload(array $payload, array $rules): array
    {
        $validator = Validator::make($payload, $rules, self::MESSAGES);

        if ($validator->fails()) {
            throw new SyncRejected('invalid_payload', 'Data tidak valid: '.$validator->errors()->first());
        }

        return $validator->validated();
    }
}
