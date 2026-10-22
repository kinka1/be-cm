<?php

namespace App\Services\Pos\Sync;

use App\Models\PosSyncEntry;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

class PosSyncService
{
    /** Handlers are resolved per entry, so a batch only builds the handlers it uses. */
    private const HANDLERS = [
        'session_open' => SessionOpenHandler::class,
        'order' => OrderHandler::class,
        'cash_movement' => CashMovementHandler::class,
        'session_close' => SessionCloseHandler::class,
    ];

    /** Laravel re-runs the entry transaction on a deadlock; the rerun then sees the committed entry. */
    private const TRANSACTION_ATTEMPTS = 3;

    /**
     * @param  array<int, array{local_id: string, type: string, payload: array}>  $entries
     * @return array<int, array<string, mixed>>
     */
    public function process(int $storeId, User $user, array $entries): array
    {
        $context = new SyncContext($storeId, $user);
        $entries = array_values($entries);
        $results = [];

        foreach ($entries as $index => $entry) {
            try {
                $results[] = $this->processEntry($context, $entry);
            } catch (Throwable $exception) {
                report($exception);

                // Stop here: this entry and everything after it is retried by the tablet.
                foreach (array_slice($entries, $index) as $pending) {
                    $results[] = $this->result($pending['local_id'], 'retry', 'server_error', 'Server sedang bermasalah. Data akan dikirim ulang.');
                }

                break;
            }
        }

        return $results;
    }

    private function processEntry(SyncContext $context, array $entry): array
    {
        $localId = $entry['local_id'];
        $hash = hash('sha256', $entry['type'].'|'.json_encode($this->canonical($entry['payload'])));

        try {
            return DB::transaction(function () use ($context, $entry, $localId, $hash) {
                $existing = PosSyncEntry::query()->where('local_id', $localId)->lockForUpdate()->first();

                if ($existing !== null) {
                    if ($existing->payload_hash !== $hash) {
                        return $this->result($localId, 'rejected', 'local_id_reused', 'ID data sudah dipakai untuk data yang berbeda.');
                    }

                    return [...$existing->result, 'duplicate' => true];
                }

                $fields = $this->handler($entry['type'])->handle($context, $localId, $entry['payload']);
                $result = ['local_id' => $localId, 'status' => 'ok', ...$fields, 'duplicate' => false];

                PosSyncEntry::query()->create([
                    'local_id' => $localId,
                    'type' => $entry['type'],
                    'store_id' => $context->storeId,
                    'user_id' => $context->user->id,
                    'payload_hash' => $hash,
                    'result' => $result,
                    'processed_at' => now(),
                ]);

                return $result;
            }, self::TRANSACTION_ATTEMPTS);
        } catch (SyncRejected $rejected) {
            // Not recorded: the tablet may retry after the cause is fixed.
            return $this->result($localId, 'rejected', $rejected->errorCode, $rejected->getMessage());
        } catch (SyncRetry $retry) {
            return $this->result($localId, 'retry', $retry->errorCode, $retry->getMessage());
        } catch (UniqueConstraintViolationException) {
            // Another request is processing the same local_id right now.
            return $this->result($localId, 'retry', 'in_progress', 'Data sedang diproses. Akan dikirim ulang.');
        }
    }

    /**
     * JSON object key order carries no meaning, so a resend with reordered keys must hash the same.
     * List order (e.g. items) does matter and is kept.
     */
    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $value = array_map(fn (mixed $item) => $this->canonical($item), $value);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    private function handler(string $type): SyncEntryHandler
    {
        return app(self::HANDLERS[$type]);
    }

    private function result(string $localId, string $status, string $code, string $message): array
    {
        return ['local_id' => $localId, 'status' => $status, 'code' => $code, 'message' => $message];
    }
}
