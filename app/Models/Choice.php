<?php

namespace App\Models;

use App\Models\Concerns\IsSetup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One entry of a list the admin edits: a type of client or a type of follow-up. Records store the key. */
#[Fillable(['list', 'key', 'name', 'position'])]
class Choice extends Model
{
    use IsSetup;

    public const COMPANY_TYPES = 'company_types';

    public const ACTIVITY_TYPES = 'activity_types';

    /** Each list and the records that use it, in their column "type". */
    public const LISTS = [self::COMPANY_TYPES => Company::class, self::ACTIVITY_TYPES => Activity::class];

    /** A lead becomes a customer with its first won deal, so these two can be renamed but not deleted. */
    public const LEAD = 'lead';

    public const CUSTOMER = 'customer';

    protected function casts(): array
    {
        return ['name' => 'json:unicode', 'position' => 'integer'];
    }

    public function isFixed(): bool
    {
        return $this->list === self::COMPANY_TYPES && in_array($this->key, [self::LEAD, self::CUSTOMER], true);
    }

    /** The records that have this type. */
    public function records(): Builder
    {
        return self::LISTS[$this->list]::query()->where('type', $this->key);
    }
}
