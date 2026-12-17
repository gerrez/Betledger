{{-- An amount (App\Domain\Amount) the one way pages write money: profit green, loss red, and "≈ base" after an amount in another currency. --}}
@props(['amount'])

<span {{ $attributes->class([
    'whitespace-nowrap tabular-nums',
    'text-profit' => $amount->tone === 'profit',
    'text-loss' => $amount->tone === 'loss',
]) }}>{{ $amount->text }}</span>@if ($amount->inBase !== null) <span class="whitespace-nowrap text-xs font-normal text-muted">{{ $amount->inBase }}</span>@endif
