<?php

namespace Tests\Feature\Lists;

use App\Livewire\Lists\Index;
use App\Models\Bet;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tags can be deleted on the Lists page while bets use them (4.12): the tag is taken off
 * its bets, deleted bets included, and the bets are kept.
 */
class DeleteTagsOnListsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_a_tag_in_use_is_deleted_and_taken_off_its_bets(): void
    {
        $value = Tag::factory()->for($this->user)->create(['name' => 'Value']);
        $live = Tag::factory()->for($this->user)->create(['name' => 'Live']);
        $bet = $this->betTagged($value, $live);
        $deleted = $this->betTagged($value);
        $deleted->delete();
        $this->actingAs($this->user);

        Livewire::test(Index::class, ['list' => 'tags'])
            ->assertDontSee('In use')
            ->assertSeeHtml('wire:click="delete('.$value->id.')"')
            ->call('delete', $value->id)
            ->assertHasNoErrors()
            ->assertDontSee('Value')
            ->assertSee('Live');

        $this->assertModelMissing($value);
        $this->assertSame([$live->id], $bet->tags()->pluck('tags.id')->all());
        $this->assertSame([], $deleted->tags()->pluck('tags.id')->all());
        $this->assertNotSoftDeleted($bet);
        $this->assertSoftDeleted($deleted);
    }

    public function test_the_confirmation_says_how_many_bets_lose_the_tag(): void
    {
        $value = Tag::factory()->for($this->user)->create(['name' => 'Value']);
        $this->betTagged($value);
        $this->betTagged($value);
        $this->betTagged($value)->delete();
        $this->actingAs($this->user);

        Livewire::test(Index::class, ['list' => 'tags'])->assertSeeHtml([
            'data-confirm-title="Delete “Value”?"',
            'data-confirm="“Value” is on 3 bets (1 of them recently deleted). Deleting it removes it from those bets. Statistics by tag and bets-list filters on it will no longer show it. This can’t be undone."',
            'data-confirm-danger',
        ]);
    }

    public function test_the_confirmation_reads_well_for_one_bet_and_for_deleted_bets_only(): void
    {
        $single = Tag::factory()->for($this->user)->create(['name' => 'Single']);
        $this->betTagged($single);
        $gone = Tag::factory()->for($this->user)->create(['name' => 'Gone']);
        $this->betTagged($gone)->delete();
        $this->betTagged($gone)->delete();
        Tag::factory()->for($this->user)->create(['name' => 'Unused']);
        $this->actingAs($this->user);

        Livewire::test(Index::class, ['list' => 'tags'])->assertSeeHtml([
            'data-confirm="“Single” is on 1 bet. Deleting it removes it from that bet. Statistics by tag and bets-list filters on it will no longer show it. This can’t be undone."',
            'data-confirm="“Gone” is on 2 recently deleted bets. Deleting it removes it from those bets. Statistics by tag and bets-list filters on it will no longer show it. This can’t be undone."',
            'data-confirm="This can’t be undone."',
        ]);
    }

    public function test_the_note_below_the_tags_says_deleting_keeps_the_bets(): void
    {
        Tag::factory()->for($this->user)->create();
        $this->actingAs($this->user);

        Livewire::test(Index::class, ['list' => 'tags'])
            ->assertSee('Deleting a tag takes it off its bets; the bets are kept.')
            ->assertDontSee('Only entries that nothing uses can be deleted.');
    }

    public function test_another_users_tag_in_use_cannot_be_deleted(): void
    {
        $theirs = Tag::factory()->create();
        $bet = Bet::factory()->for($theirs->user)->create();
        $bet->tags()->attach($theirs);
        $this->actingAs($this->user);

        Livewire::test(Index::class, ['list' => 'tags'])
            ->call('delete', $theirs->id)
            ->assertNotFound();

        $this->assertModelExists($theirs);
        $this->assertSame([$theirs->id], $bet->tags()->pluck('tags.id')->all());
    }

    private function betTagged(Tag ...$tags): Bet
    {
        $bet = Bet::factory()->for($this->user)->create();
        $bet->tags()->attach(array_map(fn (Tag $tag): int => $tag->id, $tags));

        return $bet;
    }
}
