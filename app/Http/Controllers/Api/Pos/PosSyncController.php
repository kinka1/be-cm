<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\PosSyncRequest;
use App\Services\Pos\Sync\PosSyncService;
use Illuminate\Http\JsonResponse;

class PosSyncController extends Controller
{
    public function store(PosSyncRequest $request, PosSyncService $service): JsonResponse
    {
        $user = $request->user();

        if (! $user->employee_id) {
            return response()->json([
                'status' => 'gagal',
                'message' => 'user belum terhubung ke employee',
                'data' => null,
            ], 422);
        }

        $validated = $request->validated();
        $results = $service->process((int) $validated['store_id'], $user, $validated['entries']);

        return response()->json([
            'status' => 'sukses',
            'message' => 'ok',
            'data' => ['results' => $results],
        ]);
    }
}
