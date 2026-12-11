<?php

namespace App\Policies;

use App\Models\Team;
use App\Models\User;

class TeamPolicy
{
    /**
     * Owner or admin can create teams.
     */
    public function create(User $user): bool
    {
        return $user->isPrivileged();
    }

    /**
     * Owner or admin can rename any team.
     */
    public function rename(User $user, Team $team): bool
    {
        return $user->isPrivileged();
    }

    /**
     * Owner can delete the team.
     */
    public function delete(User $user, Team $team): bool
    {
        return $user->isOwner();
    }

    /**
     * Owner or admin can add a member to the team.
     */
    public function addMember(User $user, Team $team): bool
    {
        return $user->isPrivileged();
    }

    /**
     * Only plain members can be removed: privileged users implicitly belong to every team.
     */
    public function removeMember(User $user, Team $team, User $target): bool
    {
        if ($target->isPrivileged() || $user->id === $target->id) {
            return false;
        }

        return $user->isPrivileged();
    }

    /**
     * Owner or admin can promote a plain member to admin.
     * Cannot promote an already-privileged user.
     */
    public function promote(User $user, Team $team, User $target): bool
    {
        return $user->isPrivileged() && $target->role === 'member';
    }

    /**
     * Only the owner can demote, and the owner cannot be demoted.
     */
    public function demote(User $user, Team $team, User $target): bool
    {
        return $user->isOwner() && ! $target->isOwner();
    }

    /**
     * Everyone can switch to a team they have access to.
     */
    public function switch(User $user, Team $team): bool
    {
        return $user->canAccessTeam($team);
    }
}
