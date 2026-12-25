<?php

namespace App\Livewire\Settings;

use App\Domain\DateFormat;
use App\Livewire\Concerns\RechecksInvalidFields;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * The date format section of Settings → Preferences: how numeric dates are shown and
 * typed (dd/mm/yyyy, yyyy-mm-dd or mm/dd/yyyy).
 */
class DateFormatSetting extends Component
{
    use RechecksInvalidFields;

    public string $date_format = '';

    public function mount(): void
    {
        $this->date_format = Auth::user()->date_format->value;
    }

    public function updateDateFormat(): void
    {
        $validated = $this->validate($this->rules(), $this->messages());

        $user = Auth::user();
        $user->date_format = DateFormat::from($validated['date_format']);
        $user->save();

        $this->dispatch('date-format-updated');
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return ['date_format' => ['required', Rule::enum(DateFormat::class)]];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return ['date_format.*' => 'Choose one of the date formats.'];
    }

    public function render(): View
    {
        $today = Auth::user()->localTime()->today();

        return view('livewire.settings.date-format-setting', [
            'formats' => array_map(fn (DateFormat $format): array => ['value' => $format->value, 'example' => $format->format($today)], DateFormat::cases()),
        ]);
    }
}
