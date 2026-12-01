<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OrderQueueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderQueueStatusController extends Controller
{
    public function __construct(
        protected OrderQueueService $orderQueueService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_number' => ['nullable', 'string', 'max:50'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'sender' => ['nullable', 'string', 'max:255'],
        ]);

        if (
            empty($validated['order_number'])
            && empty($validated['customer_phone'])
            && empty($validated['sender'])
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Isi Order ID, customer_phone, atau sender untuk mengecek antrean.',
            ], 422);
        }

        $lookup = $this->orderQueueService->lookupCustomerStatusData(
            orderNumber: $validated['order_number'] ?? null,
            customerPhone: $validated['customer_phone'] ?? null,
            sender: $validated['sender'] ?? null,
        );

        return response()->json([
            'status' => 'success',
            'found' => $lookup['found'],
            'answer' => $lookup['answer'],
            'data' => $lookup['data'],
        ]);
    }
}
