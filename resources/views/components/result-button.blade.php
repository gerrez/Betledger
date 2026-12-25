{{-- One of a selection's result buttons, from BetDetail::resultButtons(). The pressed one is filled in its result's colour and has a check above its label, so it shows without relying on the border. `confirm` is the warning to confirm before the result changes, while the payout was entered by hand. --}}
@props([
    'button',
    'confirm' => null,
])

<button
    type="button"
    aria-pressed="{{ $button['isPressed'] ? 'true' : 'false' }}"
    @if ($confirm !== null && ! $button['isPressed']) data-confirm="{{ $confirm }}" data-confirm-title="Replace your payout?" data-confirm-button="Change result" @endif
    {{ $attributes->class([
        'flex h-11 flex-col items-center justify-center rounded-[10px] border text-[13px] leading-tight focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent',
        'border-profit-fill bg-profit-soft font-bold text-profit dark:bg-profit-fill/25' => $button['isPressed'] && $button['tone'] === 'won',
        'border-loss-fill bg-loss-soft font-bold text-loss dark:bg-loss-fill/25' => $button['isPressed'] && $button['tone'] === 'lost',
        'border-zinc-500 bg-zinc-200 font-bold text-ink dark:border-zinc-400 dark:bg-zinc-600' => $button['isPressed'] && $button['tone'] === 'void',
        'border-zinc-300 bg-surface font-semibold text-ink hover:border-accent dark:border-zinc-600' => ! $button['isPressed'],
    ]) }}
>
    @if ($button['isPressed'])
        <flux:icon.check variant="micro" class="size-3.5" />
    @endif
    {{ $button['label'] }}
</button>
