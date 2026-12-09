<?php

namespace App\Domain\Lists;

use App\Models\Tag;
use Illuminate\Support\Facades\DB;

/**
 * Delete a tag, also while bets use it: tags are labels, so the tag is taken off every
 * bet that has it (deleted bets too) and the bets are otherwise kept as they are. Unlike
 * the other lists, deleting a tag never deletes a deleted bet for good: restoring one
 * just brings it back without the tag.
 */
final class DeleteTag
{
    public function handle(Tag $tag): void
    {
        DB::transaction(function () use ($tag): void {
            $tag->bets()->detach();
            $tag->delete();
        });
    }
}
