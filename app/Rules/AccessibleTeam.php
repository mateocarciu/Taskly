<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Ensure the user can access the given team id
 * (privileged users access every team, see User::canAccessTeam).
 */
class AccessibleTeam implements ValidationRule
{
    public function __construct(private readonly ?User $user) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            return;
        }

        if (! $this->user?->canAccessTeam((int) $value)) {
            $fail('You do not have access to the selected team.');
        }
    }
}
