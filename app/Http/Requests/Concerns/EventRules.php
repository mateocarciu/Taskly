<?php

namespace App\Http\Requests\Concerns;

use App\Rules\UsersBelongToTeam;

trait EventRules
{
    /**
     * Attendees must belong to the given team, with the same membership rule as the
     * user picker (owners and admins belong to every team).
     *
     * @return array<string, array<mixed>>
     */
    protected function eventRules(int $teamId): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'timezone' => ['sometimes', 'string', 'max:50'],
            'has_video' => ['sometimes', 'boolean'],
            'attendee_ids' => ['sometimes', 'array', new UsersBelongToTeam($teamId, 'All attendees must belong to the team.')],
            'attendee_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ];
    }
}
