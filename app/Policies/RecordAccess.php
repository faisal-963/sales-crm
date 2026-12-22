<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * The "access" ability: may this user see and work with this record?
 *
 * One rule covers companies, contacts, deals, activities and quotes, because each of them
 * has a visibleTo() scope based on the company's owner. A refusal answers 404, not 403,
 * so the API does not confirm that someone else's record exists.
 */
class RecordAccess
{
    public function check(User $user, Model $record): Response
    {
        $companyId = $record instanceof Company ? $record->id : $record->company_id;

        return Company::query()->visibleTo($user)->whereKey($companyId)->exists()
            ? Response::allow()
            // Same message as for a missing record, which would otherwise give the existence away.
            : Response::denyAsNotFound((new ModelNotFoundException)->setModel($record::class, $record->getKey())->getMessage());
    }
}
