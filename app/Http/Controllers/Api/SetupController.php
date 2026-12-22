<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Setup\BusinessRequest;
use App\Http\Requests\Setup\ChoiceRequest;
use App\Http\Requests\Setup\FieldRequest;
use App\Http\Requests\Setup\StageRequest;
use App\Models\Choice;
use App\Models\CustomField;
use App\Models\Stage;
use App\Services\Setup\SetupService;
use App\Services\Setup\TemplateService;
use App\Support\Setup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Customize page. show() is for everyone, because every screen needs the names of stages and types;
 * the rest is for admins. Each change answers with the whole setup, so the page never has to guess what followed from it.
 */
class SetupController extends Controller
{
    private const KINDS = ['stages' => Stage::class, 'choices' => Choice::class, 'fields' => CustomField::class];

    public function __construct(private readonly Setup $setup, private readonly SetupService $service) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->setup->toArray()]);
    }

    public function details(): JsonResponse
    {
        return response()->json(['data' => $this->setup->toArray() + $this->service->details()]);
    }

    public function storeStage(StageRequest $request): JsonResponse
    {
        $this->service->saveStage($request->validated());

        return $this->details();
    }

    public function updateStage(StageRequest $request, Stage $stage): JsonResponse
    {
        $this->service->saveStage($request->validated(), $stage);

        return $this->details();
    }

    public function destroyStage(Request $request, Stage $stage): JsonResponse
    {
        $this->service->deleteStage($stage, $this->filter($request, 'move_to'), $request->user());

        return $this->details();
    }

    public function storeChoice(ChoiceRequest $request): JsonResponse
    {
        $this->service->saveChoice($request->validated());

        return $this->details();
    }

    public function updateChoice(ChoiceRequest $request, Choice $choice): JsonResponse
    {
        $this->service->saveChoice($request->validated(), $choice);

        return $this->details();
    }

    public function destroyChoice(Request $request, Choice $choice): JsonResponse
    {
        $this->service->deleteChoice($choice, $this->filter($request, 'move_to'));

        return $this->details();
    }

    public function storeField(FieldRequest $request): JsonResponse
    {
        $this->service->saveField($request->validated());

        return $this->details();
    }

    public function updateField(FieldRequest $request, CustomField $field): JsonResponse
    {
        $this->service->saveField($request->validated(), $field);

        return $this->details();
    }

    public function destroyField(CustomField $field): JsonResponse
    {
        $this->service->deleteField($field);

        return $this->details();
    }

    /** @param  string  $kind  a key of KINDS; the route allows no other */
    public function reorder(Request $request, string $kind): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']]);
        $this->service->reorder(self::KINDS[$kind], $data['ids']);

        return $this->details();
    }

    public function business(BusinessRequest $request): JsonResponse
    {
        $this->service->saveBusiness($request->validated());

        return $this->details();
    }

    public function template(Request $request, TemplateService $templates, string $template): JsonResponse
    {
        abort_unless(array_key_exists($template, config('templates')), 404);
        $templates->apply($template, $request->user());

        return $this->details();
    }
}
