<?php

namespace App\Livewire\Bets;

use App\Domain\Amount;
use App\Domain\Odds;
use App\Models\Bet;
use Illuminate\Support\Str;
use Livewire\Wireable;

/**
 * What the user's last change did, as the banner after it says it ("What happened ·
 * Undo"), and how to undo it: restore the bets it deleted, delete the bet it saved, or
 * delete the bets of an import. The ids are only ever looked up through the user's own
 * bets (see OffersUndo), and a component keeps this in a locked property, so the browser
 * can't change what Undo does.
 */
final readonly class Feedback implements Wireable
{
    public const RESTORE = 'restore';

    public const DELETE = 'delete';

    public const DELETE_IMPORT = 'delete-import';

    private const SESSION_KEY = 'feedback';

    /**
     * @param  self::RESTORE|self::DELETE|self::DELETE_IMPORT|null  $undo  what Undo does, if anything
     * @param  list<int>  $betIds  the bets Undo restores or deletes
     * @param  int  $count  how many bets the import has, for the confirmation before Undo
     */
    private function __construct(
        public string $message,
        public ?string $note = null,
        public ?string $viewUrl = null,
        public ?string $undo = null,
        public array $betIds = [],
        public ?string $importBatch = null,
        public int $count = 0,
    ) {}

    /**
     * A change that can't be undone from the banner ("Tag Racing added to 3 bets.").
     */
    public static function plain(string $message): self
    {
        return new self($message);
    }

    /**
     * Bets were just deleted; Undo restores them.
     *
     * @param  list<int>  $betIds
     */
    public static function deleted(array $betIds): self
    {
        $count = count($betIds);

        if ($count === 0) {
            return new self('Nothing was deleted.');
        }

        return new self(
            message: $count === 1 ? 'Bet deleted.' : self::betCount($count).' deleted.',
            note: ($count === 1 ? 'It stays' : 'They stay').' in Settings → Deleted bets for '.Bet::DAYS_KEPT_DELETED.' days.',
            undo: self::RESTORE,
            betIds: $betIds,
        );
    }

    /**
     * Deleted bets were just brought back.
     */
    public static function restored(int $count): self
    {
        return new self(match ($count) {
            0 => 'Nothing was restored.',
            1 => 'Bet restored.',
            default => self::betCount($count).' restored.',
        });
    }

    /**
     * A bet was just saved ("Saved Arsenal @ 1.95 · €10.00"); View opens it and Undo
     * deletes it.
     */
    public static function saved(Bet $bet): self
    {
        $selections = $bet->selections;
        $what = $selections->count() === 1 ? $selections->first()?->pick : $selections->count().'-fold accumulator';

        return new self(
            message: "Saved {$what} @ ".Odds::format($bet->total_odds).' · '.Amount::of($bet->stake, $bet->currency)->text,
            viewUrl: route('bets.show', $bet),
            undo: self::DELETE,
            betIds: [$bet->id],
        );
    }

    /**
     * An import was just confirmed; Undo deletes its bets, after the bulk-delete
     * confirmation. The note says how to import the file again, for imports that skip
     * what was imported before.
     */
    public static function imported(string $batch, int $count, ?string $note = null): self
    {
        return new self(
            message: 'Imported '.self::betCount($count).'.',
            note: $note,
            undo: self::DELETE_IMPORT,
            importBatch: $batch,
            count: $count,
        );
    }

    /**
     * "1 bet", "12 bets".
     */
    public static function betCount(int $count): string
    {
        return $count.' '.Str::plural('bet', $count);
    }

    /**
     * Show the banner on the page the user is sent to next (see OffersUndo).
     */
    public function flash(): void
    {
        session()->flash(self::SESSION_KEY, $this->toLivewire());
    }

    /**
     * The banner flashed by the previous request, if any.
     */
    public static function fromSession(): ?self
    {
        $value = session(self::SESSION_KEY);

        return is_array($value) ? self::fromLivewire($value) : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toLivewire(): array
    {
        return get_object_vars($this);
    }

    /**
     * @param  array{message: string, note: ?string, viewUrl: ?string, undo: self::RESTORE|self::DELETE|self::DELETE_IMPORT|null, betIds: list<int>, importBatch: ?string, count: int}  $value
     */
    public static function fromLivewire($value): self
    {
        return new self(...$value);
    }
}
