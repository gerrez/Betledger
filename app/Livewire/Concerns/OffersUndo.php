<?php

namespace App\Livewire\Concerns;

use App\Domain\Bets\BulkBetActions;
use App\Livewire\Bets\Feedback;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

/**
 * For pages that show the feedback banner (`<x-feedback-banner>`): what the user's last
 * change did and its Undo. The banner comes from the page itself or, after a redirect,
 * from the previous page (Feedback::flash()). Undo only ever reaches the user's own bets,
 * through BulkBetActions, and undoing gives a banner of its own (undoing a delete of
 * a saved bet or an import can itself be undone).
 */
trait OffersUndo
{
    #[Locked]
    public ?Feedback $feedback = null;

    public function mountOffersUndo(): void
    {
        $this->feedback = Feedback::fromSession();
    }

    /**
     * Undo the change the banner reports, if it can be undone.
     */
    public function undoFeedback(BulkBetActions $actions): void
    {
        $feedback = $this->feedback;

        if ($feedback?->undo === null) {
            return;
        }

        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        $this->feedback = match ($feedback->undo) {
            Feedback::RESTORE => Feedback::restored($actions->restore($user, $feedback->betIds)),
            Feedback::DELETE => Feedback::deleted($actions->delete($user, $feedback->betIds)),
            Feedback::DELETE_IMPORT => Feedback::deleted($actions->delete(
                $user,
                array_values(array_map(intval(...), $user->bets()->where('import_batch', $feedback->importBatch)->pluck('id')->all())),
            )),
        };

        $this->afterUndo();
    }

    /**
     * Bring the page up to date after an Undo, which may have deleted or restored bets.
     */
    protected function afterUndo(): void {}
}
