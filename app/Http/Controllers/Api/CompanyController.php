<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Http\Resources\DealResource;
use App\Models\Company;
use App\Services\Companies\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CompanyController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = $this->filter($request, 'search');

        $companies = Company::query()
            ->visibleTo($request->user())
            ->withFigures()
            ->when($search !== null, fn ($q) => $q->where(fn ($q) => $q
                ->whereAny(['name', 'city', 'email', 'phone'], 'like', "%{$search}%")
                ->orWhereCustom($search)))
            ->when($this->filter($request, 'type'), fn ($q, $type) => $q->where('type', $type))
            ->when($this->filter($request, 'owner_id'), fn ($q, $id) => $q->where('owner_id', $id))
            ->orderBy('name')->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return CompanyResource::collection($companies);
    }

    public function show(Company $company): CompanyResource
    {
        return new CompanyResource($this->reload($company)->load([
            'contacts' => fn ($q) => $q->orderBy('name')->with('company:id,name'),
            'deals' => fn ($q) => $q->latest('id')->with(DealResource::RELATIONS),
        ]));
    }

    public function store(CompanyRequest $request): JsonResponse
    {
        $company = Company::create($request->companyData() + ['owner_id' => $request->user()->id]);

        return (new CompanyResource($this->reload($company)))->response()->setStatusCode(201);
    }

    public function update(CompanyRequest $request, Company $company, CompanyService $companies): CompanyResource
    {
        return new CompanyResource($this->reload($companies->update($company, $request->companyData())));
    }

    public function destroy(Company $company): Response
    {
        if ($company->deals()->exists()) {
            throw new ConflictException(__('messages.companies.has_deals', ['name' => $company->name]));
        }

        $company->delete();

        return response()->noContent();
    }

    private function reload(Company $company): Company
    {
        return Company::query()->withFigures()->findOrFail($company->id);
    }
}
