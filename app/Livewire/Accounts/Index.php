<?php

namespace App\Livewire\Accounts;

use App\Domain\AccountType;
use App\Domain\Currency;
use App\Domain\Decimal;
use App\Domain\ExchangeRate;
use App\Livewire\Concerns\RechecksInvalidFields;
use App\Models\Bookmaker;
use App\Models\User;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The user's accounts: bookmakers, wallets and virtual accounts (see "Account types" under
 * "Bankroll" in docs/spec.md), with their currency, rate, whether the rate updates
 * automatically and whether they count in the total balance. The model is still called
 * Bookmaker.
 */
#[Title('Accounts')]
class Index extends Component
{
    use RechecksInvalidFields;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $type = '';

    public string $name = '';

    public string $currency = '';

    public string $exchange_rate = '';

    public bool $rate_updates_automatically = true;

    /** The edited account's rate as the form opened with it. */
    public string $openedRate = '';

    public bool $counts_in_total = true;

    /** Whether the edited account must stay a bookmaker (shown read-only; save() checks again). */
    public bool $typeLocked = false;

    /** Whether the edited account's currency is fixed (shown read-only; save() checks again). */
    public bool $currencyLocked = false;

    /** Whether to offer "Record your first bet": just after a user's first bookmaker is saved (8.8). */
    public bool $offerFirstBet = false;

    /**
     * The setup card's "Add a bookmaker" (`?new=bookmaker`) opens the form straight away.
     */
    public function mount(): void
    {
        if (request()->query('new') === AccountType::Bookmaker->value) {
            $this->create();
        }
    }

    /**
     * Open an empty form for a new account, a bookmaker unless the user picks another type.
     */
    public function create(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->type = AccountType::Bookmaker->value;
        $this->name = '';
        $this->currency = $this->user()->base_currency->value;
        $this->exchange_rate = ExchangeRate::SAME_CURRENCY;
        $this->rate_updates_automatically = true;
        $this->counts_in_total = AccountType::Bookmaker->countsInTotalByDefault();
        $this->typeLocked = false;
        $this->currencyLocked = false;
        $this->showForm = true;
    }

    /**
     * Open the form for one of the user's accounts.
     */
    public function edit(int $id): void
    {
        $account = $this->findAccount($id);

        $this->resetValidation();
        $this->editingId = $account->id;
        $this->type = $account->type->value;
        $this->name = $account->name;
        $this->currency = $account->currency->value;
        $this->exchange_rate = $account->formattedExchangeRate();
        $this->openedRate = $this->exchange_rate;
        $this->rate_updates_automatically = $account->rate_updates_automatically;
        $this->counts_in_total = $account->counts_in_total;
        $this->typeLocked = ! $account->canChangeType();
        $this->currencyLocked = ! $account->canChangeCurrency();
        $this->showForm = true;
    }

    /**
     * A new account's "Counts in total balance" follows its type until the user changes
     * it; an existing account keeps what the user chose.
     */
    public function updatedType(): void
    {
        $type = AccountType::tryFrom($this->type);

        if ($this->editingId === null && $type !== null) {
            $this->counts_in_total = $type->countsInTotalByDefault();
        }
    }

    /**
     * An account in the base currency always has a rate of 1; switching currency clears
     * a rate that was meant for another currency.
     */
    public function updatedCurrency(): void
    {
        $this->exchange_rate = $this->isBaseCurrency() ? ExchangeRate::SAME_CURRENCY : '';
        // The rate is replaced, so an error about the old one no longer applies.
        $this->resetValidation('exchange_rate');
    }

    /**
     * Create the account, or update the one being edited.
     */
    public function save(): void
    {
        $editing = $this->editingId === null ? null : $this->findAccount($this->editingId);

        $this->normalizeField('name');
        $this->normalizeField('exchange_rate');

        if ($this->isBaseCurrency()) {
            $this->exchange_rate = ExchangeRate::SAME_CURRENCY;
        }

        $validated = $this->validate();

        if ($editing === null) {
            // Bets are only placed at bookmakers, so a first bookmaker means no bets yet.
            $this->offerFirstBet = $validated['type'] === AccountType::Bookmaker->value && $this->user()->bookmakers()->holdingBets()->doesntExist();
            $this->user()->bookmakers()->create($validated);
        } else {
            // An untouched rate isn't written back: the daily update may have replaced it
            // while the form was open.
            if ($validated['exchange_rate'] === $this->openedRate && $validated['currency'] === $editing->currency->value) {
                unset($validated['exchange_rate']);
            }

            $editing->update($validated);
        }

        $this->showForm = false;
        $this->editingId = null;
    }

    /**
     * Hide an account from the bet form and from new transactions and transfers; its
     * bets and history stay.
     */
    public function deactivate(int $id): void
    {
        $this->findAccount($id)->update(['is_active' => false]);
    }

    public function reactivate(int $id): void
    {
        $this->findAccount($id)->update(['is_active' => true]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        $editing = $this->editingId === null ? null : $this->findAccount($this->editingId);

        return [
            'type' => [
                'required',
                Rule::enum(AccountType::class),
                function (string $attribute, mixed $value, Closure $fail) use ($editing): void {
                    if ($editing !== null && $value !== $editing->type->value && ! $editing->canChangeType()) {
                        $fail('It stays a bookmaker while it has bets.');
                    }
                },
            ],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('bookmakers', 'name')
                    ->where('user_id', $this->user()->id)
                    ->ignore($this->editingId),
            ],
            'currency' => [
                'required',
                Rule::enum(Currency::class),
                function (string $attribute, mixed $value, Closure $fail) use ($editing): void {
                    if ($editing !== null && $value !== $editing->currency->value && ! $editing->canChangeCurrency()) {
                        $fail('The currency can’t be changed once the account has bets, transactions or transfers.');
                    }
                },
            ],
            'exchange_rate' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! ExchangeRate::isValid($value)) {
                        $fail('Enter the rate as a number above 0, like 7.46 (up to 8 decimals).');
                    }
                },
            ],
            'rate_updates_automatically' => ['boolean'],
            'counts_in_total' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'type.required' => 'Choose the type of account.',
            'name.unique' => 'You already have an account with this name.',
            'name.required' => 'Enter the name.',
            'exchange_rate.required' => 'Enter the exchange rate.',
        ];
    }

    protected function normalizeField(string $name): void
    {
        if ($name === 'name') {
            $this->name = trim($this->name);
        } elseif ($name === 'exchange_rate') {
            $this->exchange_rate = Decimal::fromInput($this->exchange_rate);
        }
    }

    public function render(): View
    {
        $user = $this->user();
        $accounts = $user->bookmakers()->orderByDesc('is_active')->orderBy('name')->get();

        return view('livewire.accounts.index', [
            'groups' => AccountType::group($accounts, fn (Bookmaker $account): AccountType => $account->type),
            'baseCurrency' => $user->base_currency,
            'types' => AccountType::cases(),
            'currencies' => Currency::cases(),
            'currencyLabel' => Currency::tryFrom($this->currency)?->label() ?? $this->currency,
        ]);
    }

    /**
     * One of the current user's accounts; another user's is "not found".
     */
    private function findAccount(int $id): Bookmaker
    {
        $account = $this->user()->bookmakers()->findOrFail($id);

        $this->authorize('update', $account);

        return $account;
    }

    private function isBaseCurrency(): bool
    {
        return $this->currency === $this->user()->base_currency->value;
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
