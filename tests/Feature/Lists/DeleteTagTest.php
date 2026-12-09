<?php

namespace Tests\Feature\Lists;

use App\Domain\Lists\DeleteTag;
use App\Models\Bet;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeleteTagTest extends TestCase
{
    use RefreshDatabase;

    public function test_bets_and_deleted_bets_lose_the_tag_and_are_otherwise_unchanged(): void
    {
        $user = User::factory()->create();
        $value = Tag::factory()->for($user)->create(['name' => 'Value']);
        $live = Tag::factory()->for($user)->create(['name' => 'Live']);
        $bet = Bet::factory()->for($user)->create();
        $bet->tags()->attach([$value->id, $live->id]);
        $deleted = Bet::factory()->for($user)->create();
        $deleted->tags()->attach($value);
        $deleted->delete();
        $before = Bet::withTrashed()->whereKey([$bet->id, $deleted->id])->get()->keyBy('id')->map->getAttributes();

        $this->travel(5)->minutes();
        app(DeleteTag::class)->handle($value);

        $this->assertModelMissing($value);
        $this->assertSame([$live->id], $bet->tags()->pluck('tags.id')->all());
        $this->assertSame([], $deleted->tags()->pluck('tags.id')->all());
        $this->assertSoftDeleted($deleted);
        $this->assertEquals($before, Bet::withTrashed()->whereKey([$bet->id, $deleted->id])->get()->keyBy('id')->map->getAttributes());
    }

    public function test_an_unused_tag_is_deleted(): void
    {
        $tag = Tag::factory()->create();

        app(DeleteTag::class)->handle($tag);

        $this->assertModelMissing($tag);
    }

    public function test_other_tags_and_other_users_bets_are_left_alone(): void
    {
        $tag = Tag::factory()->create();
        $theirTag = Tag::factory()->create(['name' => $tag->name]);
        $theirBet = Bet::factory()->for($theirTag->user)->create();
        $theirBet->tags()->attach($theirTag);

        app(DeleteTag::class)->handle($tag);

        $this->assertModelExists($theirTag);
        $this->assertSame([$theirTag->id], $theirBet->tags()->pluck('tags.id')->all());
    }
}
