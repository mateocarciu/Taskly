<?php

namespace App\Support;

/**
 * Patterns for a literal "contains" LIKE match: % and _ typed by the user are escaped
 * with "!", which the query must declare (`like ? escape '!'`).
 */
final class LikePattern
{
    public static function contains(string $search): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
    }
}
