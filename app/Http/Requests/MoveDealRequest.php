<?php

namespace App\Http\Requests;

use App\Support\Setup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveDealRequest extends FormRequest
{
    /** Reopening a closed deal changes reported results, so reps have to ask their manager. */
    public function authorize(): bool
    {
        return $this->route('deal')->isOpen() || ! $this->user()->isRep();
    }

    public function rules(): array
    {
        return [
            'stage' => ['required', Rule::in(app(Setup::class)->stages()->pluck('key'))],
            'lost_reason' => ['nullable', 'required_if:stage,lost', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['lost_reason.required_if' => __('messages.deals.lost_reason')];
    }

    public function stage(): string
    {
        return $this->validated('stage');
    }
}
