<?php

namespace App\Livewire\Bets;

use App\Domain\Navigation\ReturnTo;
use Livewire\Attributes\Locked;

/**
 * For the pages of one bet (its detail and its edit form): the page the user opened the
 * bet from, taken from the `back` URL parameter, which Back and the redirects after a
 * delete or a save return to. Without it, that is the bets list.
 */
trait ReturnsToList
{
    /**
     * The validated `back` URL, or empty. See ReturnTo.
     */
    #[Locked]
    public string $back = '';

    public function mountReturnsToList(): void
    {
        $this->back = ReturnTo::sanitize(request()->query(ReturnTo::PARAM)) ?? '';
    }

    /**
     * Where Back goes: the page the user came from, else the bets list.
     */
    protected function listUrl(): string
    {
        return $this->back !== '' ? $this->back : route('bets.index');
    }

    /**
     * The URL parameter that makes a page one step further on return to the same place.
     *
     * @return array<string, string>
     */
    protected function backQuery(): array
    {
        return $this->back !== '' ? [ReturnTo::PARAM => $this->back] : [];
    }
}
