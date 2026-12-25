<?php

namespace App\Livewire\Concerns;

use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The app's own validation for a `novalidate` form (8.10): after a failed save the first
 * error is scrolled into view, and a field that shows an error is checked again as it
 * changes, so the error goes or becomes the problem that is left. The component has its
 * rules and messages in `rules()` and `messages()`. Typed fields need nothing more:
 * `app.js` sends their change on a form that shows errors. An `<x-select>` sends none,
 * so it needs `wire:model.live` to be checked before the next save.
 */
trait RechecksInvalidFields
{
    public function updatedRechecksInvalidFields(string $name): void
    {
        $fields = array_values(array_unique(array_filter(
            $this->fieldsToRecheck($name),
            fn (string $field): bool => $this->getErrorBag()->has($field),
        )));

        if ($fields === []) {
            return;
        }

        $this->normalizeField($name);

        foreach ($fields as $field) {
            try {
                $this->recheckField($field);
            } catch (ValidationException $exception) {
                $this->setErrorBag($exception->validator->getMessageBag());
            }
        }
    }

    public function exceptionRechecksInvalidFields(Throwable $e, callable $stopPropagation): void
    {
        if ($e instanceof ValidationException) {
            $this->dispatch('scroll-to-first-error');
        }
    }

    /**
     * The fields whose errors a change to this field can affect.
     *
     * @return list<string>
     */
    protected function fieldsToRecheck(string $name): array
    {
        return [$name];
    }

    /**
     * Clean up the value just typed the way saving does, so it is judged the same.
     */
    protected function normalizeField(string $name): void {}

    protected function recheckField(string $field): void
    {
        $this->validateOnly($field);
    }
}
