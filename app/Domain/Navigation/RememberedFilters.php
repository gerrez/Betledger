<?php

namespace App\Domain\Navigation;

use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * The state a page (the bets list, Statistics, Charts) was last left in, as its URL parameters,
 * so that opening the page without parameters (from the menu, say) shows it that way
 * again. Kept in the session, so per device and until logout, and under the user's id,
 * so one user's state never reaches another.
 */
final class RememberedFilters
{
    public const BETS = 'bets';

    public const STATISTICS = 'statistics';

    public const CHARTS = 'charts';

    private const KEY = 'remembered_filters';

    /**
     * The URL parameter that holds the id of an import (`bets.import_batch`).
     */
    private const IMPORT_PARAMETER = 'batch';

    private const NONE = 'none';

    /**
     * The longest value kept, in characters: a pick (`selections.pick`), the longest filter.
     * A longer one can only come from an edited URL and is not remembered.
     */
    private const MAX_VALUE_LENGTH = 255;

    public function __construct(private readonly Session $session) {}

    /**
     * Remember the page's state; a page in its default state (no parameters) is forgotten.
     *
     * @param  array<string, string>  $query
     */
    public function remember(User $user, string $page, array $query): void
    {
        $query = array_filter($query, fn (string $value): bool => mb_strlen($value) <= self::MAX_VALUE_LENGTH);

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

        return array_filter($remembered, fn (mixed $value, mixed $parameter): bool => is_string($parameter) && is_string($value) && $this->stillExists($user, $parameter, $value), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Whether a remembered parameter still points at something the user has: an entry
     * filter at one of their entries (or "none"; for bookmakers, an account that holds bets),
     * an import filter at one of their imports.
     */
    private function stillExists(User $user, string $parameter, string $value): bool
    {
        if ($parameter === self::IMPORT_PARAMETER) {
            return $user->bets()->where('import_batch', $value)->exists();
        }

        $entries = match ($parameter) {
            'bookmaker' => $user->bookmakers()->holdingBets(),
            'sport' => $user->sports(),
            'competition' => $user->competitions(),
            'team' => $user->teams(),
            'market' => $user->markets(),
            'tipster' => $user->tipsters(),
            'tag' => $user->tags(),
            default => null,
        };

        return $entries === null || $value === self::NONE || (ctype_digit($value) && $entries->whereKey((int) $value)->exists());
    }

    private function key(User $user, string $page): string
    {
        return self::KEY.'.'.$user->id.'.'.$page;
    }
}
