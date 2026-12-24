<?php

namespace App\Services\Company;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class CompanyListService extends CompanyService
{
    /**
     * Every company for someone who can switch between them, and just their own for anyone else.
     */
    public static function listCompanies(User $user): Collection
    {
        return Company::query()
            ->unless($user->can('switch_companies'), fn ($query) => $query->whereKey($user->company_id))
            ->orderBy('name')
            ->get();
    }
}
