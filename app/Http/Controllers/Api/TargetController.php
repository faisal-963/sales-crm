<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TargetRequest;
use App\Services\Targets\TargetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Everybody sees their own target; managers and admins also see and set those of their people. */
class TargetController extends Controller
{
    public function __construct(private readonly TargetService $targets) {}

    public function index(Request $request): JsonResponse
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now()->format('Y-m');

        return $this->show($request, $month);
    }

    public function update(TargetRequest $request): JsonResponse
    {
        $this->targets->save($request->validated('month'), $request->amounts());

        return $this->show($request, $request->validated('month'));
    }

    private function show(Request $request, string $month): JsonResponse
    {
        return response()->json(['data' => $this->targets->month($request->user(), $month)]);
    }
}
