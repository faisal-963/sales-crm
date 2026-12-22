<?php

namespace App\Services\Companies;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

class CompanyService
{
    /**
     * Updates a company. A new owner also takes over the open deals and open activities;
     * closed deals keep the owner who earned them.
     */
    public function update(Company $company, array $data): Company
    {
        return DB::transaction(function () use ($company, $data) {
            $company->update($data);

            if ($company->wasChanged('owner_id')) {
                $company->openDeals()->update(['owner_id' => $company->owner_id]);
                $company->activities()->withStatus('open')->update(['user_id' => $company->owner_id]);
            }

            return $company;
        });
    }
}
