<?php

namespace Tests\Feature\Lists;

use App\Domain\Lists\MergeListEntry;
use App\Models\Bet;
use App\Models\Competition;
use App\Models\Market;
use App\Models\Selection;
use App\Models\Sport;
use App\Models\Tag;
use App\Models\Team;
use App\Models\Tipster;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class MergeListEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_merging_a_tag_moves_its_bets_to_the_kept_tag(): void
    {
        $user = User::factory()->create();
        $merged = Tag::factory()->for($user)->create(['name' => 'valu']);
        $kept = Tag::factory()->for($user)->create(['name' => 'Value']);
        $other = Tag::factory()->for($user)->create(['name' => 'Live']);
        $onlyMerged = Bet::factory()->for($user)->create();
        $onlyMerged->tags()->attach([$merged->id, $other->id]);
        $both = Bet::factory()->for($user)->create();
        $both->tags()->attach([$merged->id, $kept->id]);
        $deleted = Bet::factory()->for($user)->create();
        $deleted->tags()->attach($merged);
        $deleted->delete();

        $this->merge($merged, $kept);

        $this->assertModelMissing($merged);
        $this->assertEqualsCanonicalizing([$kept->id, $other->id], $onlyMerged->tags()->pluck('tags.id')->all());
        $this->assertSame([$kept->id], $both->tags()->pluck('tags.id')->all());
        $this->assertSame([$kept->id], $deleted->tags()->pluck('tags.id')->all());
    }

    public function test_merging_a_tipster_moves_its_bets_to_the_kept_tipster(): void
    {
        $user = User::factory()->create();
        $merged = Tipster::factory()->for($user)->create();
        $kept = Tipster::factory()->for($user)->create();
        $other = Tipster::factory()->for($user)->create();
        $bet = Bet::factory()->for($user)->create(['tipster_id' => $merged->id]);
        $deleted = Bet::factory()->for($user)->create(['tipster_id' => $merged->id]);
        $deleted->delete();
        $untouched = Bet::factory()->for($user)->create(['tipster_id' => $other->id]);

        $this->merge($merged, $kept);

        $this->assertModelMissing($merged);
        $this->assertSame($kept->id, $bet->refresh()->tipster_id);
        $this->assertSame($kept->id, $deleted->refresh()->tipster_id);
        $this->assertSame($other->id, $untouched->refresh()->tipster_id);
    }

    public function test_merging_a_market_moves_its_selections_to_the_kept_market(): void
    {
        $user = User::factory()->create();
        $merged = Market::factory()->for($user)->create();
        $kept = Market::factory()->for($user)->create();
        $selection = $this->selectionOf(Bet::factory()->for($user)->create(), ['market_id' => $merged->id]);
        $deleted = Bet::factory()->for($user)->create();
        $deletedSelection = $this->selectionOf($deleted, ['market_id' => $merged->id]);
        $deleted->delete();

        $this->merge($merged, $kept);

        $this->assertModelMissing($merged);
        $this->assertSame($kept->id, $selection->refresh()->market_id);
        $this->assertSame($kept->id, $deletedSelection->refresh()->market_id);
    }

    public function test_merging_a_competition_moves_its_selections_to_the_kept_competition(): void
    {
        $sport = Sport::factory()->create();
        $merged = Competition::factory()->forSport($sport)->create(['name' => 'EPL']);
        $kept = Competition::factory()->forSport($sport)->create(['name' => 'Premier League']);
        $selection = $this->selectionOf(Bet::factory()->for($sport->user)->create(), [
            'sport_id' => $sport->id,
            'competition_id' => $merged->id,
        ]);

        $this->merge($merged, $kept);

        $this->assertModelMissing($merged);
        $this->assertSame($kept->id, $selection->refresh()->competition_id);
    }

    public function test_merging_a_team_moves_its_selections_to_the_kept_team(): void
    {
        $sport = Sport::factory()->create();
        $user = $sport->user;
        $merged = Team::factory()->forSport($sport)->create(['name' => 'Man Utd']);
        $kept = Team::factory()->forSport($sport)->create(['name' => 'Manchester United']);
        $opponent = Team::factory()->forSport($sport)->create(['name' => 'Chelsea']);
        $selection = $this->selectionOf(Bet::factory()->for($user)->create(), ['sport_id' => $sport->id]);
        $selection->teams()->attach([$merged->id, $opponent->id]);
        $withBoth = $this->selectionOf(Bet::factory()->for($user)->create(), ['sport_id' => $sport->id]);
        $withBoth->teams()->attach([$merged->id, $kept->id]);
        $deleted = Bet::factory()->for($user)->create();
        $deletedSelection = $this->selectionOf($deleted, ['sport_id' => $sport->id]);
        $deletedSelection->teams()->attach($merged);
        $deleted->delete();

        $this->merge($merged, $kept);

        $this->assertModelMissing($merged);
        $this->assertEqualsCanonicalizing([$kept->id, $opponent->id], $selection->teams()->pluck('teams.id')->all());
        $this->assertSame([$kept->id], $withBoth->teams()->pluck('teams.id')->all());
        $this->assertSame([$kept->id], $deletedSelection->teams()->pluck('teams.id')->all());
    }

    public function test_merging_a_sport_moves_its_selections_competitions_and_teams(): void
    {
        $user = User::factory()->create();
        $merged = Sport::factory()->for($user)->create(['name' => 'Soccer']);
        $kept = Sport::factory()->for($user)->create(['name' => 'Football']);
        $movedCompetition = Competition::factory()->forSport($merged)->create(['name' => 'Serie A']);
        $movedTeam = Team::factory()->forSport($merged)->create(['name' => 'Juventus']);
        $selection = $this->selectionOf(Bet::factory()->for($user)->create(), [
            'sport_id' => $merged->id,
            'competition_id' => $movedCompetition->id,
        ]);
        $selection->teams()->attach($movedTeam);

        $this->merge($merged, $kept);

        $this->assertModelMissing($merged);
        $this->assertSame($kept->id, $selection->refresh()->sport_id);
        $this->assertSame($kept->id, $movedCompetition->refresh()->sport_id);
        $this->assertSame($kept->id, $movedTeam->refresh()->sport_id);
        $this->assertSame($movedCompetition->id, $selection->competition_id);
        $this->assertSame([$movedTeam->id], $selection->teams()->pluck('teams.id')->all());
    }

    public function test_merging_a_sport_merges_competitions_and_teams_with_the_same_name_ignoring_case(): void
    {
        $user = User::factory()->create();
        $merged = Sport::factory()->for($user)->create(['name' => 'Soccer']);
        $kept = Sport::factory()->for($user)->create(['name' => 'Football']);
        $mergedCompetition = Competition::factory()->forSport($merged)->create(['name' => 'premier league']);
        $keptCompetition = Competition::factory()->forSport($kept)->create(['name' => 'Premier League']);
        $mergedTeam = Team::factory()->forSport($merged)->create(['name' => 'Arsenal']);
        $keptTeam = Team::factory()->forSport($kept)->create(['name' => 'Arsenal']);
        $selection = $this->selectionOf(Bet::factory()->for($user)->create(), [
            'sport_id' => $merged->id,
            'competition_id' => $mergedCompetition->id,
        ]);
        $selection->teams()->attach($mergedTeam);

        $this->merge($merged, $kept);

        $this->assertModelMissing($mergedCompetition);
        $this->assertModelMissing($mergedTeam);
        $selection->refresh();
        $this->assertSame($kept->id, $selection->sport_id);
        $this->assertSame($keptCompetition->id, $selection->competition_id);
        $this->assertSame([$keptTeam->id], $selection->teams()->pluck('teams.id')->all());
        $this->assertSame(['Premier League'], $kept->competitions()->pluck('name')->all());
        $this->assertSame(['Arsenal'], $kept->teams()->pluck('name')->all());
    }

    public function test_competitions_and_teams_can_only_be_merged_within_their_sport(): void
    {
        $user = User::factory()->create();
        $football = Sport::factory()->for($user)->create();
        $basketball = Sport::factory()->for($user)->create();
        $merged = Team::factory()->forSport($football)->create();
        $kept = Team::factory()->forSport($basketball)->create();

        $this->expectException(InvalidArgumentException::class);

        $this->merge($merged, $kept);
    }

    public function test_entries_of_different_lists_cannot_be_merged(): void
    {
        $user = User::factory()->create();

        $this->expectException(InvalidArgumentException::class);

        $this->merge(Tag::factory()->for($user)->create(), Tipster::factory()->for($user)->create());
    }

    public function test_another_users_entry_cannot_be_merged(): void
    {
        $merged = Tag::factory()->create();
        $kept = Tag::factory()->create();
        $bet = Bet::factory()->for($merged->user)->create();
        $bet->tags()->attach($merged);

        try {
            $this->merge($merged, $kept);
            $this->fail('Merging into another user’s entry was not refused.');
        } catch (InvalidArgumentException) {
            $this->assertModelExists($merged);
            $this->assertSame([$merged->id], $bet->tags()->pluck('tags.id')->all());
        }
    }

    public function test_an_entry_cannot_be_merged_into_itself(): void
    {
        $tag = Tag::factory()->create();

        $this->expectException(InvalidArgumentException::class);

        $this->merge($tag, $tag);
    }

    public function test_the_same_name_prefers_an_exact_match_then_the_oldest_ignoring_case(): void
    {
        $user = User::factory()->create();
        $older = Tag::factory()->for($user)->create(['name' => 'VALUE']);
        $newer = Tag::factory()->for($user)->create(['name' => 'value']);
        $exact = Tag::factory()->for($user)->create(['name' => 'Value']);
        Tag::factory()->for($user)->create(['name' => 'Values']);

        $this->assertTrue($exact->is(MergeListEntry::sameName($user->tags()->get(), 'Value')));
        $this->assertTrue($older->is(MergeListEntry::sameName($user->tags()->whereKeyNot($exact->id)->get(), 'Value')));
        $this->assertTrue($newer->is(MergeListEntry::sameName($user->tags()->get(), 'value')));
        $this->assertNull(MergeListEntry::sameName($user->tags()->get(), 'Valu'));
    }

    public function test_bets_using_an_entry_include_deleted_bets_and_only_the_users_own(): void
    {
        $sport = Sport::factory()->create();
        $user = $sport->user;
        $team = Team::factory()->forSport($sport)->create();
        $this->selectionOf(Bet::factory()->for($user)->create(), ['sport_id' => $sport->id])->teams()->attach($team);
        $deleted = Bet::factory()->for($user)->create();
        $this->selectionOf($deleted, ['sport_id' => $sport->id])->teams()->attach($team);
        $deleted->delete();
        Bet::factory()->for($user)->create();
        Bet::factory()->create();

        $this->assertSame(2, MergeListEntry::betsUsing($team)->count());
        $this->assertSame(1, MergeListEntry::betsUsing($team)->onlyTrashed()->count());
        $this->assertSame(2, MergeListEntry::betsUsing($sport)->count());
    }

    private function merge(Sport|Competition|Team|Market|Tipster|Tag $merged, Sport|Competition|Team|Market|Tipster|Tag $kept): void
    {
        app(MergeListEntry::class)->handle($merged, $kept);
    }

    /**
     * The bet's (only) selection, with the given attributes.
     *
     * @param  array<string, int>  $attributes
     */
    private function selectionOf(Bet $bet, array $attributes): Selection
    {
        $selection = $bet->selections()->firstOrFail();
        $selection->update($attributes);

        return $selection;
    }
}
