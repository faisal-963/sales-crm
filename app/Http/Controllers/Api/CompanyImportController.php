<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Companies\CompanyImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The text of the CSV file comes in twice: first to look at the result, then to save it. */
class CompanyImportController extends Controller
{
    public function __construct(private readonly CompanyImport $import) {}

    public function preview(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->import->read($this->csv($request), $request->user())]);
    }

    public function store(Request $request): JsonResponse
    {
        $added = $this->import->save($this->csv($request), $request->user());

        return response()->json(['data' => ['added' => $added]], 201);
    }

    private function csv(Request $request): string
    {
        return $request->validate(['csv' => ['required', 'string', 'max:1000000']])['csv'];
    }
}
