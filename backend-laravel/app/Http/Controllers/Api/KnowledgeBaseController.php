<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeBase;
use App\Services\KnowledgeBaseSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KnowledgeBaseController extends Controller
{
    public function __construct(
        protected KnowledgeBaseSyncService $syncService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = collect($this->syncService->buildActiveSnapshot());

        return response()->json([
            'status' => 'success',
            'data' => $data,
            'total' => $data->count(),
            'sync_status' => $this->syncService->getSyncDiagnostics(),
        ]);
    }

    public function syncStatus(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->syncService->getSyncDiagnostics(
                includeRemote: $request->boolean('remote', false),
            ),
        ]);
    }
}
