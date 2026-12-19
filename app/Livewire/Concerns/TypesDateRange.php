<?php

namespace App\Livewire\Concerns;

use App\Domain\DateFormat;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * A From/To date range typed in the user's date format (8.15) on a component whose
 * `$from` and `$to` stay ISO dates (Y-m-d): they are what the URL and the remembered
 * filters (8.14) hold. The text fields are `$fromTyped` and `$toTyped`. A valid date
 * moves `$from` or `$to`; a half-typed one leaves them as they were and shows an error.
 */
trait TypesDateRange
{
    /** The From date as typed, in the user's format. */
    public string $fromTyped = '';

    /** The To date as typed, in the user's format. */
    public string $toTyped = '';

    public function updatedFromTyped(string $value): void
    {
        $this->from = $this->isoOfTyped('fromTyped', $value, $this->from);
    }

    public function updatedToTyped(string $value): void
    {
        $this->to = $this->isoOfTyped('toTyped', $value, $this->to);
    }

    /**
     * Show `$from` and `$to` in the text fields, after they were set by the URL, the
     * remembered filters or a reset. Text that isn't a date yet is left alone: it is
     * being typed.
     */
    protected function showTypedDates(): void
    {
        $dateFormat = $this->typedDateFormat();

        foreach (['from' => 'fromTyped', 'to' => 'toTyped'] as $iso => $typed) {
            $parsed = $this->{$typed} === '' ? null : $dateFormat->parse($this->{$typed});

            if (($parsed !== null || $this->{$typed} === '') && $parsed !== $this->{$iso}) {
                // An edited URL can hold anything: only a real date is shown.
                $current = $dateFormat->parse($this->{$iso});

                $this->{$typed} = $current !== null && $current === $this->{$iso} ? $dateFormat->fromIso($current) : '';
            }
        }
    }

    /**
     * Forget what was typed, before `$from` and `$to` are reset.
     */
    protected function clearTypedDates(): void
    {
        $this->reset('fromTyped', 'toTyped');
        $this->resetErrorBag(['fromTyped', 'toTyped']);
    }

    private function isoOfTyped(string $field, string $value, string $current): string
    {
        $this->resetErrorBag($field);

        if (trim($value) === '') {
            return '';
        }

        $dateFormat = $this->typedDateFormat();
        $iso = $dateFormat->parse($value);

        if ($iso === null) {
            $this->addError($field, "Enter a real date, like {$dateFormat->format($this->typedDateUser()->localTime()->today())}.");
        }

        return $iso ?? $current;
    }

    private function typedDateFormat(): DateFormat
    {
        return $this->typedDateUser()->date_format;
    }

    private function typedDateUser(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
