<?php

namespace App\Http\Requests;

use App\Models\Choice;
use App\Models\Company;
use App\Models\Deal;
use App\Rules\VisibleRecord;
use App\Support\Setup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ActivityRequest extends FormRequest
{
    public function rules(): array
    {
        $companyId = $this->route('activity')?->company_id ?? (int) $this->input('company_id');

        $rules = [
            'type' => ['required', Rule::in(app(Setup::class)->choices(Choice::ACTIVITY_TYPES)->pluck('key'))],
            'subject' => ['required', 'string', 'max:255'],
            'due_at' => ['required', 'date'],
            'deal_id' => ['nullable', new VisibleRecord(Deal::class, $this->user(), $companyId)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];

        return $this->route('activity')
            ? $rules
            : $rules + ['company_id' => ['required', new VisibleRecord(Company::class, $this->user())]];
    }

    /** Validated fields with due_at converted from the client's UTC offset to the app's timezone. */
    public function activityData(): array
    {
        $data = $this->safe()->except('company_id');
        $data['due_at'] = Carbon::parse($data['due_at'])->setTimezone(config('app.timezone'));

        return $data;
    }
}
