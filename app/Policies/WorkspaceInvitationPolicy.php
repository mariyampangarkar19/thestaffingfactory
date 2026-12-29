<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkspaceInvitation;

/** Whoever looks after freelancers may invite them. */
class WorkspaceInvitationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('freelancers.view');
    }

    public function create(User $user): bool
    {
        return $user->can('freelancers.manage');
    }

    public function update(User $user, WorkspaceInvitation $invitation): bool
    {
        return $user->can('freelancers.manage') && $invitation->accepted_at === null;
    }
}
