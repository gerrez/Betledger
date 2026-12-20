{{--
    The banner for what the user's last change did (App\Livewire\Bets\Feedback), with View
    and Undo where they apply. Undo calls undoFeedback() on the page's component (see
    App\Livewire\Concerns\OffersUndo); undoing an import first asks, with the bulk-delete
    confirmation.
--}}
@props(['feedback'])

@if ($feedback !== null)
    <x-banner role="status" :message="$feedback->message" :note="$feedback->note" {{ $attributes }}>
        <x-slot:actions>
            @if ($feedback->viewUrl !== null)
                <x-banner.action :href="$feedback->viewUrl">View</x-banner.action>
            @endif

            @if ($feedback->undo === \App\Livewire\Bets\Feedback::DELETE_IMPORT)
                <x-banner.action
                    wire:click="undoFeedback"
                    data-confirm="You can restore them from Settings → Deleted bets for {{ \App\Models\Bet::DAYS_KEPT_DELETED }} days."
                    data-confirm-title="Delete {{ \App\Livewire\Bets\Feedback::betCount($feedback->count) }}?"
                    data-confirm-button="Delete {{ \App\Livewire\Bets\Feedback::betCount($feedback->count) }}"
                    data-confirm-danger
                >Undo this import</x-banner.action>
            @elseif ($feedback->undo !== null)
                <x-banner.action wire:click="undoFeedback">Undo</x-banner.action>
            @endif
        </x-slot:actions>
    </x-banner>
@endif
