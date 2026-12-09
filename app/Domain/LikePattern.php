<?php

namespace App\Domain;

/**
 * Text searches ("contains, ignoring case") that behave the same on SQLite and Postgres:
 * `LOWER(column) LIKE ? ESCAPE '!'` with the pattern from here (no `ILIKE`). SQLite's
 * `LOWER` only folds ASCII letters. The escape character is `!`, not a backslash: PDO's
 * Postgres driver reads `'\'` as an escaped quote and loses the placeholders after it.
 */
final class LikePattern
{
    public const ESCAPE = '!';

    /**
     * The pattern for values that contain the term, ignoring case. `%`, `_` and `!` in
     * the term match themselves.
     */
    public static function contains(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
    }
}
