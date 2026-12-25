<section aria-labelledby="setup-heading" class="rounded-[20px] border border-line bg-surface p-5">
    <h2 id="setup-heading" class="text-[17px] font-semibold">Set up BetLedger</h2>
    <p class="mt-1 text-sm text-muted">Three quick steps and you’re ready to record your bets.</p>

    <ol class="mt-4 flex flex-col gap-4">
        @foreach ($steps as ['step' => $step, 'done' => $done, 'current' => $current])
            <li wire:key="setup-step-{{ $step->value }}" class="flex gap-3" @if ($current) aria-current="step" @endif>
                <span @class([
                    'flex size-7 shrink-0 items-center justify-center rounded-full text-[13px] font-semibold',
                    'bg-profit-soft text-profit' => $done,
                    'bg-accent text-white' => ! $done && $current,
                    'bg-line text-muted' => ! $done && ! $current,
                ])>
                    @if ($done)
                        <flux:icon.check variant="micro" />
                        <span class="sr-only">Done:</span>
                    @else
                        {{ $loop->iteration }}
                    @endif
                </span>

                <div class="flex min-w-0 grow flex-col gap-1 pt-0.5">
                    <p @class(['text-[15px] font-medium', 'text-muted' => $done])>{{ $step->label() }}</p>

                    @switch($step)
                        @case(\App\Domain\Setup\SetupStep::Preferences)
                            @if ($done)
                                <p class="text-sm text-muted">
                                    {{ $preferencesSummary }}
                                    @if ($canChangeCurrency)
                                        · <flux:link :href="route('settings.preferences')" wire:navigate>Change</flux:link>
                                    @endif
                                </p>
                            @else
                                <form
                                    wire:submit="confirmPreferences" novalidate
                                    @if ($suggestsTimezone)
                                        x-data
                                        x-init="$wire.suggestTimezone(Intl.DateTimeFormat().resolvedOptions().timeZone ?? '')"
                                    @endif
                                    class="mt-2 flex max-w-md flex-col gap-4"
                                >
                                    <p class="text-sm text-muted">Statistics are shown in your base currency. It can’t be changed once you have recorded a bet.</p>

                                    <x-select wire:model="currency" label="Base currency" :disabled="! $canChangeCurrency">
                                        @foreach ($currencies as $option)
                                            <x-select.option :value="$option->value">{{ $option->label() }}</x-select.option>
                                        @endforeach
                                    </x-select>

                                    <x-select wire:model="timezone" label="Time zone">
                                        @foreach ($timezones as $option)
                                            <x-select.option :value="$option['value']">{{ $option['label'] }}</x-select.option>
                                        @endforeach
                                    </x-select>

                                    <flux:button type="submit" variant="primary" class="self-start">Save and continue</flux:button>
                                </form>
                            @endif
                            @break

                        @case(\App\Domain\Setup\SetupStep::Bookmaker)
                            @if ($done)
                                <p class="text-sm text-muted">Added. More can be added on the <flux:link :href="route('accounts.index')" wire:navigate>Accounts</flux:link> page.</p>
                            @else
                                <p class="text-sm text-muted">Every bet is placed at one of your bookmakers, in its currency.</p>
                                <x-setup-step-button :step="$step" :primary="$current" class="mt-2 self-start" />
                            @endif
                            @break

                        @case(\App\Domain\Setup\SetupStep::FirstBet)
                            <p class="text-sm text-muted">Record a bet you placed, and settle it when the result is in.</p>
                            <x-setup-step-button :step="$step" :primary="$current" class="mt-2 self-start" />
                            @break
                    @endswitch
                </div>
            </li>
        @endforeach
    </ol>
</section>
