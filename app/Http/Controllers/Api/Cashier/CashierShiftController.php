<?php

namespace App\Http\Controllers\Api\Cashier;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cashier\CloseShiftRequest;
use App\Http\Requests\Cashier\OpenShiftRequest;
use App\Http\Requests\Cashier\TerminalLogoutRequest;
use App\Http\Resources\Cashier\CashierShiftResource;
use App\Services\CashierShiftService;
use App\Services\StoreOperationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CashierShiftController extends Controller
{
    public function __construct(
        private readonly CashierShiftService $shiftService,
        private readonly StoreOperationService $storeOperationService,
    ) {
    }

    public function current(Request $request): JsonResponse
    {
        $shift = $this->shiftService->current();

        if (!$shift) {
            return response()->json([
                'success' => true,
                'message' => 'POS dalam mode standby.',
                'data' => [
                    'status' => 'standby',
                    'shift' => null,
                ],
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Shift kasir aktif ditemukan.',
            'data' => [
                'status' => 'active',
                'shift' => (new CashierShiftResource($shift))->resolve($request),
            ],
        ]);
    }

    public function open(OpenShiftRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $rateLimitKey = sprintf(
            'cashier-pin:%s|%s',
            (string) $request->user()?->id,
            (string) $request->ip(),
        );

        $shift = $this->shiftService->open(
            pinCode: (string) $validated['pin_code'],
            scheduleId: isset($validated['schedule_id']) ? (int) $validated['schedule_id'] : null,
            startingCash: isset($validated['starting_cash']) ? (int) $validated['starting_cash'] : 0,
            rateLimitKey: $rateLimitKey,
        );

        return response()->json([
            'success' => true,
            'message' => 'Shift kasir berhasil dibuka.',
            'data' => [
                'status' => 'active',
                'shift' => (new CashierShiftResource($shift))->resolve($request),
            ],
        ], 201);
    }

    public function close(CloseShiftRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $shift = $this->shiftService->close(
            endingCash: isset($validated['ending_cash']) ? (int) $validated['ending_cash'] : null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Shift kasir berhasil ditutup.',
            'data' => [
                'status' => 'standby',
                'shift' => (new CashierShiftResource($shift))->resolve($request),
            ],
        ]);
    }

    public function storeStatus(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Status operasional toko berhasil diambil.',
            'data' => $this->storeOperationService->evaluate(),
        ]);
    }

    public function terminalLogout(TerminalLogoutRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $cashierUser = $request->user();

        $rateLimitKey = sprintf(
            'cashier-terminal-logout:%s|%s',
            (string) $cashierUser->id,
            (string) $request->ip(),
        );

        $this->shiftService->terminalLogout(
            cashierUser: $cashierUser,
            supervisorEmail: (string) $validated['email'],
            supervisorPassword: (string) $validated['password'],
            rateLimitKey: $rateLimitKey,
            ipAddress: $request->ip(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Terminal kasir berhasil logout.',
        ]);
    }
}

