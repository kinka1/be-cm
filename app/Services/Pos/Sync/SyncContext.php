<?php

namespace App\Services\Pos\Sync;

use App\Models\CashierSession;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Carbon;

class SyncContext
{
    public function __construct(
        public readonly int $storeId,
        public readonly User $user,
    ) {}

    public function assertStore(int $storeId): void
    {
        if ($storeId !== $this->storeId) {
            throw new SyncRejected('store_mismatch', 'Toko pada data tidak sesuai dengan toko permintaan.');
        }
    }

    public function assertEmployeeInStore(int $employeeId): void
    {
        $belongs = Employee::query()
            ->whereKey($employeeId)
            ->where(fn ($query) => $query
                ->where('store_id', $this->storeId)
                ->orWhereHas('stores', fn ($stores) => $stores->whereKey($this->storeId)))
            ->exists();

        if (! $belongs) {
            throw new SyncRejected('employee_not_in_store', 'Karyawan tidak terdaftar di toko ini.');
        }
    }

    /**
     * Finds the session an entry belongs to, locked for update.
     * Server id wins over the tablet's local id when both are present.
     */
    public function session(array $payload, bool $mustBeOpen): CashierSession
    {
        $query = CashierSession::query()->where('store_id', $this->storeId)->lockForUpdate();

        $session = ! empty($payload['session_server_id'])
            ? $query->whereKey($payload['session_server_id'])->first()
            : $query->where('client_id', $payload['session_local_id'])->first();

        if ($session === null) {
            throw new SyncRetry('session_unknown', 'Sesi kasir belum diterima server.');
        }

        if ($mustBeOpen && $session->status !== 'open') {
            throw new SyncRejected('session_closed', 'Sesi kasir sudah ditutup.');
        }

        return $session;
    }

    /** Tablet times arrive in UTC; columns are stored in the app timezone (Asia/Jakarta). */
    public function localTime(string $iso): Carbon
    {
        return Carbon::parse($iso)->setTimezone(config('app.timezone'));
    }
}
