<?php

namespace App\Livewire\Settings;

use App\Domain\AccountType;
use App\Domain\Amount;
use App\Domain\Bets\SelectionData;
use App\Domain\Currency;
use App\Domain\Import\BetLedger\BetLedgerImport;
use App\Domain\Import\BetLedger\BetOutcome;
use App\Domain\Import\BetLedger\ImportedBet as BetLedgerBet;
use App\Domain\Import\BetLedger\ImportedEntry;
use App\Domain\Import\BetLedger\InvalidBetsFile;
use App\Domain\Import\BetLedger\RecordBets;
use App\Domain\Import\ImportTotals;
use App\Domain\Import\Sportmarket\ImportedBet as SportmarketBet;
use App\Domain\Import\Sportmarket\ImportedOrder;
use App\Domain\Import\Sportmarket\InvalidOrdersFile;
use App\Domain\Import\Sportmarket\OrderOutcome;
use App\Domain\Import\Sportmarket\PossibleDuplicates;
use App\Domain\Import\Sportmarket\RecordOrders;
use App\Domain\Import\Sportmarket\SportmarketImport;
use App\Domain\LocalTime;
use App\Domain\Money;
use App\Domain\Odds;
use App\Livewire\Bets\Feedback;
use App\Livewire\Concerns\RechecksInvalidFields;
use App\Models\Bet;
use App\Models\Bookmaker;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Import bets from a CSV file: a Sportmarket orders export (at the bookmaker the user
 * chooses) or BetLedger's own export (at the bookmakers it names). Upload the file,
 * preview what happens to every order or bet, then confirm. Nothing is saved before
 * confirming. A Sportmarket order that looks like a bet entered by hand is only imported
 * when the user ticks it.
 *
 * @phpstan-type PreviewBet array{event: string, pick: string, placed: string, stake: Amount, isFreeBet: bool, result: string, profit: Amount|null, payoutNote: string|null, warning: string|null}
 * @phpstan-type PreviewItem array{key: string, title: string, reason: string}
 * @phpstan-type PreviewDuplicate array{key: string, order: PreviewBet, url: string, existing: string}
 * @phpstan-type Preview array{summary: string, totals: string|null, bets: list<PreviewBet>, duplicates: list<PreviewDuplicate>, importCount: int, errors: list<PreviewItem>, skipped: list<PreviewItem>}
 */
#[Title('Import')]
class Import extends Component
{
    use RechecksInvalidFields;
    use WithFileUploads;

    public const SPORTMARKET = 'sportmarket';

    public const BETLEDGER = 'betledger';

    /**
     * Uploads larger than this many kilobytes are refused (the owner's export of 588
     * orders is well under 1 MB).
     */
    private const MAX_KILOBYTES = 10240;

    /**
     * Which export the file is: SPORTMARKET or BETLEDGER.
     */
    public string $format = self::SPORTMARKET;

    public string $bookmaker = '';

    public ?TemporaryUploadedFile $file = null;

    /**
     * Whether the preview of the file's orders or bets is shown.
     */
    public bool $previewing = false;

    /**
     * Ids of the possible duplicates the user ticked to import anyway.
     *
     * @var list<string>
     */
    public array $includedDuplicates = [];

    /**
     * Start at the bookmaker named "Sportmarket", else the first active one.
     */
    public function mount(): void
    {
        $bookmakers = $this->bookmakers();
        $bookmaker = $bookmakers->first(fn (Bookmaker $bookmaker): bool => mb_strtolower($bookmaker->name) === 'sportmarket')
            ?? $bookmakers->first();

        $this->bookmaker = $bookmaker === null ? '' : (string) $bookmaker->id;
    }

    /**
     * Another format, bookmaker or file needs a new preview.
     */
    public function updated(string $property): void
    {
        if (in_array($property, ['format', 'bookmaker', 'file'], true)) {
            $this->previewing = false;
        }
    }

    /**
     * Read the file and show what would happen to each order or bet.
     */
    public function preview(): void
    {
        $this->validate();
        $this->reset('includedDuplicates');

        $this->previewing = $this->isBetLedger()
            ? $this->readBets() !== null
            : $this->readOrders() !== null;

        $this->showFileError();
    }

    /**
     * Save the bets of the previewed file and show them on the bets list (filtered to this
     * import). The file is read again, so an order or bet imported in the meantime is
     * skipped rather than created twice. Possible duplicates are left out unless ticked.
     */
    public function import(RecordOrders $recordOrders, RecordBets $recordBets): void
    {
        $this->validate();

        if ($this->isBetLedger()) {
            $entries = $this->readBets();
            $batch = $entries === null ? null : $recordBets->handle($this->user(), $entries);
        } else {
            $orders = $this->readOrders();
            $bookmaker = $this->selectedBookmaker();
            $batch = $orders === null ? null : $recordOrders->handle($this->user(), $bookmaker, $this->withoutUntickedDuplicates($bookmaker, $orders));
        }

        if ($batch === null) {
            $this->previewing = false;
            $this->showFileError();

            return;
        }

        $created = $batch->betCount;

        if ($created === 0) {
            $this->addError('file', 'There is nothing to import in this file.');
            $this->showFileError();

            return;
        }

        // Only Sportmarket orders are recognised when the file is imported again.
        Feedback::imported($batch->id, $created, $this->isBetLedger() ? null : 'To import the file again after undoing it, delete its bets for good in Settings → Deleted bets.')->flash();

        $this->redirectRoute('bets.index', [
            'status' => $this->isBetLedger() ? 'all' : 'settled',
            'batch' => $batch->id,
        ], navigate: true);
    }

    /**
     * Leave the preview without saving anything.
     */
    public function cancel(): void
    {
        $this->reset('file', 'previewing', 'includedDuplicates');
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.settings.import', [
            'bookmakers' => $this->bookmakers(),
            'isBetLedger' => $this->isBetLedger(),
            'preview' => match (true) {
                ! $this->previewing => null,
                $this->isBetLedger() => $this->betLedgerPreview($this->readBets() ?? []),
                default => $this->sportmarketPreview($this->readOrders() ?? []),
            },
        ]);
    }

    private function isBetLedger(): bool
    {
        return $this->format === self::BETLEDGER;
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'format' => ['required', Rule::in([self::SPORTMARKET, self::BETLEDGER])],
            'bookmaker' => [
                Rule::requiredIf(! $this->isBetLedger()),
                Rule::exists('bookmakers', 'id')->where('user_id', $this->user()->id)->where('type', AccountType::Bookmaker->value)->where('is_active', true),
            ],
            'file' => ['required', 'file', 'extensions:csv', 'max:'.self::MAX_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'bookmaker.required' => 'Choose the bookmaker to import the bets to.',
            'bookmaker.exists' => 'Choose one of your bookmakers.',
            'file.required' => $this->isBetLedger() ? 'Choose the CSV file from Settings → Export.' : 'Choose the CSV file exported from Sportmarket.',
            'file.extensions' => 'Choose a CSV file.',
        ];
    }

    /**
     * The file is read for the chosen format and bookmaker, so changing either also
     * checks the file again.
     *
     * @return list<string>
     */
    protected function fieldsToRecheck(string $name): array
    {
        return in_array($name, ['format', 'bookmaker'], true) ? [$name, 'file'] : [$name];
    }

    /**
     * Bring a problem with the file's contents into view, like a failed rule.
     */
    private function showFileError(): void
    {
        if ($this->getErrorBag()->has('file')) {
            $this->dispatch('scroll-to-first-error');
        }
    }

    /**
     * Read the validated file as a Sportmarket export for the chosen bookmaker; null, with
     * an error on the file, when it isn't one.
     *
     * @return list<ImportedOrder>|null
     */
    private function readOrders(): ?array
    {
        if ($this->file === null) {
            return null;
        }

        $user = $this->user();

        try {
            return app(SportmarketImport::class)->read($this->file->get(), $this->selectedBookmaker()->currency, $this->importedRefs(), $user->localTime());
        } catch (InvalidOrdersFile $exception) {
            $this->addError('file', $exception->getMessage());

            return null;
        }
    }

    /**
     * Read the validated file as a BetLedger export for the user's bookmakers; null, with
     * an error on the file, when it isn't one.
     *
     * @return list<ImportedEntry>|null
     */
    private function readBets(): ?array
    {
        if ($this->file === null) {
            return null;
        }

        $user = $this->user();

        try {
            return app(BetLedgerImport::class)->read($this->file->get(), $user->bookmakers()->get(), $user->base_currency, $this->importedRefs());
        } catch (InvalidBetsFile $exception) {
            $this->addError('file', $exception->getMessage());

            return null;
        }
    }

    /**
     * The references of the user's imported bets. Deleted bets too: deleting an imported
     * bet must not make the next import bring it back. Deleting it for good frees it.
     *
     * @return list<string>
     */
    private function importedRefs(): array
    {
        return $this->user()->bets()->withTrashed()->whereNotNull('external_ref')->pluck('external_ref')->all();
    }

    /**
     * @param  list<ImportedOrder>  $orders
     * @return list<ImportedOrder>
     */
    private function withoutUntickedDuplicates(Bookmaker $bookmaker, array $orders): array
    {
        $duplicates = app(PossibleDuplicates::class)->find($this->user(), $bookmaker, $orders);

        return array_values(array_filter(
            $orders,
            fn (ImportedOrder $order): bool => ! isset($duplicates[$order->orderId]) || $this->isTicked($order->orderId),
        ));
    }

    private function isTicked(string $orderId): bool
    {
        return in_array($orderId, $this->includedDuplicates, true);
    }

    /**
     * @param  list<ImportedOrder>  $orders
     * @return Preview
     */
    private function sportmarketPreview(array $orders): array
    {
        $bookmaker = $this->selectedBookmaker();
        $localTime = $this->user()->localTime();
        $existing = app(PossibleDuplicates::class)->find($this->user(), $bookmaker, $orders);
        $bets = [];
        $duplicates = [];
        $ticked = 0;
        $toImport = [];

        foreach ($orders as $order) {
            if ($order->bet === null) {
                continue;
            }

            $row = $this->sportmarketRow($order->bet, $bookmaker->currency, $localTime);
            $match = $existing[$order->orderId] ?? null;

            if ($match === null || $this->isTicked($order->orderId)) {
                $toImport[] = [
                    'currency' => $bookmaker->currency,
                    'stake' => $order->bet->stake,
                    'isFreeBet' => false,
                    'profit' => $order->bet->payout - $order->bet->stake,
                ];
            }

            if ($match === null) {
                $bets[] = $row;

                continue;
            }

            $ticked += $this->isTicked($order->orderId) ? 1 : 0;
            $duplicates[] = [
                'key' => $order->orderId,
                'order' => $row,
                'url' => route('bets.show', $match),
                'existing' => $this->existingBet($match, $localTime),
            ];
        }

        $items = fn (OrderOutcome $outcome): array => array_values(array_map(
            fn (ImportedOrder $order): array => ['key' => $order->orderId, 'title' => "Order {$order->orderId}", 'reason' => (string) $order->reason],
            array_filter($orders, fn (ImportedOrder $order): bool => $order->outcome === $outcome),
        ));
        $errors = $items(OrderOutcome::Error);
        $skipped = $items(OrderOutcome::Skip);

        return [
            'summary' => $this->summary(count($orders), 'order', 'orders', count($bets), count($skipped), count($errors), count($duplicates)),
            'totals' => $this->totals($toImport),
            'bets' => $bets,
            'duplicates' => $duplicates,
            'importCount' => count($bets) + $ticked,
            'errors' => $errors,
            'skipped' => $skipped,
        ];
    }

    /**
     * @param  list<ImportedEntry>  $entries
     * @return Preview
     */
    private function betLedgerPreview(array $entries): array
    {
        $localTime = $this->user()->localTime();
        $bets = array_values(array_filter(array_map(fn (ImportedEntry $entry): ?BetLedgerBet => $entry->bet, $entries)));
        $items = fn (BetOutcome $outcome): array => array_values(array_map(
            fn (ImportedEntry $entry): array => ['key' => $entry->betId, 'title' => "Bet {$entry->betId} (line {$entry->line})", 'reason' => (string) $entry->reason],
            array_filter($entries, fn (ImportedEntry $entry): bool => $entry->outcome === $outcome),
        ));
        $errors = $items(BetOutcome::Error);
        $skipped = $items(BetOutcome::Skip);

        return [
            'summary' => $this->summary(count($entries), 'bet', 'bets', count($bets), count($skipped), count($errors)),
            'totals' => $this->totals(array_map(fn (BetLedgerBet $bet): array => [
                'currency' => $bet->currency,
                'stake' => $bet->data->stake,
                'isFreeBet' => $bet->data->isFreeBet,
                'profit' => $bet->profit,
            ], $bets)),            'bets' => array_map(fn (BetLedgerBet $bet): array => $this->betLedgerRow($bet, $localTime), $bets),
            'duplicates' => [],
            'importCount' => count($bets),
            'errors' => $errors,
            'skipped' => $skipped,
        ];
    }

    /**
     * "5 bets · stake €1,448.56 · profit −€234.48", for the bets Import will save (ticked
     * duplicates included); with more than one currency, each has its own amount. Null
     * without any.
     *
     * @param  list<array{currency: Currency, stake: int, isFreeBet: bool, profit: int|null}>  $bets
     */
    private function totals(array $bets): ?string
    {
        if ($bets === []) {
            return null;
        }

        $totals = ImportTotals::perCurrency($bets);
        $stakes = array_map(fn (ImportTotals $total): string => Money::format($total->stake, $total->currency), $totals);
        $profits = [];

        foreach ($totals as $total) {
            if ($total->profit !== null) {
                $profits[] = Money::format($total->profit, $total->currency, signed: true);
            }
        }

        return implode(' · ', array_filter([
            Feedback::betCount(count($bets)),
            'stake '.implode(', ', $stakes),
            $profits === [] ? null : 'profit '.implode(', ', $profits),
        ]));
    }

    /**
     * "17 orders: 16 to import, 1 skipped, 0 errors.", with "2 possible duplicates" after
     * "to import" when there are any.
     */
    private function summary(int $count, string $singular, string $plural, int $bets, int $skipped, int $errors, int $duplicates = 0): string
    {
        $possible = $duplicates === 0 ? '' : "{$duplicates} possible ".($duplicates === 1 ? 'duplicate' : 'duplicates').', ';

        return $count.' '.($count === 1 ? $singular : $plural).": {$bets} to import, {$possible}{$skipped} skipped, {$errors} ".($errors === 1 ? 'error' : 'errors').'.';
    }

    /**
     * "Your bet: Over 2.5 @ 1.90 · 24 Dec 2026 20:00 · open", for the single a possible
     * duplicate looks like.
     */
    private function existingBet(Bet $bet, LocalTime $localTime): string
    {
        $selection = $bet->selections->sole();

        return "Your bet: {$selection->pick} @ ".Odds::format($selection->odds)
            .' · '.$localTime->toLocal($bet->placed_at)->format('j M Y H:i')
            .' · '.($bet->isSettled() ? 'settled' : 'open');
    }

    /**
     * @return PreviewBet
     */
    private function sportmarketRow(SportmarketBet $bet, Currency $currency, LocalTime $localTime): array
    {
        return [
            'event' => $bet->eventName,
            'pick' => $bet->pick.' @ '.Odds::format($bet->odds),
            'placed' => $localTime->toLocal($bet->placedAt)->format('j M Y H:i'),
            'stake' => Amount::of($bet->stake, $currency),
            'isFreeBet' => false,
            'result' => $bet->result->label(),
            'profit' => Amount::of($bet->payout - $bet->stake, $currency, signed: true),
            'payoutNote' => $bet->manualPayout === null ? null : 'payout as reported',
            'warning' => $bet->warning,
        ];
    }

    /**
     * An accumulator lists its events and picks, separated by " · ".
     *
     * @return PreviewBet
     */
    private function betLedgerRow(BetLedgerBet $bet, LocalTime $localTime): array
    {
        $selections = $bet->data->selections;

        return [
            'event' => implode(' · ', array_map(fn (SelectionData $selection): string => $selection->eventName, $selections)),
            'pick' => implode(' · ', array_map(fn (SelectionData $selection): string => $selection->pick.' @ '.Odds::format($selection->odds), $selections)),
            'placed' => $localTime->toLocal($bet->data->placedAt)->format('j M Y H:i'),
            'stake' => Amount::of($bet->data->stake, $bet->currency),
            'isFreeBet' => $bet->data->isFreeBet,
            // A single shows its result; an accumulator's legs can have different ones.
            'result' => match (true) {
                $bet->profit === null => 'Open',
                $bet->cashOutAmount !== null => 'Cashed out',
                count($selections) === 1 => $selections[0]->result?->label() ?? 'Settled',
                default => 'Settled',
            },
            'profit' => $bet->profit === null ? null : Amount::of($bet->profit, $bet->currency, signed: true),
            'payoutNote' => $bet->manualPayout === null ? null : 'payout entered by hand',
            'warning' => null,
        ];
    }

    /**
     * The user's active bookmakers, which a Sportmarket import can save bets to.
     *
     * @return Collection<int, Bookmaker>
     */
    private function bookmakers(): Collection
    {
        return $this->user()->bookmakers()->holdingBets()->where('is_active', true)->orderBy('name')->get();
    }

    private function selectedBookmaker(): Bookmaker
    {
        return $this->user()->bookmakers()->holdingBets()->where('is_active', true)->findOrFail((int) $this->bookmaker);
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
