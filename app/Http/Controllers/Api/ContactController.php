<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContactRequest;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ContactController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = $this->filter($request, 'search');

        $contacts = Contact::query()
            ->visibleTo($request->user())
            ->with('company:id,name')
            ->when($search !== null, fn ($q) => $q->where(fn ($q) => $q
                ->whereAny(['name', 'email', 'phone'], 'like', "%{$search}%")
                ->orWhereHas('company', fn ($q) => $q->where('name', 'like', "%{$search}%"))
                ->orWhereCustom($search)))
            ->when($this->filter($request, 'company_id'), fn ($q, $id) => $q->where('company_id', $id))
            ->orderBy('name')->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return ContactResource::collection($contacts);
    }

    public function store(ContactRequest $request): JsonResponse
    {
        $contact = Contact::create($request->contactData());

        return (new ContactResource($contact->load('company:id,name')))->response()->setStatusCode(201);
    }

    public function update(ContactRequest $request, Contact $contact): ContactResource
    {
        $contact->update($request->contactData());

        return new ContactResource($contact->load('company:id,name'));
    }

    public function destroy(Contact $contact): Response
    {
        $contact->delete();

        return response()->noContent();
    }
}
