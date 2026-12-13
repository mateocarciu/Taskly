<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Ensure every user id in an array belongs to the given team
 * (privileged users implicitly belong to every team, see User::scopeInTeam).
 */
class UsersBelongToTeam implements ValidationRule
{
    public function __construct(
        private readonly ?int $teamId,
        private readonly string $message = 'All selected members must belong to the channel team.',
    ) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->teamId === null || ! is_array($value) || $value === []) {
            return;
        }

        foreach ($value as $id) {
            // Malformed entries are reported by the per-item rules.
            if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
                return;
            }
        }

        $ids = array_values(array_unique(array_map(intval(...), $value)));

        $validCount = User::inTeam($this->teamId)->whereIn('id', $ids)->count();

        if ($validCount !== count($ids)) {
            $fail($this->message);
        }
    }
}
