<?php

namespace App\Models;

use Database\Factories\PartialCashOutFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Part of an open bet the user cashed out: the bookmaker paid `amount` for `stake` of the
 * bet's stake, and the rest stayed on. Amounts are minor units of the bet's currency.
 *
 * @property int $id
 * @property int $user_id the bet's owner
 * @property int $bet_id
 * @property int $amount minor units, 0 or more: what the bookmaker paid
 * @property int $stake minor units, above zero: the part of the stake cashed out
 * @property Carbon $cashed_out_at
 * @property-read Bet $bet
 */
class PartialCashOut extends Model
{
    /** @use HasFactory<PartialCashOutFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable. The owner and the bet are set through
     * the bet's relation.
     *
     * @var list<string>
     */
    protected $fillable = [
        'amount',
        'stake',
        'cashed_out_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (PartialCashOut $partialCashOut): void {
            $partialCashOut->user_id ??= $partialCashOut->bet->user_id;
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'stake' => 'integer',
            'cashed_out_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Bet, $this>
     */
    public function bet(): BelongsTo
    {
        return $this->belongsTo(Bet::class);
    }
}
