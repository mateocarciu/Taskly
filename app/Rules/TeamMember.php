<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Ensure a single user id belongs to the given team
 * (privileged users implicitly belong to every team, see User::scopeInTeam).
 */
class TeamMember implements ValidationRule
{
    public function __construct(private readonly ?int $teamId) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null && ! User::inTeam($this->teamId)->whereKey($value)->exists()) {
            $fail('The selected user is not part of this team.');
        }
    }
}
