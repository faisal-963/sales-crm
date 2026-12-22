<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuoteRequest;
use App\Http\Resources\QuoteResource;
use App\Models\Deal;
use App\Models\Quote;
use App\Services\Quotes\QuotePdf;
use App\Services\Quotes\QuoteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class QuoteController extends Controller
{
    public function __construct(private readonly QuoteService $quotes) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $search = $this->filter($request, 'search');

        $quotes = Quote::query()
            ->visibleTo($request->user())
            ->with(QuoteResource::RELATIONS)
            ->when($request->boolean('awaiting_me'), fn ($q) => $q->awaiting($request->user()))
            ->when($this->filter($request, 'status'), fn ($q, $status) => $q->where('status', $status))
            ->when($this->filter($request, 'deal_id'), fn ($q, $id) => $q->where('deal_id', $id))
            ->when($search !== null, fn ($q) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$search}%")
                ->orWhereHas('company', fn ($q) => $q->where('name', 'like', "%{$search}%"))
                ->orWhereHas('deal', fn ($q) => $q->where('title', 'like', "%{$search}%"))))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return QuoteResource::collection($quotes);
    }

    public function show(Quote $quote): QuoteResource
    {
        return $this->resource($quote);
    }

    public function store(QuoteRequest $request): JsonResponse
    {
        $deal = Deal::findOrFail($request->validated('deal_id'));
        $quote = $this->quotes->create($deal, $request->quoteData(), $request->user());

        return $this->resource($quote)->response()->setStatusCode(201);
    }

    public function update(QuoteRequest $request, Quote $quote): QuoteResource
    {
        return $this->resource($this->quotes->update($quote, $request->quoteData()));
    }

    public function destroy(Quote $quote): Response
    {
        $this->quotes->delete($quote);

        return response()->noContent();
    }

    public function submit(Request $request, Quote $quote): QuoteResource
    {
        return $this->resource($this->quotes->submit($quote, $request->user()));
    }

    public function approve(Request $request, Quote $quote): QuoteResource
    {
        return $this->resource($this->quotes->approve($quote, $request->user()));
    }

    public function reject(Request $request, Quote $quote): QuoteResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return $this->resource($this->quotes->reject($quote, $data['reason']));
    }

    public function send(Request $request, Quote $quote): QuoteResource
    {
        return $this->resource($this->quotes->send($quote, $request->user()));
    }

    public function accept(Request $request, Quote $quote): QuoteResource
    {
        return $this->resource($this->quotes->accept($quote, $request->user()));
    }

    public function decline(Quote $quote): QuoteResource
    {
        return $this->resource($this->quotes->decline($quote));
    }

    public function pdf(Quote $quote, QuotePdf $pdf): Response
    {
        return response($pdf->render($quote), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$quote->number}.pdf\"",
        ]);
    }

    private function resource(Quote $quote): QuoteResource
    {
        return new QuoteResource(Quote::with([...QuoteResource::RELATIONS, 'items'])->findOrFail($quote->id));
    }
}
