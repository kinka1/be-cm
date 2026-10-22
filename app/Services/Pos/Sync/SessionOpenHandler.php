<?php

namespace App\Services\Pos\Sync;

use App\Models\CashierSession;

class SessionOpenHandler implements SyncEntryHandler
{
    use ValidatesSyncPayload;

    public function handle(SyncContext $context, string $localId, array $payload): array
    {
        $data = $this->validatePayload($payload, [
            'store_id' => ['required', 'integer'],
            'employee_id' => ['required', 'integer'],
            'opening_cash' => ['required', 'numeric', 'min:0', 'max:'.self::MAX_AMOUNT],
            'opening_notes' => ['nullable', 'string', 'max:1000'],
            'opened_at' => ['required', 'date', ...self::DATE_WINDOW],
        ]);

        $context->assertStore((int) $data['store_id']);
        $context->assertEmployeeInStore((int) $data['employee_id']);

        $hasOpenSession = CashierSession::query()
            ->where('store_id', $context->storeId)
            ->where('employee_id', $data['employee_id'])
            ->where('status', 'open')
            ->lockForUpdate()
            ->exists();

        if ($hasOpenSession) {
            throw new SyncRejected('session_conflict', 'Masih ada sesi kasir lain yang terbuka untuk karyawan ini di toko ini.');
        }

        $session = CashierSession::query()->create([
            'client_id' => $localId,
            'store_id' => $context->storeId,
            'employee_id' => $data['employee_id'],
            'opened_by' => $data['employee_id'],
            'opening_cash' => $data['opening_cash'],
            'opening_notes' => $data['opening_notes'] ?? null,
            'status' => 'open',
            'opened_at' => $context->localTime($data['opened_at']),
        ]);

        return ['server_id' => $session->id];
    }
}
