<?php

namespace App\Models;

use App\Domain\Currency;
use Database\Factories\BankrollTransferFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money the user moved from one of their accounts to another: one entry that takes
 * `amount_out` out of the first and puts `amount_in` into the second, each in minor units
 * of its account's currency. The two amounts are equal when the currencies are. Made and
 * changed through App\Domain\Bankroll\RecordTransfer.
 *
 * @property int $id
 * @property int $user_id
 * @property int $from_bookmaker_id
 * @property int $to_bookmaker_id
 * @property int $amount_out minor units of `currency_out`, above zero
 * @property Currency $currency_out copied from the account it came from
 * @property int $amount_in minor units of `currency_in`, above zero
 * @property Currency $currency_in copied from the account it went to
 * @property Carbon $occurred_on a calendar date, no time
 * @property string|null $note
 * @property-read User $user
 * @property-read Bookmaker $fromBookmaker
 * @property-read Bookmaker $toBookmaker
 */
class BankrollTransfer extends Model
{
    /** @use HasFactory<BankrollTransferFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable. The owner is set through the user's
     * relation.
     *
     * @var list<string>
     */
    protected $fillable = [
        'from_bookmaker_id',
        'to_bookmaker_id',
        'amount_out',
        'currency_out',
        'amount_in',
        'currency_in',
        'occurred_on',
        'note',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_out' => 'integer',
            'currency_out' => Currency::class,
            'amount_in' => 'integer',
            'currency_in' => Currency::class,
            'occurred_on' => 'date',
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
     * The account the money came from.
     *
     * @return BelongsTo<Bookmaker, $this>
     */
    public function fromBookmaker(): BelongsTo
    {
        return $this->belongsTo(Bookmaker::class, 'from_bookmaker_id');
    }

    /**
     * The account the money went to.
     *
     * @return BelongsTo<Bookmaker, $this>
     */
    public function toBookmaker(): BelongsTo
    {
        return $this->belongsTo(Bookmaker::class, 'to_bookmaker_id');
    }
}
