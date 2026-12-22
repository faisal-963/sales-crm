<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesCustomFields;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Rules\VisibleRecord;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

class DealRequest extends FormRequest
{
    use ValidatesCustomFields;

    public function rules(): array
    {
        $companyId = $this->route('deal')?->company_id ?? (int) $this->input('company_id');

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'value' => ['required', 'decimal:0,2', 'min:0', 'max:999999999'],
            'contact_id' => ['nullable', new VisibleRecord(Contact::class, $this->user(), $companyId)],
            'expected_close_date' => ['nullable', 'date_format:Y-m-d'],
        ] + $this->customRules(Deal::ENTITY, $this->route('deal'));

        return $this->route('deal')
            ? $rules
            : $rules + ['company_id' => ['required', new VisibleRecord(Company::class, $this->user())]];
    }

    /** Validated fields with the value in cents, without company_id. */
    public function dealData(): array
    {
        $data = $this->safe()->except('company_id');
        $data['value'] = Money::toMinor($data['value']);

        return $this->withCustom($data, Deal::ENTITY, $this->route('deal'));
    }
}
