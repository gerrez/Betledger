<?php

namespace App\Livewire\Lists;

use App\Domain\LikePattern;
use App\Domain\ListName;
use App\Domain\Lists\DeleteTag;
use App\Domain\Lists\MergeListEntry;
use App\Livewire\Concerns\RechecksInvalidFields;
use App\Models\Competition;
use App\Models\Market;
use App\Models\Sport;
use App\Models\Tag;
use App\Models\Team;
use App\Models\Tipster;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Lists')]
class Index extends Component
{
    use RechecksInvalidFields;

    /**
     * The longest search term that is used; the rest is ignored.
     */
    public const MAX_SEARCH_LENGTH = 100;

    /**
     * The open tab, a ListType value.
     */
    #[Url]
    public string $list = 'sports';

    /**
     * Narrows the open list to the entries whose name contains this, ignoring case. Kept
     * in the URL and, like the open tab, when switching tabs.
     */
    #[Url]
    public string $search = '';

    public bool $showRename = false;

    public ?int $renamingId = null;

    public string $name = '';

    /** The name of an entry to add (tipsters and tags). */
    public string $newName = '';

    /**
     * Set when the new name is another entry's: the rename dialog then asks to merge the
     * entry being renamed into that one.
     */
    public ?int $mergingIntoId = null;

    /**
     * Switching tabs abandons a rename in progress.
     */
    public function updatedList(): void
    {
        $this->resetValidation();
        $this->closeRename();
        $this->reset('newName');
    }

    /**
     * Add an entry to the open list, for the lists that can be added to. A name the list
     * already has, ignoring case, is refused.
     */
    public function add(): void
    {
        $type = $this->listType();

        abort_unless($type->canAdd(), 403);

        $this->normalizeField('newName');
        $name = $this->validate(Arr::only($this->rules(), 'newName'))['newName'];
        $entries = $type->entries($this->user());
        $existing = MergeListEntry::sameName($entries->get(['id', 'name']), $name);

        if ($existing !== null) {
            $this->addError('newName', "You already have a {$type->singular()} called {$existing->name}.");

            return;
        }

        $type->entries($this->user())->create(['name' => $name]);
        $this->reset('newName', 'search');
    }

    /**
     * Open the rename form for one of the user's entries in the open list.
     */
    public function rename(int $id): void
    {
        $entry = $this->findEntry($id, 'update');

        $this->resetValidation();
        $this->renamingId = $entry->id;
        $this->name = $entry->name;
        $this->mergingIntoId = null;
        $this->showRename = true;
    }

    /**
     * Save the new name of the entry being renamed. When another entry of the list (for
     * competitions and teams, of the same sport) already has the name, ignoring case,
     * nothing is saved: the dialog asks to merge into that entry instead.
     */
    public function save(): void
    {
        $entry = $this->findEntry($this->renamingId ?? 0, 'update');

        $this->normalizeField('name');

        $validated = $this->validate(Arr::only($this->rules(), 'name'));

        $sameName = $validated['name'] === $entry->name
            ? null
            : MergeListEntry::sameName($this->mergeCandidates($entry)->get(['id', 'name']), $validated['name']);

        if ($sameName !== null) {
            $this->mergingIntoId = $sameName->id;

            return;
        }

        $entry->update($validated);

        $this->closeRename();
    }

    /**
     * Merge the entry being renamed into the entry that has the new name: its bets use
     * that entry instead, and it is deleted. Any other target is "not found".
     */
    public function merge(MergeListEntry $mergeListEntry): void
    {
        $merged = $this->findEntry($this->renamingId ?? 0, 'delete');
        $kept = $this->mergeCandidates($merged)->findOrFail($this->mergingIntoId ?? 0);

        $this->authorize('update', $kept);

        $mergeListEntry->handle($merged, $kept);

        $this->closeRename();
    }

    /**
     * Delete one of the user's entries. A tag is taken off its bets, deleted ones too,
     * and the bets are kept. Any other entry is deleted only while nothing uses it, and
     * deleted bets that use it are deleted for good with it (the confirmation says how
     * many).
     */
    public function delete(int $id, DeleteTag $deleteTag): void
    {
        $entry = $this->findEntry($id, 'delete');
        $user = $this->user();

        $this->resetValidation();

        if ($entry instanceof Tag) {
            $deleteTag->handle($entry);

            return;
        }

        if ($entry->isInUse()) {
            $this->addError('delete', "“{$entry->name}” is in use, so it can’t be deleted.");

            return;
        }

        $deletedBetIds = $this->listType()->deletedBetIds($user)[$entry->id] ?? [];

        DB::transaction(function () use ($user, $deletedBetIds, $entry): void {
            $user->bets()->onlyTrashed()->whereKey($deletedBetIds)->forceDelete();
            $entry->delete();
        });
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        $name = ['required', 'string', 'max:255', ListName::rule()];

        return ['name' => $name, 'newName' => $name];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return ['name.required' => 'Enter the name.', 'newName.required' => 'Enter the name.'];
    }

    protected function normalizeField(string $name): void
    {
        if ($name === 'name' || $name === 'newName') {
            $this->{$name} = trim($this->{$name});
        }
    }

    public function render(): View
    {
        $type = $this->listType();
        $query = $type->entries($this->user());
        $deletedBetIds = $type->deletedBetIds($this->user());

        $term = $this->searchTerm();
        $total = $query->count();

        $entries = $query
            ->when($term !== '', fn ($query) => $query->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [LikePattern::contains($term)]))
            ->when($type->isPerSport(), fn ($query) => $query->with('sport'))
            ->when(
                $type->canDeleteInUse(),
                // What deleting each tag does: the bets it is on, as MergeListEntry::betsUsing() counts them.
                fn ($query) => $query->withCount([
                    'bets' => fn ($bets) => $bets->withTrashed(),
                    'bets as deleted_bets_count' => fn ($bets) => $bets->onlyTrashed(),
                ]),
                fn ($entries) => $entries->withExists($query->getRelated()::usageRelations()),
            )
            ->orderBy('name')
            ->get();

        return view('livewire.lists.index', [
            'types' => ListType::cases(),
            'type' => $type,
            'groups' => $this->groupBySport($type, $entries),
            'term' => $term,
            'total' => $total,
            'shown' => $entries->count(),
            'mergeHint' => $this->mergeHint($type, $entries->firstWhere('id', $this->renamingId)),
            'merge' => $this->mergeSummary($deletedBetIds),
            'deleteWarnings' => $type->canDeleteInUse()
                ? $this->tagDeleteWarnings($entries)
                : $this->deletedBetWarnings($deletedBetIds),
        ]);
    }

    /**
     * For the Tags tab (ListType::canDeleteInUse()): what deleting each tag
     * that is on bets does, by tag id, e.g. "“Value” is on 42 bets (3 of them recently
     * deleted). Deleting it removes it from those bets. …". The entries carry
     * `bets_count` (deleted bets included) and `deleted_bets_count`.
     *
     * @template TEntry of Model
     *
     * @param  Collection<int, TEntry>  $entries
     * @return array<int, string>
     */
    private function tagDeleteWarnings(Collection $entries): array
    {
        $warnings = [];

        foreach ($entries as $entry) {
            $bets = (int) $entry->getAttribute('bets_count');

            if ($bets === 0) {
                continue;
            }

            $on = $this->betsPhrase($bets, (int) $entry->getAttribute('deleted_bets_count'));
            $those = $bets === 1 ? 'that bet' : 'those bets';

            $warnings[$entry->getKey()] = "“{$entry->getAttribute('name')}” is on {$on}. Deleting it removes it from {$those}. Statistics by tag and bets-list filters on it will no longer show it.";
        }

        return $warnings;
    }

    /**
     * For the other lists: the deleted bets that are deleted for good with each entry.
     *
     * @param  array<int, list<int>>  $deletedBetIds  ListType::deletedBetIds()
     * @return array<int, string>
     */
    private function deletedBetWarnings(array $deletedBetIds): array
    {
        return array_map(fn (array $betIds): string => count($betIds) === 1
            ? 'A recently deleted bet uses it and is deleted for good too.'
            : count($betIds).' recently deleted bets use it and are deleted for good too.', $deletedBetIds);
    }

    /**
     * E.g. "1 bet", "42 bets (3 of them recently deleted)", "2 recently deleted bets".
     */
    private function betsPhrase(int $bets, int $deletedBets): string
    {
        $noun = Str::plural('bet', $bets);

        return match ($deletedBets) {
            0 => "{$bets} {$noun}",
            $bets => "{$bets} recently deleted {$noun}",
            default => "{$bets} {$noun} ({$deletedBets} of them recently deleted)",
        };
    }

    /**
     * The search, trimmed and cut to MAX_SEARCH_LENGTH.
     */
    private function searchTerm(): string
    {
        return trim(mb_substr($this->search, 0, self::MAX_SEARCH_LENGTH));
    }

    /**
     * Competitions and teams under a heading per sport (sorted by sport); other lists
     * as one group without a heading.
     *
     * @template TEntry of Model
     *
     * @param  Collection<int, TEntry>  $entries
     * @return Collection<string, Collection<int, TEntry>>
     */
    private function groupBySport(ListType $type, Collection $entries): Collection
    {
        if (! $type->isPerSport()) {
            return collect(['' => $entries]);
        }

        return $entries
            ->groupBy(fn (Model $entry): string => $entry instanceof Competition || $entry instanceof Team ? $entry->sport->name : '')
            ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE);
    }

    /**
     * Under the name in the rename dialog: renaming to another entry's name merges them.
     */
    private function mergeHint(ListType $type, ?Model $renamed): string
    {
        $singular = $type->singular();
        $sport = $renamed instanceof Competition || $renamed instanceof Team ? " in {$renamed->sport->name}" : '';

        return "To merge it into another {$singular}{$sport}, type that {$singular}’s name.";
    }

    /**
     * The confirmation step of the rename dialog when the new name is another entry's:
     * what merging the entry being renamed into that one does. Null otherwise, also when
     * either entry is gone (e.g. merged in another tab): merge() then says "not found".
     *
     * @param  array<int, list<int>>  $deletedBetIds  ListType::deletedBetIds()
     * @return array{title: string, effects: list<string>}|null
     */
    private function mergeSummary(array $deletedBetIds): ?array
    {
        if (! $this->showRename || $this->renamingId === null || $this->mergingIntoId === null) {
            return null;
        }

        $merged = $this->listType()->entries($this->user())->find($this->renamingId);
        $kept = $merged === null ? null : $this->mergeCandidates($merged)->find($this->mergingIntoId);

        if ($merged === null || $kept === null) {
            return null;
        }

        $bets = MergeListEntry::betsUsing($merged)->count();
        $deletedBets = count($deletedBetIds[$merged->id] ?? []);
        $effects = [];

        if ($bets === 0) {
            $effects[] = "No bets use “{$merged->name}”.";
        } else {
            $effects[] = $bets === 1
                ? "{$this->betsPhrase($bets, $deletedBets)} uses “{$merged->name}”. It will use “{$kept->name}” instead."
                : "{$this->betsPhrase($bets, $deletedBets)} use “{$merged->name}”. They will use “{$kept->name}” instead.";
        }

        if ($merged instanceof Sport) {
            $competitions = $merged->competitions()->count();
            $teams = $merged->teams()->count();
            $moved = array_filter([$this->countOf($competitions, 'competition'), $this->countOf($teams, 'team')]);

            if ($moved !== []) {
                $verb = $competitions + $teams === 1 ? 'moves' : 'move';
                $effects[] = 'Its '.implode(' and ', $moved)." {$verb} to “{$kept->name}”. Any with the same name as one already there are merged into it.";
            }
        }

        $effects[] = "“{$merged->name}” is then removed from your {$this->listType()->value}. This can’t be undone.";

        return [
            'title' => "Merge “{$merged->name}” into “{$kept->name}”?",
            'effects' => $effects,
        ];
    }

    /**
     * E.g. "1 team", "12 teams"; null for none.
     */
    private function countOf(int $count, string $singular): ?string
    {
        return $count === 0 ? null : $count.' '.Str::plural($singular, $count);
    }

    private function closeRename(): void
    {
        $this->reset('showRename', 'renamingId', 'mergingIntoId');
    }

    /**
     * The entries an entry can be merged into: the others in its list, and for
     * competitions and teams only those of its sport.
     *
     * @return HasMany<Sport, User>|HasMany<Competition, User>|HasMany<Team, User>|HasMany<Market, User>|HasMany<Tipster, User>|HasMany<Tag, User>
     */
    private function mergeCandidates(Sport|Competition|Team|Market|Tipster|Tag $entry): HasMany
    {
        $candidates = $this->listType()->entries($this->user())->whereKeyNot($entry->id);

        if ($entry instanceof Competition || $entry instanceof Team) {
            $candidates->where('sport_id', $entry->sport_id);
        }

        return $candidates;
    }

    /**
     * One of the current user's entries in the open list; another user's is "not found".
     */
    private function findEntry(int $id, string $ability): Sport|Competition|Team|Market|Tipster|Tag
    {
        $entry = $this->listType()->entries($this->user())->findOrFail($id);

        $this->authorize($ability, $entry);

        return $entry;
    }

    /**
     * The open list; an unknown value in the URL falls back to sports.
     */
    private function listType(): ListType
    {
        return ListType::tryFrom($this->list) ?? ListType::Sports;
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
