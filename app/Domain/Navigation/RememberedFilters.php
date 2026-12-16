<?php

namespace App\Domain\Navigation;

use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * The state a page (the bets list, Statistics) was last left in, as its URL parameters,
 * so that opening the page without parameters (from the menu, say) shows it that way
 * again. Kept in the session, so per device and until logout, and under the user's id,
 * so one user's state never reaches another.
 */
final class RememberedFilters
{
    public const BETS = 'bets';

    public const STATISTICS = 'statistics';

    private const KEY = 'remembered_filters';

    /**
     * The URL parameters that hold the id of one of the user's list entries, or "none".
     */
    private const ENTRY_PARAMETERS = ['bookmaker', 'sport', 'competition', 'team', 'market', 'tipster', 'tag'];

    /**
     * The URL parameter that holds the id of an import (`bets.import_batch`).
     */
    private const IMPORT_PARAMETER = 'batch';

    private const NONE = 'none';

    public function __construct(private readonly Session $session) {}

    /**
     * Remember the page's state; a page in its default state (no parameters) is forgotten.
     *
     * @param  array<string, string>  $query
     */
    public function remember(User $user, string $page, array $query): void
    {
        if ($query === []) {
            $this->session->forget($this->key($user, $page));

            return;
        }

        $this->session->put($this->key($user, $page), $query);
    }

    /**
     * The page's remembered state, without the list entries and imports that no longer
     * exist (or were never the user's); empty if nothing is remembered.
     *
     * @return array<string, string>
     */
    public function recall(User $user, string $page): array
    {
        $remembered = $this->session->get($this->key($user, $page));

        if (! is_array($remembered)) {
            return [];
        }

        $query = array_filter($remembered, fn (mixed $value, mixed $parameter): bool => is_string($parameter) && is_string($value), ARRAY_FILTER_USE_BOTH);

        return array_filter($query, fn (string $value, string $parameter): bool => $this->stillExists($user, $parameter, $value), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Whether a remembered parameter still points at something the user has: an entry
     * filter at one of their entries (or "none"), an import filter at one of their imports.
     */
    private function stillExists(User $user, string $parameter, string $value): bool
    {
        if ($parameter === self::IMPORT_PARAMETER) {
            return $user->bets()->where('import_batch', $value)->exists();
        }

        if (! in_array($parameter, self::ENTRY_PARAMETERS, true)) {
            return true;
        }

        if ($value === self::NONE) {
            return true;
        }

        $entries = match ($parameter) {
            'bookmaker' => $user->bookmakers(),
            'sport' => $user->sports(),
            'competition' => $user->competitions(),
            'team' => $user->teams(),
            'market' => $user->markets(),
            'tipster' => $user->tipsters(),
            default => $user->tags(),
        };

        return ctype_digit($value) && $entries->whereKey((int) $value)->exists();
    }

    private function key(User $user, string $page): string
    {
        return self::KEY.'.'.$user->id.'.'.$page;
    }
}
