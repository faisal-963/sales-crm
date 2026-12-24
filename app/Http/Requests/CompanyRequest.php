<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesCustomFields;
use App\Models\Choice;
use App\Models\Company;
use App\Support\Setup;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyRequest extends FormRequest
{
    use ValidatesCustomFields;

    /** Also used by the CSV import. */
    public const DETAILS = [
        'name' => ['required', 'string', 'max:255'],
        'industry' => ['nullable', 'string', 'max:100'],
        'email' => ['nullable', 'email', 'max:255'],
        'phone' => ['nullable', 'string', 'max:50'],
        'website' => ['nullable', 'url:http,https', 'max:255'],
        'city' => ['nullable', 'string', 'max:100'],
        'notes' => ['nullable', 'string', 'max:5000'],
    ];

    public function rules(): array
    {
        return self::DETAILS + [
            'type' => ['required', Rule::in(app(Setup::class)->choices(Choice::COMPANY_TYPES)->pluck('key'))],
            'owner_id' => ['sometimes', 'required', 'integer', $this->assignableOwner()],
        ] + $this->customRules(Company::ENTITY, $this->route('company'));
    }

    public function companyData(): array
    {
        return $this->withCustom($this->validated(), Company::ENTITY, $this->route('company'));
    }

    /** Someone the user may assign, or the company's current owner (an unchanged form is always valid). */
    private function assignableOwner(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            /** @var Company|null $company */
            $company = $this->route('company');

            if ((int) $value !== $company?->owner_id && ! $this->user()->assignableOwners()->whereKey((int) $value)->exists()) {
                $fail(__('messages.companies.owner'));
            }
        };
    }
}
