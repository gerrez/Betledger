<?php

namespace App\Livewire\Bets;

use App\Domain\AccountType;
use App\Domain\Amount;
use App\Domain\Bets\BetData;
use App\Domain\Bets\SelectionData;
use App\Domain\BetValue;
use App\Domain\DateFormat;
use App\Domain\Decimal;
use App\Domain\ExchangeRate;
use App\Domain\ListName;
use App\Domain\Money;
use App\Domain\Odds;
use App\Domain\Settlement\CashedOut;
use App\Domain\Settlement\Leg;
use App\Domain\Settlement\SelectionResult;
use App\Domain\Settlement\SettlementCalculator;
use App\Domain\Setup\SetupStep;
use App\Domain\TimeOfDay;
use App\Livewire\Concerns\OffersUndo;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\Selection;
use App\Models\Sport;
use App\Models\Tag;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Json;
use Livewire\Component;

/**
 * The bet form shared by New bet and Edit bet: singles and accumulators. Sport,
 * competition, teams, market, tipster and tags are typed as names; new names are added
 * to the user's lists when the bet is saved.
 */
abstract class BetForm extends Component
{
    use OffersUndo;

    /** The most selections an accumulator may have. */
    public const MAX_SELECTIONS = 20;

    /** The most competitions or teams `suggest()` returns. */
    public const MAX_SUGGESTIONS = 20;

    /** The format of the 24-hour time fields. */
    protected const TIME = 'H:i';

    public string $bookmaker_id = '';

    public string $stake = '';

    public string $exchange_rate = '';

    public bool $is_free_bet = false;

    public string $tipster = '';

    /** @var list<string> */
    public array $tags = [];

    /** A tag being typed, added to `tags` with Enter or "Add". */
    public string $tag_name = '';

    public string $notes = '';

    /** The chance the bet wins as a percentage ("55.5"), or empty. */
    public string $probability = '';

    /** The bet value as a percentage, entered while there is no probability (else it is calculated), or empty. */
    public string $bet_value = '';

    /** Whether the bet's own details (tipster, rate, probability, value, tags, notes) are shown. */
    public bool $showDetails = false;

    /**
     * The bet's selections: a single has one, an accumulator two or more. `id` is the
     * saved selection being edited (null for a new one). `team_name` is a team being
     * typed, added to `teams` with Enter or "Add". `result` is a SelectionResult value,
     * or empty while pending. `show_details` shows the selection's own details
     * (competition, market, closing odds). `editing_event` shows the event name as a
     * field even while it is the one made from the teams.
     *
     * @var list<array{id: int|null, sport: string, competition: string, market: string, teams: list<string>, team_name: string, event_name: string, event_starts_date: string, event_starts_time: string, pick: string, odds: string, closing_odds: string, result: string, show_details: bool, editing_event: bool}>
     */
    public array $selections = [];

    /**
     * The bet being edited, or null for a new bet.
     */
    abstract protected function editedBet(): ?Bet;

    /**
     * Where the close button goes: Home for a new bet, the bet for an edit.
     */
    protected function closeUrl(): string
    {
        return route('dashboard');
    }

    /**
     * When the bet was placed, as a UTC instant. Called once the form has validated.
     */
    abstract protected function placedAt(): CarbonInterface;

    /**
     * A new bookmaker brings its own currency and rate.
     */
    public function updatedBookmakerId(): void
    {
        $this->exchange_rate = $this->availableBookmakers()->firstWhere('id', (int) $this->bookmaker_id)?->formattedExchangeRate() ?? '';
    }

    /**
     * Make the bet a single: only the first selection is kept.
     */
    public function useSingle(): void
    {
        $this->selections = [$this->selections[0] ?? $this->emptySelection('')];
    }

    /**
     * Make the bet an accumulator: a single gets a second selection.
     */
    public function useAccumulator(): void
    {
        if (count($this->selections) < 2) {
            $this->addSelection();
        }
    }

    /**
     * Add an empty selection in the sport of the last one.
     */
    public function addSelection(): void
    {
        if (count($this->selections) >= self::MAX_SELECTIONS) {
            return;
        }

        $this->selections[] = $this->emptySelection($this->selections[count($this->selections) - 1]['sport'] ?? '');
    }

    /**
     * Remove a selection from an accumulator, which keeps at least two; switch to Single
     * to go down to one.
     */
    public function removeSelection(int $index): void
    {
        if (! isset($this->selections[$index]) || count($this->selections) <= 2) {
            return;
        }

        unset($this->selections[$index]);
        $this->selections = array_values($this->selections);
    }

    /**
     * Show a selection's start fields, starting at today in the user's time zone, with
     * the time still to be typed.
     */
    public function addStartTime(int $index): void
    {
        if (! isset($this->selections[$index])) {
            return;
        }

        if ($this->selections[$index]['event_starts_date'] === '') {
            $this->selections[$index]['event_starts_date'] = $this->dateFormat()->format($this->user()->localTime()->today());
        }

        $this->js("document.getElementById('starts-time-{$index}')?.focus()");
    }

    /**
     * Show the event name made from the teams as a field, to change it.
     */
    public function editEventName(int $index): void
    {
        if (isset($this->selections[$index])) {
            $this->selections[$index]['editing_event'] = true;
        }
    }

    public function toggleSelectionDetails(int $index): void
    {
        if (isset($this->selections[$index])) {
            $this->selections[$index]['show_details'] = ! $this->selections[$index]['show_details'];
        }
    }

    /**
     * Give a selection a result, applied to the bet when the form is saved.
     */
    public function setSelectionResult(int $index, string $result): void
    {
        abort_if(SelectionResult::tryFrom($result) === null, 422);

        if (isset($this->selections[$index])) {
            $this->selections[$index]['result'] = $result;
        }
    }

    /**
     * Make a selection pending again when the form is saved.
     */
    public function clearSelectionResult(int $index): void
    {
        if (isset($this->selections[$index])) {
            $this->selections[$index]['result'] = '';
        }
    }

    public function addTeam(int $index): void
    {
        if (! isset($this->selections[$index])) {
            return;
        }

        $name = trim($this->selections[$index]['team_name']);
        $teams = $this->selections[$index]['teams'];
        $this->resetValidation("selections.{$index}.teams");

        if (! ListName::isValid($name)) {
            $this->addError("selections.{$index}.teams", ListName::MESSAGE);

            return;
        }

        if ($name !== '' && ! in_array(mb_strtolower($name), array_map(mb_strtolower(...), $teams), true)) {
            $sport = $this->savedSport($this->selections[$index]['sport']);
            $this->changeTeams($index, [...$teams, $this->spelledAsSaved($name, $sport === null ? [] : $this->namesInSport('teams', $sport->id))]);
        }

        $this->selections[$index]['team_name'] = '';
    }

    public function removeTeam(int $index, int $teamIndex): void
    {
        if (! isset($this->selections[$index])) {
            return;
        }

        $teams = $this->selections[$index]['teams'];
        unset($teams[$teamIndex]);

        $this->changeTeams($index, array_values($teams));
    }

    public function addTag(): void
    {
        $name = trim($this->tag_name);
        $this->resetValidation('tags');

        if (! ListName::isValid($name)) {
            $this->addError('tags', ListName::MESSAGE);

            return;
        }

        if ($name !== '' && ! in_array(mb_strtolower($name), array_map(mb_strtolower(...), $this->tags), true)) {
            $this->tags[] = $this->spelledAsSaved($name, $this->user()->tags()->pluck('name')->all());
        }

        $this->tag_name = '';
    }

    public function removeTag(int $tagIndex): void
    {
        unset($this->tags[$tagIndex]);
        $this->tags = array_values($this->tags);
    }

    /**
     * The user's competitions or teams in a sport whose names contain the search, best
     * match first, for the bet form's combobox (fetched while typing, not rendered).
     *
     * @return list<string>
     */
    #[Json]
    public function suggest(string $list, string $sport, string $search): array
    {
        $savedSport = $this->savedSport($sport);

        if ($savedSport === null || ! in_array($list, ['competitions', 'teams'], true)) {
            return [];
        }

        return ListName::matching($this->namesInSport($list, $savedSport->id), $search, self::MAX_SUGGESTIONS);
    }

    public function render(): View
    {
        $user = $this->user();
        $bookmaker = $this->availableBookmakers()->firstWhere('id', (int) $this->bookmaker_id);
        $totalOdds = $this->totalOdds();

        return view('livewire.bets.bet-form', [
            'bet' => $this->editedBet(),
            'closeUrl' => $this->closeUrl(),
            'bookmakers' => $this->availableBookmakers(),
            // Without an active bookmaker the form sends the user to the first setup step, or to
            // Accounts once it is done (also when every bookmaker they have is inactive).
            'setupStep' => match (true) {
                $this->availableBookmakers()->isNotEmpty() => null,
                $user->preferences_confirmed_at === null => SetupStep::Preferences,
                default => SetupStep::Bookmaker,
            },
            'bookmaker' => $bookmaker,
            'baseCurrency' => $user->base_currency,
            'dateFormat' => $user->date_format,
            'isBaseCurrency' => $bookmaker?->currency === $user->base_currency,
            'stakeInBaseCurrency' => $this->stakeInBaseCurrency($bookmaker),
            'isAccumulator' => count($this->selections) > 1,
            'canAddSelection' => count($this->selections) < self::MAX_SELECTIONS,
            'totalOdds' => $totalOdds === null ? null : Odds::format($totalOdds),
            'hasProbability' => trim($this->probability) !== '',
            'calculatedBetValue' => $this->calculatedBetValue(),
            'preview' => $this->preview(),
            'derivedEventNames' => array_map(fn (array $selection): ?string => $this->derivedEventName($selection), $this->selections),
            'showsStart' => array_map(fn (array $selection): bool => $selection['event_starts_date'] !== '' || $selection['event_starts_time'] !== '', $this->selections),
            'resultButtons' => array_map(fn (array $selection): array => BetDetail::resultButtons(SelectionResult::tryFrom($selection['result'])), $this->selections),
            'settlement' => $this->savedSettlement(),
            'suggestions' => [
                'sports' => $user->sports()->orderBy('name')->pluck('name'),
                'markets' => $user->markets()->orderBy('name')->pluck('name'),
                'tipsters' => $user->tipsters()->orderBy('name')->pluck('name'),
                'tags' => $user->tags()->orderBy('name')->pluck('name'),
            ],
        ])->layoutData([
            // A task screen with its own × close and save bar: no tab bar on phones (8.3).
            'tabBar' => false,
        ]);
    }

    /**
     * Add what is still being typed, clean up the numbers and validate, then return the
     * bet as entered.
     *
     * @throws ValidationException
     */
    protected function validatedBetData(): BetData
    {
        $this->addTag();

        foreach (array_keys($this->selections) as $index) {
            $this->addTeam($index);
            $this->selections[$index]['event_name'] = trim($this->selections[$index]['event_name']) ?: $this->eventNameFor($this->selections[$index]['teams']);
        }

        $this->normalizeInput();

        try {
            $this->validate($this->rules(), $this->messages());
        } catch (ValidationException $exception) {
            $this->showDetailsWithErrors($exception);
            $this->dispatch('scroll-to-first-error');

            throw $exception;
        }

        return $this->betData();
    }

    /**
     * A field that shows an error is checked again when it changes, so the error goes as
     * soon as the value is fixed, or names what is still wrong. The total odds error
     * (`selections`) and the other half of the event's date and time pair depend on it.
     */
    public function updated(string $name): void
    {
        $fields = [$name];

        if (str_starts_with($name, 'selections.')) {
            $fields[] = 'selections';
        }

        if (preg_match('/^(selections\.\d+\.event_starts)_(date|time)$/', $name, $matches) === 1) {
            $fields[] = $matches[1].($matches[2] === 'date' ? '_time' : '_date');
        }

        $fields = array_values(array_unique(array_filter($fields, fn (string $field): bool => $this->getErrorBag()->has($field))));

        if ($fields === []) {
            return;
        }

        $this->normalizeField($name);

        foreach ($fields as $field) {
            try {
                $this->validateOnly($field, $this->rules(), $this->messages());
            } catch (ValidationException $exception) {
                $this->setErrorBag($exception->validator->getMessageBag());
            }
        }
    }

    /**
     * Clean up the number just typed (see `normalizeInput()`), so "1,95" is judged as 1.95.
     */
    private function normalizeField(string $name): void
    {
        if (in_array($name, ['stake', 'exchange_rate', 'probability', 'bet_value'], true)) {
            $this->{$name} = Decimal::fromInput($this->{$name});
        } elseif (preg_match('/^selections\.(\d+)\.(odds|closing_odds)$/', $name, $matches) === 1 && isset($this->selections[(int) $matches[1]])) {
            $this->selections[(int) $matches[1]][$matches[2]] = Decimal::fromInput($this->selections[(int) $matches[1]][$matches[2]]);
        }
    }

    /**
     * The rule for a selection's odds or closing odds as typed (after Decimal::fromInput),
     * shared with the bet detail page.
     */
    public static function oddsRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $problem = is_string($value) ? Odds::selectionOddsProblem($value) : 'Enter the odds as a number, like 1.95.';

            if ($problem !== null) {
                $fail($problem);
            }
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $odds = self::oddsRule();

        return [
            'bookmaker_id' => [
                'required',
                Rule::exists('bookmakers', 'id')
                    ->where('user_id', $this->user()->id)
                    ->where('type', AccountType::Bookmaker->value)
                    ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $this->editedBet()?->bookmaker_id)),
            ],
            'stake' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $problem = is_string($value) ? Money::stakeProblem($value) : 'Enter the stake as a number, like 25 or 25.50.';

                    if ($problem !== null) {
                        $fail($problem);

                        return;
                    }

                    $cashedOutStake = $this->editedBet()?->cashedOut()->stake ?? 0;

                    if (Money::toMinorUnits($value) <= $cashedOutStake) {
                        $fail('The stake must be above the '.Money::fromMinorUnits($cashedOutStake).' already cashed out.');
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
            'is_free_bet' => ['boolean'],
            'tipster' => ['nullable', 'string', 'max:255', ListName::rule()],
            'tags' => ['array'],
            'tags.*' => ['string', 'max:255', ListName::rule()],
            'notes' => ['nullable', 'string', 'max:5000'],
            'probability' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! BetValue::isValidProbability($value)) {
                        $fail('Enter the probability as a percentage above 0 and at most 100, like 55 or 55.5 (up to 2 decimals).');
                    }
                },
            ],
            'bet_value' => $this->probability !== '' ? ['nullable'] : [
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! BetValue::isValid($value)) {
                        $fail('Enter the bet value as a percentage above 0, like 105 or 104.5 (up to 2 decimals).');
                    }
                },
            ],
            'selections' => [
                'required',
                'array',
                'min:1',
                'max:'.self::MAX_SELECTIONS,
                function (string $attribute, mixed $value, Closure $fail): void {
                    $total = $this->totalOdds();

                    if ($total !== null && ! Odds::isValidTotal($total)) {
                        $fail('The total odds can’t be above 9,999,999.999. Remove a selection.');
                    }
                },
            ],
            'selections.*.id' => ['nullable', 'integer', 'distinct', Rule::in($this->savedSelectionIds())],
            'selections.*.sport' => ['required', 'string', 'max:255', ListName::rule()],
            'selections.*.competition' => ['nullable', 'string', 'max:255', ListName::rule()],
            'selections.*.market' => ['nullable', 'string', 'max:255', ListName::rule()],
            'selections.*.teams' => ['array'],
            'selections.*.teams.*' => ['string', 'max:255', ListName::rule()],
            'selections.*.event_name' => ['required', 'string', 'max:255'],
            'selections.*.event_starts_date' => ['nullable', 'required_with:selections.*.event_starts_time', $this->dateRule()],
            'selections.*.event_starts_time' => ['nullable', 'required_with:selections.*.event_starts_date', 'string', $this->timeRule()],
            'selections.*.pick' => ['required', 'string', 'max:255'],
            'selections.*.odds' => ['required', 'string', $odds],
            'selections.*.closing_odds' => ['nullable', 'string', $odds],
            'selections.*.result' => ['nullable', Rule::enum(SelectionResult::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'bookmaker_id.required' => 'Choose the bookmaker.',
            'bookmaker_id.exists' => 'Choose one of your bookmakers.',
            'stake.required' => 'Enter the stake.',
            'exchange_rate.required' => 'Enter the exchange rate.',
            'selections.max' => 'An accumulator can have at most '.self::MAX_SELECTIONS.' selections.',
            'selections.*.id' => 'This selection is not part of the bet. Reload the page and try again.',
            'selections.*.sport.required' => 'Enter the sport.',
            'selections.*.event_name.required' => 'Enter the event, or add the teams taking part.',
            'selections.*.pick.required' => 'Enter what you backed.',
            'selections.*.odds.required' => 'Enter the odds.',
            'selections.*.event_starts_date.required_with' => 'Enter the date too, or clear the time.',
            'selections.*.event_starts_time.required_with' => 'Enter the time too, or clear the date.',
            'selections.*.result' => 'Choose one of the results, or clear it.',
        ];
    }

    /**
     * How the user's date fields are typed and filled (Settings → Preferences).
     */
    protected function dateFormat(): DateFormat
    {
        return $this->user()->date_format;
    }

    /**
     * A date as typed in the user's format (see `DateFormat::parse()`).
     */
    protected function dateRule(): Closure
    {
        $dateFormat = $this->dateFormat();

        return function (string $attribute, mixed $value, Closure $fail) use ($dateFormat): void {
            if (! is_string($value) || $dateFormat->parse($value) === null) {
                $fail("Enter a real date, like {$dateFormat->format($this->user()->localTime()->today())}.");
            }
        };
    }

    /**
     * A 24-hour time as typed: "18:30", "18.30" or "1830" (see `TimeOfDay::fromInput()`).
     */
    protected function timeRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || TimeOfDay::fromInput($value) === null) {
                $fail('Enter a 24-hour time, like 18:30.');
            }
        };
    }

    /**
     * Show the details, the bet's or a selection's, that hold a field that failed.
     */
    private function showDetailsWithErrors(ValidationException $exception): void
    {
        foreach (array_keys($exception->errors()) as $key) {
            if (preg_match('/^(tipster|tags|notes|exchange_rate|probability|bet_value)(\.|$)/', $key) === 1) {
                $this->showDetails = true;
            }

            if (preg_match('/^selections\.(\d+)\.(competition|market|closing_odds)(\.|$)/', $key, $matches) === 1 && isset($this->selections[(int) $matches[1]])) {
                $this->selections[(int) $matches[1]]['show_details'] = true;
            }
        }
    }

    /**
     * Trim the typed numbers and accept a decimal comma ("1,95"); write valid times as
     * "HH:MM" ("1830" → "18:30") and valid dates in the user's format ("1/2/2026" → "01/02/2026").
     */
    protected function normalizeInput(): void
    {
        $this->stake = Decimal::fromInput($this->stake);
        $this->exchange_rate = Decimal::fromInput($this->exchange_rate);
        $this->probability = Decimal::fromInput($this->probability);
        $this->bet_value = Decimal::fromInput($this->bet_value);

        if ($this->isBaseCurrencyBookmaker()) {
            $this->exchange_rate = ExchangeRate::SAME_CURRENCY;
        }

        $dateFormat = $this->dateFormat();

        foreach (array_keys($this->selections) as $index) {
            $this->selections[$index]['odds'] = Decimal::fromInput($this->selections[$index]['odds']);
            $this->selections[$index]['closing_odds'] = Decimal::fromInput($this->selections[$index]['closing_odds']);
            $this->selections[$index]['event_starts_date'] = $dateFormat->normalize($this->selections[$index]['event_starts_date']);
            $this->selections[$index]['event_starts_time'] = $this->normalizedTime($this->selections[$index]['event_starts_time']);
        }
    }

    /**
     * A typed time as "HH:MM" when it is valid ("1830" → "18:30"), else as typed, trimmed,
     * for validation to reject.
     */
    protected function normalizedTime(string $typed): string
    {
        return TimeOfDay::fromInput($typed) ?? trim($typed);
    }

    /**
     * The form's values as a bet. Starts is typed in the user's time zone and stored as a
     * UTC instant.
     */
    private function betData(): BetData
    {
        $localTime = $this->user()->localTime();
        $dateFormat = $this->dateFormat();

        return new BetData(
            bookmakerId: (int) $this->bookmaker_id,
            placedAt: $this->placedAt(),
            stake: Money::toMinorUnits($this->stake),
            exchangeRate: $this->exchange_rate,
            isFreeBet: $this->is_free_bet,
            tipster: $this->nullIfBlank($this->tipster),
            tags: $this->tags,
            notes: $this->nullIfBlank($this->notes),
            selections: array_map(fn (array $selection): SelectionData => new SelectionData(
                sport: trim($selection['sport']),
                competition: $this->nullIfBlank($selection['competition']),
                market: $this->nullIfBlank($selection['market']),
                teams: $selection['teams'],
                eventName: $selection['event_name'],
                eventStartsAt: $selection['event_starts_date'] === '' ? null : $localTime->toUtc($dateFormat->toIso($selection['event_starts_date']), $selection['event_starts_time']),
                pick: trim($selection['pick']),
                odds: $selection['odds'],
                closingOdds: $this->nullIfBlank($selection['closing_odds']),
                id: $selection['id'],
                result: SelectionResult::tryFrom($selection['result']),
            ), $this->selections),
            probability: $this->nullIfBlank($this->probability),
            betValue: $this->probability === '' ? $this->nullIfBlank($this->bet_value) : null,
        );
    }

    /**
     * The bet value from the probability and the total odds as entered so far ("115.5"),
     * or null until both are valid.
     */
    private function calculatedBetValue(): ?string
    {
        $probability = Decimal::fromInput($this->probability);
        $totalOdds = $this->totalOdds();

        if (! BetValue::isValidProbability($probability) || $totalOdds === null || ! Odds::isValidTotal($totalOdds)) {
            return null;
        }

        return Decimal::normalize(BetValue::fromProbability($totalOdds, $probability));
    }

    /**
     * The product of the selection odds, or null until every selection has valid odds.
     */
    private function totalOdds(): ?string
    {
        $odds = array_map(fn (array $selection): string => Decimal::fromInput($selection['odds']), $this->selections);

        if ($odds === [] || in_array(false, array_map(Odds::isValidSelectionOdds(...), $odds), true)) {
            return null;
        }

        return Odds::total($odds);
    }

    /**
     * Payout and profit by the results chosen in the form: as settled once they settle
     * the bet, else if every pending selection wins. Null until stake and odds are valid.
     *
     * @return array{label: string, payout: Amount, profit: Amount}|null
     */
    private function preview(): ?array
    {
        $stake = Decimal::fromInput($this->stake);
        $totalOdds = $this->totalOdds();
        $bookmaker = $this->availableBookmakers()->firstWhere('id', (int) $this->bookmaker_id);

        if ($bookmaker === null || ! Money::isValidStake($stake) || $totalOdds === null || ! Odds::isValidTotal($totalOdds)) {
            return null;
        }

        $calculator = new SettlementCalculator;
        $stakeMinorUnits = Money::toMinorUnits($stake);
        $legs = array_map(fn (array $selection): Leg => new Leg(Decimal::fromInput($selection['odds']), SelectionResult::tryFrom($selection['result'])), $this->selections);
        $hasResults = in_array(false, array_map(fn (Leg $leg): bool => $leg->isPending(), $legs), true);
        $cashOutAmount = $this->editedBet()?->cash_out_amount;
        $cashedOut = $this->editedBet()?->cashedOut() ?? new CashedOut;

        if ($stakeMinorUnits <= $cashedOut->stake) {
            return null;
        }

        $settlement = $calculator->settle($stakeMinorUnits, $this->is_free_bet, $legs, $cashOutAmount, $cashedOut);
        $outcome = $settlement ?? $calculator->ifPendingWin($stakeMinorUnits, $this->is_free_bet, $legs, $cashedOut);

        return [
            'label' => match (true) {
                $cashOutAmount !== null => 'Payout (cashed out)',
                $settlement !== null => 'Payout',
                $hasResults => 'Payout if every open selection wins',
                default => 'Payout if it wins',
            },
            'payout' => Amount::of($outcome->payout, $bookmaker->currency),
            'profit' => Amount::of($outcome->profit, $bookmaker->currency, signed: true),
        ];
    }

    /**
     * The stake in the base currency at the entered rate, for bookmakers in another
     * currency, or null.
     */
    private function stakeInBaseCurrency(?Bookmaker $bookmaker): ?string
    {
        $stake = Decimal::fromInput($this->stake);
        $rate = Decimal::fromInput($this->exchange_rate);

        if ($bookmaker === null || $this->isBaseCurrencyBookmaker() || ! Money::isValidStake($stake) || ! ExchangeRate::isValid($rate)) {
            return null;
        }

        return Money::format(Money::convert(Money::toMinorUnits($stake), $rate), $this->user()->base_currency);
    }

    /**
     * The edited bet's payout and profit while it is settled, or null.
     *
     * @return array{payout: Amount, profit: Amount, isManual: bool, isCashedOut: bool}|null
     */
    private function savedSettlement(): ?array
    {
        $bet = $this->editedBet();

        if ($bet === null || ! $bet->isSettled() || $bet->payout === null || $bet->profit === null) {
            return null;
        }

        return [
            'payout' => Amount::of($bet->payout, $bet->currency),
            'profit' => Amount::of($bet->profit, $bet->currency, signed: true),
            'isManual' => $bet->payout_is_manual,
            'isCashedOut' => $bet->isCashedOut(),
        ];
    }

    /**
     * The ids of the edited bet's saved selections: the only ids a selection in the
     * form may have.
     *
     * @return array<int, mixed>
     */
    private function savedSelectionIds(): array
    {
        return $this->editedBet()?->selections()->get()->modelKeys() ?? [];
    }

    /**
     * The user's sports, loaded once per request.
     *
     * @return Collection<int, Sport>
     */
    private function savedSports(): Collection
    {
        return once(fn () => $this->user()->sports()->orderBy('name')->get());
    }

    /**
     * The user's sport with this name, ignoring case and surrounding spaces, or null.
     */
    private function savedSport(string $name): ?Sport
    {
        return $this->savedSports()->first(fn (Sport $sport): bool => mb_strtolower($sport->name) === mb_strtolower(trim($name)));
    }

    /**
     * The names of the user's competitions or teams in a sport, loaded once per sport
     * and request however many selections share it.
     *
     * @param  'competitions'|'teams'  $list
     * @return list<string>
     */
    private function namesInSport(string $list, int $sportId): array
    {
        return once(fn (): array => array_values(
            ($list === 'teams' ? $this->user()->teams() : $this->user()->competitions())
                ->where('sport_id', $sportId)
                ->pluck('name')
                ->all(),
        ));
    }

    /**
     * Update a selection's teams, and its event name too while that is still the one
     * made from the teams (or empty).
     *
     * @param  list<string>  $teams
     */
    private function changeTeams(int $index, array $teams): void
    {
        if ($this->eventNameFollowsTeams($this->selections[$index])) {
            $this->selections[$index]['event_name'] = $this->eventNameFor($teams);
        }

        $this->selections[$index]['teams'] = $teams;
    }

    /**
     * The name as the user already saved it ("chelsea" → "Chelsea"), or as typed.
     *
     * @param  array<string>  $savedNames
     */
    private function spelledAsSaved(string $name, array $savedNames): string
    {
        foreach ($savedNames as $savedName) {
            if (mb_strtolower($savedName) === mb_strtolower($name)) {
                return $savedName;
            }
        }

        return $name;
    }

    /**
     * The selection's event name while it is the one made from its teams (or still
     * empty) and isn't being edited, which the form shows as a line instead of a field;
     * else null.
     *
     * @param  array{teams: list<string>, event_name: string, editing_event: bool}  $selection
     */
    private function derivedEventName(array $selection): ?string
    {
        if ($selection['teams'] === [] || $selection['editing_event'] || ! $this->eventNameFollowsTeams($selection)) {
            return null;
        }

        return $this->eventNameFor($selection['teams']);
    }

    /**
     * Whether the selection's event name is still the one made from its teams, or empty:
     * changing the teams then changes it too.
     *
     * @param  array{teams: list<string>, event_name: string}  $selection
     */
    private function eventNameFollowsTeams(array $selection): bool
    {
        return in_array(trim($selection['event_name']), ['', $this->eventNameFor($selection['teams'])], true);
    }

    /**
     * "Arsenal v Chelsea" from the teams taking part.
     *
     * @param  list<string>  $teams
     */
    private function eventNameFor(array $teams): string
    {
        return implode(' v ', $teams);
    }

    /**
     * Fill the form with a saved bet as it is, in the user's time zone.
     */
    protected function fillFromBet(Bet $bet): void
    {
        $bet->load(['tipster', 'tags', 'selections.sport', 'selections.competition', 'selections.market', 'selections.teams']);

        $localTime = $this->user()->localTime();
        $dateFormat = $this->dateFormat();
        $this->bookmaker_id = (string) $bet->bookmaker_id;
        $this->stake = Money::fromMinorUnits($bet->stake);
        $this->exchange_rate = Decimal::normalize($bet->exchange_rate);
        $this->is_free_bet = $bet->is_free_bet;
        $this->tipster = $bet->tipster->name ?? '';
        $this->tags = array_values($bet->tags->map(fn (Tag $tag): string => $tag->name)->all());
        $this->notes = $bet->notes ?? '';
        $this->probability = $bet->probability === null ? '' : Decimal::normalize($bet->probability);
        $this->bet_value = $bet->bet_value === null ? '' : Decimal::normalize($bet->bet_value);
        $this->selections = array_values($bet->selections->map(fn (Selection $selection): array => [
            'id' => $selection->id,
            'sport' => $selection->sport->name,
            'competition' => $selection->competition->name ?? '',
            'market' => $selection->market->name ?? '',
            'teams' => array_values($selection->teams->map(fn (Team $team): string => $team->name)->all()),
            'team_name' => '',
            'event_name' => $selection->event_name,
            'event_starts_date' => $selection->event_starts_at === null ? '' : $dateFormat->format($localTime->toLocal($selection->event_starts_at)),
            'event_starts_time' => $selection->event_starts_at === null ? '' : $localTime->toLocal($selection->event_starts_at)->format(self::TIME),
            'pick' => $selection->pick,
            'odds' => Odds::format($selection->odds),
            'closing_odds' => $selection->closing_odds === null ? '' : Odds::format($selection->closing_odds),
            'result' => $selection->result->value ?? '',
            'show_details' => $selection->competition_id !== null || $selection->market_id !== null || $selection->closing_odds !== null,
            'editing_event' => false,
        ])->all());

        $this->showDetails = $this->tipster !== '' || $this->tags !== [] || $this->notes !== '' || $this->probability !== '' || $this->bet_value !== '';
    }

    protected function selectBookmaker(?Bookmaker $bookmaker): void
    {
        $this->bookmaker_id = $bookmaker === null ? '' : (string) $bookmaker->id;
        $this->exchange_rate = $bookmaker?->formattedExchangeRate() ?? '';
    }

    private function isBaseCurrencyBookmaker(): bool
    {
        return $this->availableBookmakers()->firstWhere('id', (int) $this->bookmaker_id)?->currency === $this->user()->base_currency;
    }

    /**
     * @return array{id: int|null, sport: string, competition: string, market: string, teams: list<string>, team_name: string, event_name: string, event_starts_date: string, event_starts_time: string, pick: string, odds: string, closing_odds: string, result: string, show_details: bool, editing_event: bool}
     */
    protected function emptySelection(string $sport): array
    {
        return [
            'id' => null,
            'sport' => $sport,
            'competition' => '',
            'market' => '',
            'teams' => [],
            'team_name' => '',
            'event_name' => '',
            'event_starts_date' => '',
            'event_starts_time' => '',
            'pick' => '',
            'odds' => '',
            'closing_odds' => '',
            'result' => '',
            'show_details' => false,
            'editing_event' => false,
        ];
    }

    private function nullIfBlank(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * The bookmakers a bet can be placed at: the user's active ones, plus the edited
     * bet's own bookmaker even when it has been deactivated since.
     *
     * @return Collection<int, Bookmaker>
     */
    protected function availableBookmakers(): Collection
    {
        return once(fn () => $this->user()->bookmakers()->holdingBets()
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $this->editedBet()?->bookmaker_id))
            ->orderBy('name')
            ->get());
    }

    protected function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
