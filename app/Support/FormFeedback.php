<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;
use Livewire\Component;

final class FormFeedback
{
    /**
     * Fail the current Livewire action with a field error (toast + focus via global listener).
     */
    public static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([
            $field => $message,
        ]);
    }

    /**
     * @param  array<string, string|array<int, string>>  $messages
     */
    public static function failWith(array $messages): never
    {
        throw ValidationException::withMessages($messages);
    }

    public static function report(Component $component, ValidationException $exception): void
    {
        if (! self::appliesTo($component)) {
            return;
        }

        $errors = $exception->validator->errors();
        $firstField = array_key_first($errors->messages());
        $firstMessage = $errors->first();

        if ($firstMessage === '') {
            return;
        }

        $component->dispatch(
            'toast-show',
            duration: 6000,
            slots: [
                'heading' => 'Please fix the form',
                'text' => $firstMessage,
            ],
            dataset: [
                'variant' => 'danger',
            ],
        );

        $component->dispatch('focus-form-error', field: is_string($firstField) ? $firstField : '');
    }

    /**
     * App Volt/Livewire forms only — Filament has its own validation UI.
     */
    public static function appliesTo(Component $component): bool
    {
        $class = $component::class;

        if (str_contains($class, '\\Filament\\') || str_starts_with($class, 'Filament\\')) {
            return false;
        }

        return ! str_starts_with((string) $component->getName(), 'filament.');
    }
}
