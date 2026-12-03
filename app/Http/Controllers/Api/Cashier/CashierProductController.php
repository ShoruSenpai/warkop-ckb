<?php

namespace App\Http\Controllers\Api\Cashier;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cashier\StoreOrderRequest;
use App\Http\Resources\Cashier\OrderResource;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CashierProductController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
    ) {}

    public function indexOrders(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $orders = $this->orderService->listActiveShiftOrders($validated['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'message' => 'Daftar pesanan shift aktif berhasil diambil.',
            'data' => OrderResource::collection($orders->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
                'last_page' => $orders->lastPage(),
                'from' => $orders->firstItem(),
                'to' => $orders->lastItem(),
                'has_more' => $orders->hasMorePages(),
            ],
        ]);
    }

    public function showOrder(Request $request, int $order): JsonResponse
    {
        $persistedOrder = $this->orderService->findActiveShiftOrder($order);

        return response()->json([
            'success' => true,
            'message' => 'Detail pesanan berhasil diambil.',
            'data' => (new OrderResource($persistedOrder))->resolve($request),
        ]);
    }

    public function storeOrder(StoreOrderRequest $request): JsonResponse
    {
        $result = $this->orderService->createOrder($request->validated());
        $statusCode = $result['created'] ? 201 : 200;

        return response()->json([
            'success' => true,
            'replayed' => ! $result['created'],
            'message' => $result['created']
                ? 'Pesanan berhasil disimpan.'
                : 'Pesanan sudah tersimpan sebelumnya.',
            'data' => (new OrderResource($result['order']))->resolve($request),
        ], $statusCode);
    }
}
