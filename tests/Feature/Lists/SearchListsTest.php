<?php

namespace Tests\Feature\Lists;

use App\Livewire\Lists\Index;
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

class SearchListsTest extends TestCase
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
    public function test_every_list_filters_by_name_anywhere_in_it_ignoring_case(string $list): void
    {
        $user = User::factory()->create();
        $sport = Sport::factory()->for($user)->create(['name' => 'Football']);
        $this->entry($list, $sport, 'Manchester United');
        $this->entry($list, $sport, 'Real Madrid');
        $this->entry($list, $sport, 'Bayern Munich');
        $this->actingAs($user);

        Livewire::test(Index::class, ['list' => $list])
            ->set('search', 'CHEST')
            ->assertSee('Manchester United')
            ->assertDontSee('Real Madrid')
            ->assertDontSee('Bayern Munich')
            ->assertSee('1 of '.($list === 'sports' ? 4 : 3))
            ->set('search', 'ad')
            ->assertSee('Real Madrid')
            ->assertDontSee('Manchester United');
    }

    #[DataProvider('lists')]
    public function test_wildcard_characters_in_the_search_match_themselves(string $list): void
    {
        $user = User::factory()->create();
        $sport = Sport::factory()->for($user)->create(['name' => 'Football']);
        $this->entry($list, $sport, '100% Sure');
        $this->entry($list, $sport, 'Under_Dogs');
        $this->entry($list, $sport, 'Hot!Tip');
        $this->entry($list, $sport, 'Plain Name');
        $this->actingAs($user);

        Livewire::test(Index::class, ['list' => $list])
            ->set('search', '%')
            ->assertSee('100% Sure')
            ->assertDontSee('Under_Dogs')
            ->assertDontSee('Plain Name')
            ->set('search', '_')
            ->assertSee('Under_Dogs')
            ->assertDontSee('100% Sure')
            ->assertDontSee('Plain Name')
            ->set('search', '!')
            ->assertSee('Hot!Tip')
            ->assertDontSee('Plain Name')
            ->set('search', 'n_m')
            ->assertSee('No '.$list.' match ‘n_m’');
    }

    #[DataProvider('lists')]
    public function test_another_users_entries_never_match(string $list): void
    {
        $user = User::factory()->create();
        $sport = Sport::factory()->for($user)->create(['name' => 'Football']);
        $this->entry($list, $sport, 'Mine Alpha');
        $otherSport = Sport::factory()->for(User::factory()->create())->create(['name' => 'Rugby']);
        $this->entry($list, $otherSport, 'Theirs Alpha');
        $this->actingAs($user);

        Livewire::test(Index::class, ['list' => $list])
            ->set('search', 'alpha')
            ->assertSee('Mine Alpha')
            ->assertDontSee('Theirs Alpha')
            ->set('search', 'theirs')
            ->assertSee('No '.$list.' match ‘theirs’');
    }

    public function test_it_shows_how_many_match_and_an_empty_state_when_none_do(): void
    {
        $user = User::factory()->create();
        $sport = Sport::factory()->for($user)->create(['name' => 'Football']);
        $this->entry('teams', $sport, 'Arsenal');
        $this->entry('teams', $sport, 'Aston Villa');
        $this->entry('teams', $sport, 'Chelsea');
        $this->actingAs($user);

        $component = Livewire::test(Index::class, ['list' => 'teams'])
            ->assertDontSee('of 3')
            ->set('search', 'a')
            ->assertSee('3 of 3')
            ->set('search', 'ars')
            ->assertSee('1 of 3')
            ->set('search', 'zzz')
            ->assertSee('0 of 3')
            ->assertSee('No teams match ‘zzz’');

        // The term is shown as text, never as markup.
        $component->set('search', '<b>x</b>')->assertDontSee('<b>x</b>', false);
    }

    public function test_a_blank_search_shows_everything(): void
    {
        $user = User::factory()->create();
        Sport::factory()->for($user)->create(['name' => 'Football']);
        Sport::factory()->for($user)->create(['name' => 'Tennis']);
        $this->actingAs($user);

        Livewire::test(Index::class)
            ->set('search', '   ')
            ->assertSee('Football')
            ->assertSee('Tennis')
            ->assertDontSee('2 of 2')
            ->assertDontSee('0 of 2');
    }

    public function test_competitions_and_teams_stay_grouped_by_sport_and_a_sport_without_matches_is_hidden(): void
    {
        $user = User::factory()->create();
        $football = Sport::factory()->for($user)->create(['name' => 'Football']);
        $tennis = Sport::factory()->for($user)->create(['name' => 'Tennis']);
        $handball = Sport::factory()->for($user)->create(['name' => 'Handball']);
        Team::factory()->forSport($football)->create(['name' => 'Rovers FC']);
        Team::factory()->forSport($tennis)->create(['name' => 'Rovers TC']);
        Team::factory()->forSport($handball)->create(['name' => 'Wolves']);
        $this->actingAs($user);

        Livewire::test(Index::class, ['list' => 'teams'])
            ->set('search', 'rovers')
            ->assertSeeInOrder(['Football', 'Rovers FC', 'Tennis', 'Rovers TC'])
            ->assertDontSee('Handball')
            ->assertDontSee('Wolves');
    }

    public function test_the_search_is_kept_in_the_url_and_when_switching_tabs(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::withQueryParams(['list' => 'tags', 'search' => 'val'])
            ->test(Index::class)
            ->assertSet('list', 'tags')
            ->assertSet('search', 'val')
            ->set('list', 'markets')
            ->assertSet('search', 'val');

        Tag::factory()->for($user)->create(['name' => 'Value']);
        Tag::factory()->for($user)->create(['name' => 'Banker']);

        $this->get(route('lists.index', ['list' => 'tags', 'search' => 'val']))
            ->assertOk()
            ->assertSee('Value')
            ->assertDontSee('Banker')
            ->assertSee('1 of 2');
    }

    public function test_the_search_field_is_hidden_while_the_list_is_empty(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(Index::class, ['list' => 'tags'])
            ->assertSee('No tags yet')
            ->assertDontSeeHtml('aria-label="Search tags"');
    }

    public function test_entries_found_by_the_search_can_still_be_renamed_and_deleted(): void
    {
        $user = User::factory()->create();
        $tag = Tag::factory()->for($user)->create(['name' => 'Value']);
        Tag::factory()->for($user)->create(['name' => 'Banker']);
        $this->actingAs($user);

        Livewire::test(Index::class, ['list' => 'tags'])
            ->set('search', 'val')
            ->call('rename', $tag->id)
            ->set('name', 'Value bet')
            ->call('save')
            ->assertSee('Value bet')
            ->call('delete', $tag->id)
            ->assertSee('No tags match ‘val’');

        $this->assertModelMissing($tag);
    }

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
}
