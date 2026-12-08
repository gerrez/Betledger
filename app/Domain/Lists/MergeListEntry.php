<?php

namespace App\Domain\Lists;

use App\Models\Bet;
use App\Models\Competition;
use App\Models\Market;
use App\Models\Sport;
use App\Models\Tag;
use App\Models\Team;
use App\Models\Tipster;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Merge one list entry into another of the same list, e.g. two spellings of a team:
 * every bet and selection that uses the merged entry uses the kept one instead (deleted
 * bets too, so restoring one never brings the merged entry back), and the merged entry
 * is deleted. Merging a sport moves its competitions and teams to the kept sport; one
 * with the same name as an entry already there (ignoring case) is merged into it.
 */
final class MergeListEntry
{
    /**
     * @throws InvalidArgumentException when the two entries can't be merged: not the
     *                                  same list, owner or sport, or the same entry.
     */
    public function handle(Sport|Competition|Team|Market|Tipster|Tag $merged, Sport|Competition|Team|Market|Tipster|Tag $kept): void
    {
        self::ensureMergeable($merged, $kept);

        DB::transaction(function () use ($merged, $kept): void {
            if ($merged instanceof Sport && $kept instanceof Sport) {
                $this->mergeSport($merged, $kept);
            } elseif ($merged instanceof Competition && $kept instanceof Competition) {
                $this->mergeCompetition($merged, $kept);
            } elseif ($merged instanceof Team && $kept instanceof Team) {
                $this->mergeTeam($merged, $kept);
            } elseif ($merged instanceof Market && $kept instanceof Market) {
                $merged->user->selections()->where('market_id', $merged->id)->update(['market_id' => $kept->id]);
                $merged->delete();
            } elseif ($merged instanceof Tipster && $kept instanceof Tipster) {
                $merged->user->bets()->withTrashed()->where('tipster_id', $merged->id)->update(['tipster_id' => $kept->id]);
                $merged->delete();
            } elseif ($merged instanceof Tag && $kept instanceof Tag) {
                $this->movePivotRows('bet_tag', 'bet_id', 'tag_id', $merged->user_id, $merged->id, $kept->id);
                $merged->delete();
            }
        });
    }

    /**
     * The entry among $entries whose name is $name: the exact name if there is one, else
     * the first (oldest) with the name ignoring case, as the bet form matches names.
     *
     * @template TEntry of Sport|Competition|Team|Market|Tipster|Tag
     *
     * @param  iterable<TEntry>  $entries
     * @return TEntry|null
     */
    public static function sameName(iterable $entries, string $name): Sport|Competition|Team|Market|Tipster|Tag|null
    {
        $lowerName = mb_strtolower($name);
        $match = null;

        foreach ($entries as $entry) {
            if ($entry->name === $name) {
                return $entry;
            }

            if (mb_strtolower($entry->name) === $lowerName && ($match === null || $entry->id < $match->id)) {
                $match = $entry;
            }
        }

        return $match;
    }

    /**
     * The bets that use the entry, deleted bets included.
     *
     * @return HasMany<Bet, User>
     */
    public static function betsUsing(Sport|Competition|Team|Market|Tipster|Tag $entry): HasMany
    {
        $bets = $entry->user->bets()->withTrashed();

        return match (true) {
            $entry instanceof Sport => $bets->whereHas('selections', fn ($query) => $query->where('sport_id', $entry->id)),
            $entry instanceof Competition => $bets->whereHas('selections', fn ($query) => $query->where('competition_id', $entry->id)),
            $entry instanceof Team => $bets->whereHas('selections.teams', fn ($query) => $query->whereKey($entry->id)),
            $entry instanceof Market => $bets->whereHas('selections', fn ($query) => $query->where('market_id', $entry->id)),
            $entry instanceof Tipster => $bets->where('tipster_id', $entry->id),
            $entry instanceof Tag => $bets->whereHas('tags', fn ($query) => $query->whereKey($entry->id)),
        };
    }

    private static function ensureMergeable(Sport|Competition|Team|Market|Tipster|Tag $merged, Sport|Competition|Team|Market|Tipster|Tag $kept): void
    {
        if ($merged::class !== $kept::class) {
            throw new InvalidArgumentException('Only entries of the same list can be merged.');
        }

        if ($merged->user_id !== $kept->user_id) {
            throw new InvalidArgumentException('Only entries of the same user can be merged.');
        }

        if ($merged->is($kept)) {
            throw new InvalidArgumentException('An entry can’t be merged into itself.');
        }

        if (($merged instanceof Competition || $merged instanceof Team)
            && ($kept instanceof Competition || $kept instanceof Team)
            && $merged->sport_id !== $kept->sport_id) {
            throw new InvalidArgumentException('Competitions and teams can only be merged within their sport.');
        }
    }

    /**
     * Selections move to the kept sport, and so do competitions and teams, merged into one
     * of the kept sport's with the same name.
     */
    private function mergeSport(Sport $merged, Sport $kept): void
    {
        $merged->user->selections()->where('sport_id', $merged->id)->update(['sport_id' => $kept->id]);

        $keptCompetitions = $kept->competitions()->get();

        foreach ($merged->competitions()->get() as $competition) {
            $sameName = self::sameName($keptCompetitions, $competition->name);

            if ($sameName === null) {
                $competition->update(['sport_id' => $kept->id]);
            } else {
                $this->mergeCompetition($competition, $sameName);
            }
        }

        $keptTeams = $kept->teams()->get();

        foreach ($merged->teams()->get() as $team) {
            $sameName = self::sameName($keptTeams, $team->name);

            if ($sameName === null) {
                $team->update(['sport_id' => $kept->id]);
            } else {
                $this->mergeTeam($team, $sameName);
            }
        }

        $merged->delete();
    }

    private function mergeCompetition(Competition $merged, Competition $kept): void
    {
        $merged->user->selections()->where('competition_id', $merged->id)->update(['competition_id' => $kept->id]);
        $merged->delete();
    }

    private function mergeTeam(Team $merged, Team $kept): void
    {
        $this->movePivotRows('selection_team', 'selection_id', 'team_id', $merged->user_id, $merged->id, $kept->id);
        $merged->delete();
    }

    /**
     * Point a pivot's rows (bet_tag, selection_team) at the kept entry. A bet or selection
     * that already has both entries keeps its row for the kept one only.
     */
    private function movePivotRows(string $table, string $ownerColumn, string $entryColumn, int $userId, int $mergedId, int $keptId): void
    {
        DB::table($table)
            ->where('user_id', $userId)
            ->where($entryColumn, $mergedId)
            ->whereIn($ownerColumn, DB::table($table)->select($ownerColumn)->where('user_id', $userId)->where($entryColumn, $keptId))
            ->delete();

        DB::table($table)
            ->where('user_id', $userId)
            ->where($entryColumn, $mergedId)
            ->update([$entryColumn => $keptId]);
    }
}
