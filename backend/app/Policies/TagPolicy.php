<?php

namespace App\Policies;

use App\Models\Tag;
use App\Models\User;

class TagPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Tag $tag): bool
    {
        return $user->company_id === $tag->company_id;
    }

    public function create(User $user): bool
    {
        return $user->can('update_customers');
    }

    public function update(User $user, Tag $tag): bool
    {
        return $user->can('update_customers') && $user->company_id === $tag->company_id;
    }

    public function delete(User $user, Tag $tag): bool
    {
        return $user->can('update_customers') && $user->company_id === $tag->company_id;
    }
}
