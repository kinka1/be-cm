<?php

namespace App\Services\Pos\Sync;

use App\Models\CashierCashMovement;
use Illuminate\Validation\Rule;

class CashMovementHandler implements SyncEntryHandler
{
    use ValidatesSyncPayload;

    public function handle(SyncContext $context, string $localId, array $payload): array
    {
        $data = $this->validatePayload($payload, [
            'session_local_id' => ['required', 'uuid'],
            'session_server_id' => ['nullable', 'integer'],
            'type' => ['required', Rule::in(['cash_in', 'cash_out'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:'.self::MAX_AMOUNT],
            'category' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'created_at' => ['required', 'date', ...self::DATE_WINDOW],
        ]);

        $session = $context->session($data, mustBeOpen: true);

        $movement = new CashierCashMovement([
            'client_id' => $localId,
            'cashier_session_id' => $session->id,
            'store_id' => $context->storeId,
            'employee_id' => $session->employee_id,
            'type' => $data['type'],
            'amount' => $data['amount'],
            'category' => $data['category'] ?? null,
            'description' => $data['description'] ?? null,
        ]);
        // Laravel keeps a created_at that is already set, so the tablet's time is stored.
        $movement->created_at = $context->localTime($data['created_at']);
        $movement->save();

        return ['server_id' => $movement->id];
    }
}
