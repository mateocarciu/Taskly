<?php

namespace App\Policies;

use App\Models\Column;
use App\Models\User;

class ColumnPolicy
{
    /**
     * Only owners and admins may open the column settings page.
     */
    public function manageSettings(User $user): bool
    {
        return $user->isPrivileged();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Column $column): bool
    {
        return $user->canAccessTeam($column->team_id);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Column $column): bool
    {
        return $this->canManage($user, $column);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Column $column): bool
    {
        return $this->canManage($user, $column);
    }

    /**
     * Determine whether the user can update the sequence of the model.
     */
    public function updateSequence(User $user, Column $column): bool
    {
        return $this->canManage($user, $column);
    }

    /**
     * Only owners and admins may reshape the board.
     */
    private function canManage(User $user, Column $column): bool
    {
        return $user->isPrivileged() && $user->canAccessTeam($column->team_id);
    }
}
