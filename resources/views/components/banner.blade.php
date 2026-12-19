{{--
    The one feedback banner, "What happened · Undo": a heading, an optional note (a string
    or a slot) and actions on the right (<x-banner.action>, e.g. View and Undo). Used after
    a change on any page (<x-feedback-banner>) and on a bet card right after settling it.
    Tones: success (a change on the page), profit, loss and even (a settled result).
--}}
@props(['message', 'note' => null, 'tone' => 'success'])

<div {{ $attributes->class([
    'flex items-center gap-3 rounded-xl px-3 py-2.5',
    'border border-profit/30 bg-profit-soft text-ink' => $tone === 'success',
    'bg-profit-soft text-profit' => $tone === 'profit',
    'bg-loss-soft text-loss' => $tone === 'loss',
    'bg-canvas text-ink' => $tone === 'even',
]) }}>
    @if ($tone === 'success')
        <flux:icon.check-circle variant="mini" class="shrink-0 self-start text-profit max-sm:mt-0.5 sm:self-center" />
    @endif

    <div class="flex min-w-0 grow flex-col gap-0.5">
        <span class="text-sm font-semibold">{{ $message }}</span>

        @if ($note !== null && (string) $note !== '')
            <span class="text-[13px]">{{ $note }}</span>
        @endif
    </div>

    @if (isset($actions) && $actions->isNotEmpty())
        <div class="flex shrink-0 items-center gap-2">{{ $actions }}</div>
    @endif
</div>
