<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LaundryPublicSummaryService;
use Illuminate\Http\JsonResponse;

class LaundrySummaryController extends Controller
{
    public function __construct(
        protected LaundryPublicSummaryService $publicSummaryService,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->publicSummaryService->getOverview(),
        ]);
    }
}
