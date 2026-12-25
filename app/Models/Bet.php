<?php

namespace App\Models;

use App\Domain\Bets\EventDate;
use App\Domain\BetStatus;
use App\Domain\BetType;
use App\Domain\Currency;
use App\Domain\Settlement\CashedOut;
use Database\Factories\BetFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A bet placed at a bookmaker: one stake, one or more selections. Amounts are integers
 * in minor units of the bet's currency; odds and the exchange rate are decimal strings.
 *
 * @property int $id
 * @property int $user_id
 * @property int $bookmaker_id
 * @property int|null $tipster_id
 * @property BetType $type
 * @property Carbon $placed_at
 * @property Carbon $event_at when the bet was decided, which statistics count it on (see App\Domain\Bets\EventDate); internal, not in the API or the CSV
 * @property Carbon|null $imported_event_at for an imported bet: the instant it was imported with (its game date), which its event date falls back on; internal, not in the API or the CSV
 * @property int $stake minor units
 * @property Currency $currency copied from the bookmaker when saved
 * @property string $exchange_rate 1 unit of the bet's currency = this many units of the user's base currency, copied from the bookmaker when saved
 * @property bool $is_free_bet
 * @property string $total_odds product of the selection odds, 4 decimal places
 * @property string|null $probability the user's estimate of the chance the bet wins, a percentage with 2 decimal places ("55.50")
 * @property string|null $bet_value a percentage with 2 decimal places: total odds × probability when there is a probability, else as entered
 * @property BetStatus $status
 * @property Carbon|null $settled_at
 * @property int|null $payout minor units
 * @property bool $payout_is_manual
 * @property int|null $cash_out_amount minor units: what the bookmaker paid when the user cashed the bet out; null while it isn't cashed out
 * @property int|null $profit minor units
 * @property string|null $notes
 * @property string|null $external_ref where an imported bet came from ("sportmarket:<Order Id>"), unique per user (deleted bets included)
 * @property string|null $import_batch the import the bet came from: a ULID shared by the bets of one confirmed import; internal, not in the API or the CSV
 * @property Carbon $created_at
 * @property Carbon|null $deleted_at when the user deleted the bet; it can be restored until it is pruned DAYS_KEPT_DELETED days later
 * @property-read User $user
 * @property-read Bookmaker $bookmaker
 * @property-read Tipster|null $tipster
 * @property-read Collection<int, Selection> $selections
 * @property-read Collection<int, Tag> $tags
 * @property-read Collection<int, PartialCashOut> $partialCashOuts
 */
class Bet extends Model
{
    /** @use HasFactory<BetFactory> */
    use HasFactory;

    use Prunable;

    /**
     * Deleting a bet only marks it deleted: it drops out of every list, total and check
     * on bets until it is restored (Settings → Deleted bets) or deleted for good.
     */
    use SoftDeletes;

    /**
     * How long a deleted bet can be restored before model:prune deletes it for good.
     */
    public const DAYS_KEPT_DELETED = 30;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_free_bet' => false,
        'status' => 'open',
        'payout_is_manual' => false,
    ];

    /**
     * The attributes that are mass assignable. The owner, status and settlement
     * columns are set by the code that creates and settles bets.
     *
     * @var list<string>
     */
    protected $fillable = [
        'bookmaker_id',
        'tipster_id',
        'type',
        'placed_at',
        'stake',
        'currency',
        'exchange_rate',
        'is_free_bet',
        'total_odds',
        'probability',
        'bet_value',
        'notes',
        'external_ref',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => BetType::class,
            'placed_at' => 'datetime',
            'event_at' => 'datetime',
            'imported_event_at' => 'datetime',
            'stake' => 'integer',
            'currency' => Currency::class,
            'exchange_rate' => 'decimal:8',
            'is_free_bet' => 'boolean',
            'total_odds' => 'decimal:4',
            'probability' => 'decimal:2',
            'bet_value' => 'decimal:2',
            'status' => BetStatus::class,
            'settled_at' => 'datetime',
            'payout' => 'integer',
            'payout_is_manual' => 'boolean',
            'profit' => 'integer',
            'cash_out_amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Bookmaker, $this>
     */
    public function bookmaker(): BelongsTo
    {
        return $this->belongsTo(Bookmaker::class);
    }

    /**
     * @return BelongsTo<Tipster, $this>
     */
    public function tipster(): BelongsTo
    {
        return $this->belongsTo(Tipster::class);
    }

    /**
     * The selections (legs) in the order they were entered.
     *
     * @return HasMany<Selection, $this>
     */
    public function selections(): HasMany
    {
        return $this->hasMany(Selection::class)->orderBy('position');
    }

    /**
     * @return BelongsToMany<Tag, $this, OwnedPivot>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->using(OwnedPivot::class);
    }

    /**
     * The parts of the stake the user cashed out while the rest stayed on, oldest first.
     *
     * @return HasMany<PartialCashOut, $this>
     */
    public function partialCashOuts(): HasMany
    {
        return $this->hasMany(PartialCashOut::class)->orderBy('cashed_out_at')->orderBy('id');
    }

    /**
     * What the partial cash outs took out of the bet so far: their stake and amounts.
     */
    public function cashedOut(): CashedOut
    {
        return new CashedOut((int) $this->partialCashOuts->sum('stake'), (int) $this->partialCashOuts->sum('amount'));
    }

    /**
     * The stake still on after partial cash outs, in minor units.
     */
    public function remainingStake(): int
    {
        return $this->cashedOut()->stakeOn($this->stake);
    }

    /**
     * Whether part of the bet can be cashed out: it is open.
     */
    public function canBePartlyCashedOut(): bool
    {
        return ! $this->isSettled();
    }

    public function isSettled(): bool
    {
        return $this->status === BetStatus::Settled;
    }

    /**
     * Whether the user cashed the bet out: it is settled with the cash-out amount as its
     * payout, whatever its selections' results.
     */
    public function isCashedOut(): bool
    {
        return $this->cash_out_amount !== null;
    }

    /**
     * Whether the bet can be cashed out, or its cash-out amount changed: it is open, or
     * already cashed out. A bet its results settled can't be.
     */
    public function canBeCashedOut(): bool
    {
        return ! $this->isSettled() || $this->isCashedOut();
    }

    /**
     * The day a deleted bet is pruned: DAYS_KEPT_DELETED days after it was deleted.
     */
    public function prunedAt(): ?Carbon
    {
        return $this->deleted_at?->copy()->addDays(self::DAYS_KEPT_DELETED);
    }

    /**
     * Bets deleted more than DAYS_KEPT_DELETED days ago, which model:prune deletes for
     * good (selections, selection teams and tag links go with them by cascading keys).
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::onlyTrashed()->where('deleted_at', '<=', now()->subDays(self::DAYS_KEPT_DELETED));
    }

    /**
     * Set the event date (without saving) from the placed date, the saved selections'
     * start times, the date an imported bet was imported with, and the settlement date of
     * a cashed-out bet. Call it after changing any of them.
     */
    public function syncEventAt(): static
    {
        $startTimes = $this->load('selections')->selections
            ->map(fn (Selection $selection): ?Carbon => $selection->event_starts_at)
            ->all();
        $cashedOutAt = $this->isCashedOut() ? $this->settled_at : null;

        $this->event_at = Carbon::instance(EventDate::forBet($this->placed_at, array_values($startTimes), $this->imported_event_at, $cashedOutAt));

        return $this;
    }
}
