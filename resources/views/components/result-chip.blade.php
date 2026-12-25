{{-- A settled bet's result chip (BetCard::resultChip()), coloured by its profit: "profit", "loss" or "even" (App\Domain\Amount). --}}
@props(['label', 'tone'])

<span {{ $attributes->class([
    'rounded-full px-2.5 py-1 text-xs font-semibold',
    'bg-profit-soft text-profit' => $tone === 'profit',
    'bg-loss-soft text-loss' => $tone === 'loss',
    'bg-canvas text-ink' => $tone === 'even',
]) }}>{{ $label }}</span>
