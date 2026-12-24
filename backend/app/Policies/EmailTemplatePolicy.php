<?php

namespace App\Policies;

use App\Models\EmailTemplate;
use App\Models\User;

class EmailTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_email_templates')
            || $user->can('create_email_templates')
            || $user->can('update_email_templates');
    }

    public function view(User $user, EmailTemplate $template): bool
    {
        return $template->company_id === $user->company_id
            && $user->can('view_email_templates');
    }

    public function create(User $user): bool
    {
        return $user->can('create_email_templates');
    }

    public function update(User $user, EmailTemplate $template): bool
    {
        return $template->company_id === $user->company_id
            && $user->can('update_email_templates');
    }

    public function delete(User $user, EmailTemplate $template): bool
    {
        return $template->company_id === $user->company_id
            && $user->can('delete_email_templates');
    }
}
