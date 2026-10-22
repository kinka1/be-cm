<?php

namespace App\Services\Pos\Sync;

use App\Services\Pos\CashierSessionSummaryService;

class SessionCloseHandler implements SyncEntryHandler
{
    use ValidatesSyncPayload;

    public function __construct(private readonly CashierSessionSummaryService $summaries) {}

    public function handle(SyncContext $context, string $localId, array $payload): array
    {
        $data = $this->validatePayload($payload, [
            'session_local_id' => ['required', 'uuid'],
            'session_server_id' => ['nullable', 'integer'],
            'closing_cash' => ['required', 'numeric', 'min:0', 'max:'.self::MAX_AMOUNT],
            'closing_notes' => ['nullable', 'string', 'max:1000'],
            'closed_at' => ['required', 'date', ...self::DATE_WINDOW],
            'client_summary' => ['required', 'array'],
            'client_summary.expected_cash' => ['required', 'numeric'],
            'client_summary.cash_sales' => ['required', 'numeric', 'min:0'],
            'client_summary.non_cash_sales' => ['required', 'numeric', 'min:0'],
            'client_summary.cash_in' => ['required', 'numeric', 'min:0'],
            'client_summary.cash_out' => ['required', 'numeric', 'min:0'],
            'client_summary.order_count' => ['required', 'integer', 'min:0'],
        ]);

        $session = $context->session($data, mustBeOpen: true);
        $server = $this->summaries->summarize($session);
        $client = $data['client_summary'];

        $mismatch = abs($server['expected_cash'] - (float) $client['expected_cash']) >= 1
            || abs($server['cash_sales'] - (float) $client['cash_sales']) >= 1
            || abs(($server['qris_sales'] + $server['transfer_sales']) - (float) $client['non_cash_sales']) >= 1
            || abs($server['cash_in'] - (float) $client['cash_in']) >= 1
            || abs($server['cash_out'] - (float) $client['cash_out']) >= 1
            || $server['total_orders'] !== (int) $client['order_count'];

        $session->update([
            'closing_cash' => $data['closing_cash'],
            'closing_notes' => $data['closing_notes'] ?? null,
            'expected_cash' => $server['expected_cash'],
            'cash_difference' => (float) $data['closing_cash'] - $server['expected_cash'],
            'status' => 'closed',
            'closed_at' => $context->localTime($data['closed_at']),
            // The session owner, not the logged-in user: the tablet may sync after someone else logged in.
            'closed_by' => $session->employee_id,
            'client_summary' => $client,
            'summary_mismatch' => $mismatch,
        ]);

        return ['server_id' => $session->id, 'summary_mismatch' => $mismatch];
    }
}
