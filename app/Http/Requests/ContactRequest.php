<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesCustomFields;
use App\Models\Company;
use App\Models\Contact;
use App\Rules\VisibleRecord;
use Illuminate\Foundation\Http\FormRequest;

class ContactRequest extends FormRequest
{
    use ValidatesCustomFields;

    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ] + $this->customRules(Contact::ENTITY, $this->route('contact'));

        // A contact stays with its company, so company_id only counts when creating.
        return $this->route('contact')
            ? $rules
            : $rules + ['company_id' => ['required', new VisibleRecord(Company::class, $this->user())]];
    }

    public function contactData(): array
    {
        return $this->withCustom($this->validated(), Contact::ENTITY, $this->route('contact'));
    }
}
