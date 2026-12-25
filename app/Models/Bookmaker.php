<?php

namespace App\Models;

use App\Domain\AccountType;
use App\Domain\Currency;
use App\Domain\Decimal;
use Database\Factories\BookmakerFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One of the user's accounts: a bookmaker, a wallet or a virtual account (`$type`). The
 * table and class keep the name "bookmaker" because the bet form, the API and the CSV
 * export say bookmaker, and only bookmaker accounts hold bets (see "Bankroll" in
 * docs/spec.md).
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property AccountType $type
 * @property Currency $currency
 * @property string $exchange_rate 1 unit of the currency = this many units of the user's base currency
 * @property bool $rate_updates_automatically whether the daily ECB rates set the rate (4.7)
 * @property Carbon|null $rate_updated_on the date of the ECB rates the rate comes from; null for a typed rate
 * @property bool $is_active
 * @property bool $counts_in_total whether its balance is part of the total balance
 */
class Bookmaker extends Model
{
    /** @use HasFactory<BookmakerFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'type',
        'currency',
        'exchange_rate',
        'rate_updates_automatically',
        'rate_updated_on',
        'is_active',
        'counts_in_total',
    ];

    /**
     * A new account is a bookmaker that counts in the total balance, as in the database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => AccountType::Bookmaker->value,
        'counts_in_total' => true,
        'rate_updates_automatically' => true,
    ];

    /**
     * A rate or currency changed on the model is no longer the one the last automatic
     * update set, so its date goes. Query builder updates skip this and set the date
     * themselves.
     */
    protected static function booted(): void
    {
        static::updating(function (Bookmaker $account): void {
            if ($account->isDirty(['currency', 'exchange_rate']) && ! $account->isDirty('rate_updated_on')) {
                $account->rate_updated_on = null;
            }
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
            'type' => AccountType::class,
            'currency' => Currency::class,
            'exchange_rate' => 'decimal:8',
            'rate_updates_automatically' => 'boolean',
            'rate_updated_on' => 'date',
            'is_active' => 'boolean',
            'counts_in_total' => 'boolean',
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
     * The rate without the column's trailing zeros: "0.13410000" → "0.1341".
     */
    public function formattedExchangeRate(): string
    {
        return Decimal::normalize($this->exchange_rate);
    }

    /**
     * @return HasMany<Bet, $this>
     */
    public function bets(): HasMany
    {
        return $this->hasMany(Bet::class);
    }

    /**
     * @return HasMany<BankrollTransaction, $this>
     */
    public function bankrollTransactions(): HasMany
    {
        return $this->hasMany(BankrollTransaction::class);
    }

    /**
     * Transfers that took money out of this account.
     *
     * @return HasMany<BankrollTransfer, $this>
     */
    public function transfersOut(): HasMany
    {
        return $this->hasMany(BankrollTransfer::class, 'from_bookmaker_id');
    }

    /**
     * Transfers that put money into this account.
     *
     * @return HasMany<BankrollTransfer, $this>
     */
    public function transfersIn(): HasMany
    {
        return $this->hasMany(BankrollTransfer::class, 'to_bookmaker_id');
    }

    /**
     * Only the accounts that can hold bets: bookmakers, not wallets or virtual accounts.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function holdingBets(Builder $query): void
    {
        $query->where('type', AccountType::Bookmaker->value);
    }

    /**
     * Only active accounts: the ones offered for new bets, transactions and transfers.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * The name and currency, as account choices show them: "Bet365 (GBP)".
     */
    public function nameWithCurrency(): string
    {
        return "{$this->name} ({$this->currency->value})";
    }

    /**
     * The currency can only change while the account has no bets, transactions or
     * transfers: all are amounts in the account's currency, and its balance adds them up.
     * Deleted bets count too, since restoring one brings its amounts back.
     */
    public function canChangeCurrency(): bool
    {
        return $this->bets()->withTrashed()->doesntExist()
            && $this->bankrollTransactions()->doesntExist()
            && $this->transfersOut()->doesntExist()
            && $this->transfersIn()->doesntExist();
    }

    /**
     * Whether the account can become another type: a bookmaker with bets (deleted ones
     * included) stays a bookmaker, since only bookmakers hold bets.
     */
    public function canChangeType(): bool
    {
        return $this->bets()->withTrashed()->doesntExist();
    }
}
