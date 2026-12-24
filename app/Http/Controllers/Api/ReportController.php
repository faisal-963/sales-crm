<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Reports\ReportService;
use App\Services\Reports\SalesAnalysis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function dashboard(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->reports->dashboard($request->user())]);
    }

    public function team(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->reports->team($request->user())]);
    }

    public function forecast(Request $request, SalesAnalysis $analysis): JsonResponse
    {
        return response()->json(['data' => $analysis->forecast($request->user())]);
    }

    public function losses(Request $request, SalesAnalysis $analysis): JsonResponse
    {
        return response()->json(['data' => $analysis->losses($request->user())]);
    }

    public function stageTimes(Request $request, SalesAnalysis $analysis): JsonResponse
    {
        return response()->json(['data' => $analysis->stageTimes($request->user())]);
    }

    public function best(Request $request, SalesAnalysis $analysis): JsonResponse
    {
        return response()->json(['data' => $analysis->best($request->user())]);
    }
}
