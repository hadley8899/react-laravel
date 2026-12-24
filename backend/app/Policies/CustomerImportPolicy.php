<?php

namespace App\Policies;

use App\Models\CustomerImport;
use App\Models\User;

class CustomerImportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('create_customers');
    }

    public function view(User $user, CustomerImport $import): bool
    {
        return $user->company_id === $import->company_id && $user->can('create_customers');
    }

    public function create(User $user): bool
    {
        return $user->can('create_customers');
    }

    public function update(User $user, CustomerImport $import): bool
    {
        return $this->view($user, $import);
    }
}
