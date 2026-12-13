<?php

use App\Support\FormFeedback;
use Livewire\Component;

test('form feedback applies to normal livewire components', function () {
    $component = new class extends Component
    {
        public function getName(): string
        {
            return 'schedule.index';
        }

        public function render(): string
        {
            return '<div></div>';
        }
    };

    expect(FormFeedback::appliesTo($component))->toBeTrue();
});

test('form feedback does not apply to filament components', function () {
    $byName = new class extends Component
    {
        public function getName(): string
        {
            return 'filament.admin.resources.users.pages.edit-user';
        }

        public function render(): string
        {
            return '<div></div>';
        }
    };

    expect(FormFeedback::appliesTo($byName))->toBeFalse();
});
