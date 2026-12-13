<?php

use App\Support\FormFeedback;
use App\Support\InvalidateUserSessions;
use App\Support\PasswordRules;
use App\Support\Seo;
use function Livewire\Volt\{state, rules, mount, title};
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

mount(function (string $token) {
    Seo::share([
        'seoTitle'       => 'Reset password',
        'seoDescription' => 'Choose a new password for your SpeakLoudMate account.',
        'seoUrl'         => route('password.reset', ['token' => $token]),
        'seoRobots'      => 'noindex, nofollow',
    ]);

    $this->token = $token;
    $this->email = request()->query('email', '');
});

title(fn () => Seo::pageTitle('Reset password'));

state([
    'token'                 => '',
    'email'                 => '',
    'password'              => '',
    'password_confirmation' => '',
]);

rules([
    'token'                 => 'required',
    'email'                 => 'required|email',
    'password'              => PasswordRules::validationRules(),
    'password_confirmation' => 'required',
]);

$resetPassword = function () {
    $this->validate();

    $throttleKey = 'password-reset-submit|'.request()->ip();

    if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
        $seconds = RateLimiter::availableIn($throttleKey);
        FormFeedback::fail('email', 'Too many reset attempts. Please try again in '.$seconds.' seconds.');
    }

    RateLimiter::hit($throttleKey, 60);

    $status = Password::reset(
        [
            'email'                 => $this->email,
            'password'              => $this->password,
            'password_confirmation' => $this->password_confirmation,
            'token'                 => $this->token,
        ],
        function ($user, $password) {
            $user->forceFill([
                'password' => Hash::make($password),
            ])->save();

            InvalidateUserSessions::all($user);
        }
    );

    if ($status === Password::PASSWORD_RESET) {
        session()->flash('status', 'password-reset');
        $this->redirect(route('login'), navigate: true);

        return;
    }

    FormFeedback::fail('email', __($status));
};

?>

<div class="min-h-screen flex items-center justify-center bg-[#FFF8F0] px-5 py-8">
    <div class="w-full max-w-md">
        <div class="text-center mb-8">
            <h1 class="flex justify-center mb-3">
                <x-brand-logo :size="40" wordmark-class="text-3xl font-bold text-[#3D2B1F]" />
            </h1>
            <p class="text-[#3D2B1F]/60 mt-1">Choose a new password</p>
        </div>

        <flux:card class="bg-[#FFF0E0] p-8">
            <form wire:submit="resetPassword" class="space-y-5">
                <flux:input wire:model="email" label="Email" type="email" placeholder="you@example.com" />
                <div class="space-y-2">
                    <flux:input wire:model="password" label="New password" type="password" placeholder="Create a strong password" />
                    <x-password-requirements />
                </div>
                <flux:input wire:model="password_confirmation" label="Confirm new password" type="password" placeholder="Repeat password" />

                <flux:button type="submit" variant="primary" class="w-full">
                    Reset password
                </flux:button>
            </form>

            <p class="text-center text-sm text-[#3D2B1F]/60 mt-6">
                <a href="{{ route('login') }}" class="text-[#FF8C42] font-medium">Back to sign in</a>
            </p>
        </flux:card>
    </div>
</div>
