<?php

use App\Models\Language;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;

test('schedule form validation failure dispatches toast and focus events', function () {
    $user = User::create([
        'uuid' => (string) Str::uuid(),
        'email' => 'form-feedback@speakloudmate.test',
        'password' => '123456789',
        'role' => 'user',
        'status' => 'active',
        'email_verified_at' => now(),
    ]);

    UserProfile::create([
        'user_id' => $user->id,
        'username' => 'formfeedback',
        'display_name' => 'Form Feedback',
    ]);

    Language::where('code', 'en')->first()
        ?? Language::create(['code' => 'en', 'name_en' => 'English', 'name_native' => 'English', 'is_active' => true]);

    Volt::actingAs($user)->test('schedule.index')
        ->set('showModal', true)
        ->call('saveSlot')
        ->assertHasErrors(['language_id'])
        ->assertDispatched('toast-show')
        ->assertDispatched('focus-form-error');
});

test('schedule custom time validation failure dispatches toast feedback', function () {
    $language = Language::where('code', 'en')->first()
        ?? Language::create(['code' => 'en', 'name_en' => 'English', 'name_native' => 'English', 'is_active' => true]);

    $user = User::create([
        'uuid' => (string) Str::uuid(),
        'email' => 'form-feedback-time@speakloudmate.test',
        'password' => '123456789',
        'role' => 'user',
        'status' => 'active',
        'email_verified_at' => now(),
    ]);

    UserProfile::create([
        'user_id' => $user->id,
        'username' => 'formfeedbacktime',
        'display_name' => 'Form Feedback Time',
    ]);

    Volt::actingAs($user)->test('schedule.index')
        ->set('showModal', true)
        ->set('type', 'recurring')
        ->set('language_id', (string) $language->id)
        ->set('title', 'Bad times')
        ->set('selected_days', ['Sat'])
        ->set('start_time', '19:00')
        ->set('end_time', '18:00')
        ->set('description', 'Video call on Google Meet. 50/50 language split.')
        ->set('max_participants', 1)
        ->call('saveSlot')
        ->assertHasErrors(['end_time'])
        ->assertDispatched('toast-show')
        ->assertDispatched('focus-form-error');
});
