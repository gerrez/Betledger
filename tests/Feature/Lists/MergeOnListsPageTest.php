<?php

namespace Tests\Feature\Lists;

use App\Domain\Lists\MergeListEntry;
use App\Livewire\Lists\Index;
use App\Models\Bet;
use App\Models\Competition;
use App\Models\Market;
use App\Models\Sport;
use App\Models\Tag;
use App\Models\Team;
use App\Models\Tipster;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MergeOnListsPageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function lists(): array
    {
        return [
            'sports' => ['sports'],
            'competitions' => ['competitions'],
            'teams' => ['teams'],
            'markets' => ['markets'],
            'tipsters' => ['tipsters'],
            'tags' => ['tags'],
        ];
    }

    #[DataProvider('lists')]
    public function test_renaming_an_entry_to_another_entrys_name_merges_them_after_confirming(string $list): void
    {
        $user = User::factory()->create();
        $sport = Sport::factory()->for($user)->create(['name' => 'Football']);
        $merged = $this->entry($list, $sport, 'Man Utd');
        $kept = $this->entry($list, $sport, 'Manchester United');
        $bet = Bet::factory()->for($user)->create();
        $this->use($bet, $merged);
        $this->actingAs($user);

        $component = Livewire::test(Index::class, ['list' => $list])
            ->call('rename', $merged->id)
            ->set('name', 'manchester united')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('mergingIntoId', $kept->id)
            ->assertSee('Merge “Man Utd” into “Manchester United”?')
            ->assertSee('1 bet uses “Man Utd”. It will use “Manchester United” instead.')
            ->assertSee("“Man Utd” is then removed from your {$list}. This can’t be undone.");

        $this->assertModelExists($merged);
        $this->assertSame('Man Utd', $merged->refresh()->name);

        $component->call('merge')
            ->assertSet('showRename', false)
            ->assertSet('mergingIntoId', null)
            ->assertDontSee('Man Utd');

        $this->assertModelMissing($merged);
        $this->assertSame('Manchester United', $kept->refresh()->name);
        $this->assertTrue(MergeListEntry::betsUsing($kept)->whereKey($bet->id)->exists());
    }

    public function test_going_back_from_the_merge_step_keeps_the_typed_name(): void
    {
        $user = User::factory()->create();
        Tag::factory()->for($user)->create(['name' => 'Value']);
        $tag = Tag::factory()->for($user)->create(['name' => 'Valu']);
        $this->actingAs($user);

        Livewire::test(Index::class, ['list' => 'tags'])
            ->call('rename', $tag->id)
            ->set('name', 'Value')
            ->call('save')
            ->assertSee('Merge “Valu” into “Value”?')
            ->set('mergingIntoId', null)
            ->assertSet('showRename', true)
            ->assertSet('name', 'Value')
            ->assertSee('To merge it into another tag, type that tag’s name.')
            ->set('name', 'Value bets')
            ->call('save')
            ->assertSet('showRename', false);

        $this->assertSame('Value bets', $tag->refresh()->name);
    }

    public function test_the_merge_step_counts_deleted_bets_and_says_when_no_bet_uses_the_entry(): void
    {
        $user = User::factory()->create();
        $kept = Tipster::factory()->for($user)->create(['name' => 'Model A']);
        $merged = Tipster::factory()->for($user)->create(['name' => 'model a']);
        $unused = Tipster::factory()->for($user)->create(['name' => 'Model B']);
        Bet::factory()->for($user)->count(2)->create(['tipster_id' => $merged->id]);
        Bet::factory()->for($user)->create(['tipster_id' => $merged->id])->delete();
        $this->actingAs($user);

        Livewire::test(Index::class, ['list' => 'tipsters'])
            ->call('rename', $merged->id)
            ->set('name', 'Model A')
            ->call('save')
            ->assertSee('3 bets (1 of them recently deleted) use “model a”. They will use “Model A” instead.')
            ->call('rename', $unused->id)
            ->set('name', 'MODEL A')
            ->call('save')
            ->assertSee('No bets use “Model B”.');

        $this->assertModelExists($merged);
        $this->assertModelExists($kept);
    }

    public function test_the_merge_step_says_a_sports_competitions_and_teams_move(): void
    {
        $user = User::factory()->create();
        Sport::factory()->for($user)->create(['name' => 'Football']);
        $soccer = Sport::factory()->for($user)->create(['name' => 'Soccer']);
        Competition::factory()->forSport($soccer)->create();
        Team::factory()->forSport($soccer)->count(2)->create();
        $this->actingAs($user);

        Livewire::test(Index::class)
            ->call('rename', $soccer->id)
            ->set('name', 'Football')
            ->call('save')
            ->assertSee('Its 1 competition and 2 teams move to “Football”. Any with the same name as one already there are merged into it.');
    }

    public function test_teams_are_merged_only_with_teams_of_the_same_sport(): void
    {
        $user = User::factory()->create();
        $football = Sport::factory()->for($user)->create(['name' => 'Football']);
        $basketball = Sport::factory()->for($user)->create(['name' => 'Basketball']);
        $barcelona = Team::factory()->forSport($football)->create(['name' => 'Barcelona']);
        Team::factory()->forSport($basketball)->create(['name' => 'Real Madrid']);
        $team = Team::factory()->forSport($football)->create(['name' => 'Barca']);
        $this->actingAs($user);

        Livewire::test(Index::class, ['list' => 'teams'])
            ->call('rename', $team->id)
            ->assertSee('To merge it into another team in Football, type that team’s name.')
            ->set('name', 'Barcelona')
            ->call('save')
            ->assertSet('mergingIntoId', $barcelona->id)
            ->set('mergingIntoId', null)
            ->set('name', 'Real Madrid')
            ->call('save')
            ->assertSet('mergingIntoId', null)
            ->assertSet('showRename', false);

        $this->assertSame('Real Madrid', $team->refresh()->name);
    }

    public function test_saving_an_unchanged_name_never_asks_to_merge(): void
    {
        $user = User::factory()->create();
        Market::factory()->for($user)->create(['name' => 'over/under']);
        $market = Market::factory()->for($user)->create(['name' => 'Over/Under']);
        $this->actingAs($user);

        Livewire::test(Index::class, ['list' => 'markets'])
            ->call('rename', $market->id)
            ->call('save')
            ->assertSet('mergingIntoId', null)
            ->assertSet('showRename', false);

        $this->assertModelExists($market);
    }

    public function test_renaming_to_the_name_of_another_users_entry_just_renames(): void
    {
        $user = User::factory()->create();
        Tag::factory()->create(['name' => 'Value']);
        $tag = Tag::factory()->for($user)->create(['name' => 'Valu']);
        $this->actingAs($user);

        Livewire::test(Index::class, ['list' => 'tags'])
            ->call('rename', $tag->id)
            ->set('name', 'Value')
            ->call('save')
            ->assertSet('mergingIntoId', null)
            ->assertSet('showRename', false);

        $this->assertSame('Value', $tag->refresh()->name);
    }

    #[DataProvider('lists')]
    public function test_users_cannot_merge_another_users_entry(string $list): void
    {
        $user = User::factory()->create();
        $theirs = $this->entry($list, Sport::factory()->create(), 'Theirs');
        $mine = $this->entry($list, Sport::factory()->for($user)->create(), 'Mine');
        $this->actingAs($user);

        Livewire::test(Index::class, ['list' => $list])
            ->set('renamingId', $theirs->id)
            ->set('mergingIntoId', $mine->id)
            ->call('merge')
            ->assertNotFound();

        $this->assertModelExists($theirs);
    }

    #[DataProvider('lists')]
    public function test_users_cannot_merge_into_another_users_entry(string $list): void
    {
        $user = User::factory()->create();
        $theirs = $this->entry($list, Sport::factory()->create(), 'Theirs');
        $mine = $this->entry($list, Sport::factory()->for($user)->create(), 'Mine');
        $this->actingAs($user);

        Livewire::test(Index::class, ['list' => $list])
            ->call('rename', $mine->id)
            ->set('mergingIntoId', $theirs->id)
            ->call('merge')
            ->assertNotFound();

        $this->assertModelExists($mine);
    }

    public function test_a_team_cannot_be_merged_into_a_team_of_another_sport(): void
    {
        $user = User::factory()->create();
        $merged = Team::factory()->forSport(Sport::factory()->for($user)->create())->create();
        $kept = Team::factory()->forSport(Sport::factory()->for($user)->create())->create();
        $this->actingAs($user);

        Livewire::test(Index::class, ['list' => 'teams'])
            ->call('rename', $merged->id)
            ->set('mergingIntoId', $kept->id)
            ->call('merge')
            ->assertNotFound();

        $this->assertModelExists($merged);
    }

    public function test_switching_lists_abandons_a_merge(): void
    {
        $user = User::factory()->create();
        Tag::factory()->for($user)->create(['name' => 'Value']);
        $tag = Tag::factory()->for($user)->create(['name' => 'Valu']);
        $this->actingAs($user);

        Livewire::test(Index::class, ['list' => 'tags'])
            ->call('rename', $tag->id)
            ->set('name', 'Value')
            ->call('save')
            ->set('list', 'sports')
            ->assertSet('mergingIntoId', null)
            ->assertSet('showRename', false);
    }

    /**
     * An entry of the list; competitions and teams in the sport, the others for its owner.
     */
    private function entry(string $list, Sport $sport, string $name): Sport|Competition|Team|Market|Tipster|Tag
    {
        $attributes = ['name' => $name];

        return match ($list) {
            'sports' => Sport::factory()->for($sport->user)->create($attributes),
            'competitions' => Competition::factory()->forSport($sport)->create($attributes),
            'teams' => Team::factory()->forSport($sport)->create($attributes),
            'markets' => Market::factory()->for($sport->user)->create($attributes),
            'tipsters' => Tipster::factory()->for($sport->user)->create($attributes),
            'tags' => Tag::factory()->for($sport->user)->create($attributes),
        };
    }

    /**
     * Make the bet (with a single selection) use the entry.
     */
    private function use(Bet $bet, Sport|Competition|Team|Market|Tipster|Tag $entry): void
    {
        $selection = $bet->selections()->firstOrFail();

        match (true) {
            $entry instanceof Sport => $selection->update(['sport_id' => $entry->id]),
            $entry instanceof Competition => $selection->update(['sport_id' => $entry->sport_id, 'competition_id' => $entry->id]),
            $entry instanceof Team => $selection->teams()->attach($entry),
            $entry instanceof Market => $selection->update(['market_id' => $entry->id]),
            $entry instanceof Tipster => $bet->update(['tipster_id' => $entry->id]),
            $entry instanceof Tag => $bet->tags()->attach($entry),
        };
    }
}
