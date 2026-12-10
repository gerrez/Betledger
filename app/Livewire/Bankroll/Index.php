<?php

namespace App\Livewire\Bankroll;

use App\Domain\AccountType;
use App\Domain\Bankroll\BankrollQuery;
use App\Domain\Bankroll\BookmakerBankroll;
use App\Domain\Bankroll\RecordTransfer;
use App\Domain\Decimal;
use App\Domain\Money;
use App\Domain\TransactionType;
use App\Models\BankrollTransaction;
use App\Models\BankrollTransfer;
use App\Models\Bookmaker;
use App\Models\User;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The bankroll: per account (grouped by type) and in total, the bets, open stake,
 * turnover, ROI, profit and balance, plus the deposits, withdrawals and transfers the
 * balances start from.
 */
#[Title('Bankroll')]
class Index extends Component
{
    /**
     * The id of the account whose transactions are shown; empty for none.
     */
    #[Url]
    public string $bookmaker = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $bookmaker_id = '';

    public string $type = '';

    public string $amount = '';

    public string $occurred_on = '';

    public string $note = '';

    public bool $showTransferForm = false;

    /** The transfer being edited; null for a new one. */
    public ?int $editingTransferId = null;

    public TransferForm $transfer;

    /** The confirmation of the last change, shown until the next one. */
    public ?string $status = null;

    /**
     * Open an empty form for a deposit or withdrawal at one of the user's accounts.
     */
    public function addTransaction(int $bookmakerId, string $type): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->bookmaker_id = (string) $bookmakerId;
        $this->type = TransactionType::tryFrom($type)->value ?? '';
        $this->amount = '';
        $this->occurred_on = $this->user()->localTime()->today()->toDateString();
        $this->note = '';
        $this->showForm = true;
    }

    /**
     * Open the form for one of the user's transactions.
     */
    public function editTransaction(int $id): void
    {
        $transaction = $this->findTransaction($id);

        $this->resetValidation();
        $this->editingId = $transaction->id;
        $this->bookmaker_id = (string) $transaction->bookmaker_id;
        $this->type = $transaction->type->value;
        $this->amount = Money::fromMinorUnits($transaction->amount);
        $this->occurred_on = $transaction->occurred_on->toDateString();
        $this->note = $transaction->note ?? '';
        $this->showForm = true;
    }

    /**
     * Add the transaction, or update the one being edited. A new transaction must be at
     * one of the user's active accounts; an existing one keeps its account.
     */
    public function save(): void
    {
        $user = $this->user();
        $editing = $this->editingId === null ? null : $this->findTransaction($this->editingId);

        $this->amount = Decimal::fromInput($this->amount);
        $this->note = trim($this->note);

        $validated = $this->validate([
            'bookmaker_id' => $editing !== null ? [] : [
                'required',
                function (string $attribute, mixed $value, Closure $fail) use ($user): void {
                    if (! is_string($value) || ! ctype_digit($value) || $this->activeAccount($user, (int) $value) === null) {
                        $fail('Choose one of your active accounts.');
                    }
                },
            ],
            'type' => ['required', Rule::enum(TransactionType::class)],
            'amount' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! Money::isValidStake($value)) {
                        $fail('Enter the amount as a number above 0, like 100 or 100.50.');
                    }
                },
            ],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$user->localTime()->today()->toDateString()],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'type.required' => 'Choose deposit or withdrawal.',
            'occurred_on.required' => 'Enter the date.',
            'occurred_on.date_format' => 'Enter the date as a calendar date.',
            'occurred_on.before_or_equal' => 'The date can’t be in the future.',
            'note.max' => 'Keep the note to 255 characters.',
        ]);

        $type = TransactionType::from($validated['type']);
        $values = [
            'type' => $type,
            'amount' => Money::toMinorUnits($validated['amount']),
            'occurred_on' => $validated['occurred_on'],
            'note' => $this->note === '' ? null : $this->note,
        ];

        if ($editing === null) {
            $bookmaker = $user->bookmakers()->findOrFail((int) $validated['bookmaker_id']);
            $this->authorize('create', [BankrollTransaction::class, $bookmaker]);

            $user->bankrollTransactions()->create([...$values, 'bookmaker_id' => $bookmaker->id, 'currency' => $bookmaker->currency]);
            $this->bookmaker = (string) $bookmaker->id;
            $this->status = "{$type->label()} added at {$bookmaker->name}.";
        } else {
            $editing->update($values);
            $this->status = "{$type->label()} saved.";
        }

        $this->showForm = false;
        $this->editingId = null;
    }

    public function deleteTransaction(int $id): void
    {
        $transaction = $this->findTransaction($id);
        $this->authorize('delete', $transaction);

        $transaction->delete();

        $this->status = "{$transaction->type->label()} deleted.";
    }

    /**
     * Open an empty form for a transfer out of one of the user's accounts.
     */
    public function addTransfer(int $fromId): void
    {
        $this->editingTransferId = null;
        $this->transfer->startNew($this->user(), $fromId);
        $this->showTransferForm = true;
    }

    /**
     * Open the form for one of the user's transfers.
     */
    public function editTransfer(int $id): void
    {
        $transfer = $this->findTransfer($id);

        $this->editingTransferId = $transfer->id;
        $this->transfer->startEditing($transfer);
        $this->showTransferForm = true;
    }

    /**
     * Record the transfer, or update the one being edited.
     */
    public function saveTransfer(RecordTransfer $record): void
    {
        $user = $this->user();

        if ($this->editingTransferId === null) {
            $transfer = $this->transfer->store($user, $record);
            $this->bookmaker = (string) $transfer->from_bookmaker_id;
            $this->status = "Transfer from {$transfer->fromBookmaker->name} to {$transfer->toBookmaker->name} added.";
        } else {
            $this->transfer->update($user, $this->findTransfer($this->editingTransferId), $record);
            $this->status = 'Transfer saved.';
        }

        $this->showTransferForm = false;
        $this->editingTransferId = null;
    }

    public function deleteTransfer(int $id): void
    {
        $transfer = $this->findTransfer($id);
        $this->authorize('delete', $transfer);

        $transfer->delete();

        $this->status = 'Transfer deleted.';
    }

    /**
     * Show or hide an account's transactions.
     */
    public function toggleTransactions(int $bookmakerId): void
    {
        $this->bookmaker = $this->bookmaker === (string) $bookmakerId ? '' : (string) $bookmakerId;
    }

    public function render(BankrollQuery $query): View
    {
        $user = $this->user();
        $bankroll = $query->bankroll($user);
        $expanded = $this->expandedRow($bankroll->rows);
        $activeAccounts = $user->bookmakers()->where('is_active', true)->orderBy('name')->get();
        // The transfer form's accounts, inactive ones included when an old transfer is edited.
        $transferAccounts = $this->showTransferForm
            ? $user->bookmakers()->whereKey([(int) $this->transfer->from_id, (int) $this->transfer->to_id])->get()
            : $activeAccounts->take(0);

        return view('livewire.bankroll.index', [
            'bankroll' => $bankroll,
            'total' => FiguresDisplay::fromFigures($bankroll->total),
            'groups' => array_map(fn (array $group): array => [
                'type' => $group['type'],
                'entries' => array_map(fn (BookmakerBankroll $row): array => [
                    'row' => $row,
                    'figures' => FiguresDisplay::fromFigures($row->figures),
                    'deposited' => Money::format($row->deposits, $row->figures->currency),
                    'withdrawn' => Money::format($row->withdrawals, $row->figures->currency),
                    'transfers' => $row->transfersIn === 0 && $row->transfersOut === 0 ? null : 'Transferred in '.Money::format($row->transfersIn, $row->figures->currency).' · out '.Money::format($row->transfersOut, $row->figures->currency),
                    'isExpanded' => $row === $expanded,
                ], $group['rows']),
            ], $bankroll->byType()),
            'baseCurrency' => $user->base_currency,
            'entries' => $expanded === null ? null : $this->entriesOf($user, $expanded->bookmakerId),
            'activeAccounts' => $activeAccounts,
            'activeAccountsByType' => array_values(array_filter(array_map(fn (AccountType $type): array => [
                'type' => $type,
                'accounts' => $activeAccounts->where('type', $type)->values(),
            ], AccountType::cases()), fn (array $group): bool => $group['accounts']->isNotEmpty())),
            'editingBookmaker' => $this->editingId === null ? null : $user->bookmakers()->find((int) $this->bookmaker_id),
            'transferFrom' => $transferAccounts->find((int) $this->transfer->from_id),
            'transferTo' => $transferAccounts->find((int) $this->transfer->to_id),
            'types' => TransactionType::cases(),
            'today' => $user->localTime()->today()->toDateString(),
        ]);
    }

    /**
     * The row whose transactions are shown, if the URL names an account that is listed.
     *
     * @param  list<BookmakerBankroll>  $rows
     */
    private function expandedRow(array $rows): ?BookmakerBankroll
    {
        foreach ($rows as $row) {
            if ((string) $row->bookmakerId === $this->bookmaker) {
                return $row;
            }
        }

        return null;
    }

    /**
     * An account's deposits, withdrawals and transfers as shown, newest first: money in
     * with "+", money out with "−", each in the currency it was recorded in.
     *
     * @return list<array{key: string, id: int, isTransfer: bool, label: string, meta: string, amount: string}> `meta` is the date and the note, if any
     */
    private function entriesOf(User $user, int $bookmakerId): array
    {
        $meta = fn (BankrollTransaction|BankrollTransfer $entry): string => $entry->occurred_on->format('j M Y').($entry->note === null ? '' : ' · '.$entry->note);
        /** @var list<array{sort: array{string, int, int}, entry: array{key: string, id: int, isTransfer: bool, label: string, meta: string, amount: string}}> $entries */
        $entries = [];

        foreach ($user->bankrollTransactions()->where('bookmaker_id', $bookmakerId)->get() as $transaction) {
            $entries[] = [
                'sort' => [$transaction->occurred_on->toDateString(), $transaction->created_at?->getTimestamp() ?? 0, $transaction->id],
                'entry' => [
                    'key' => "transaction-{$transaction->id}",
                    'id' => $transaction->id,
                    'isTransfer' => false,
                    'label' => $transaction->type->label(),
                    'meta' => $meta($transaction),
                    'amount' => ($transaction->type === TransactionType::Deposit ? '+' : Money::MINUS).Money::format($transaction->amount, $transaction->currency),
                ],
            ];
        }

        $transfers = $user->bankrollTransfers()
            ->where(fn (Builder $query) => $query->where('from_bookmaker_id', $bookmakerId)->orWhere('to_bookmaker_id', $bookmakerId))
            ->with(['fromBookmaker:id,name', 'toBookmaker:id,name'])
            ->get();

        foreach ($transfers as $transfer) {
            $isOut = $transfer->from_bookmaker_id === $bookmakerId;
            $entries[] = [
                'sort' => [$transfer->occurred_on->toDateString(), $transfer->created_at?->getTimestamp() ?? 0, $transfer->id],
                'entry' => [
                    'key' => "transfer-{$transfer->id}",
                    'id' => $transfer->id,
                    'isTransfer' => true,
                    'label' => $isOut ? "Transfer to {$transfer->toBookmaker->name}" : "Transfer from {$transfer->fromBookmaker->name}",
                    'meta' => $meta($transfer),
                    'amount' => $isOut
                        ? Money::MINUS.Money::format($transfer->amount_out, $transfer->currency_out)
                        : '+'.Money::format($transfer->amount_in, $transfer->currency_in),
                ],
            ];
        }

        usort($entries, fn (array $a, array $b): int => $b['sort'] <=> $a['sort']);

        return array_map(fn (array $item): array => $item['entry'], $entries);
    }

    private function activeAccount(User $user, int $id): ?Bookmaker
    {
        return $user->bookmakers()->whereKey($id)->where('is_active', true)->first();
    }

    /**
     * One of the current user's transactions; another user's is "not found".
     */
    private function findTransaction(int $id): BankrollTransaction
    {
        $transaction = $this->user()->bankrollTransactions()->findOrFail($id);

        $this->authorize('update', $transaction);

        return $transaction;
    }

    /**
     * One of the current user's transfers; another user's is "not found".
     */
    private function findTransfer(int $id): BankrollTransfer
    {
        $transfer = $this->user()->bankrollTransfers()->findOrFail($id);

        $this->authorize('update', $transfer);

        return $transfer;
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
