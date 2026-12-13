<?php

use App\Support\FormFeedback;
use App\Support\Recaptcha;
use App\Support\Seo;
use function Livewire\Volt\{state, rules, mount, title};
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

mount(function () {
    Seo::share([
        'seoTitle'       => 'Forgot password',
        'seoDescription' => 'Reset your SpeakLoudMate password via email.',
        'seoUrl'         => route('password.request'),
        'seoRobots'      => 'noindex, nofollow',
    ]);
});

title(fn () => Seo::pageTitle('Forgot password'));

state([
    'email'          => '',
    'status'         => '',
    'recaptchaToken' => '',
]);

rules([
    'email' => 'required|email',
]);

$sendResetLink = function () {
    $this->validate();

    $recaptchaOk = Recaptcha::verify($this->recaptchaToken, 'forgot_password');
    $this->recaptchaToken = '';

    if (! $recaptchaOk) {
        FormFeedback::fail('recaptchaToken', Recaptcha::FailureMessage);
    }

    $throttleKey = 'password-reset|'.request()->ip();

    if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
        $seconds = RateLimiter::availableIn($throttleKey);
        FormFeedback::fail('email', 'Too many reset attempts. Please try again in '.$seconds.' seconds.');
    }

    RateLimiter::hit($throttleKey, 3600);

    Password::sendResetLink(['email' => $this->email]);

    $this->status = 'reset-link-sent';
    $this->reset('email');
};

?>

<div class="min-h-screen flex items-center justify-center bg-[#FFF8F0] px-5 py-8">
    <div class="w-full max-w-md">
        <div class="text-center mb-8">
            <h1 class="flex justify-center mb-3">
                <x-brand-logo :size="40" wordmark-class="text-3xl font-bold text-[#3D2B1F]" />
            </h1>
            <p class="text-[#3D2B1F]/60 mt-1">Reset your password</p>
        </div>

        <flux:card class="bg-[#FFF0E0] p-8">
            @if ($status === 'reset-link-sent')
                <div class="p-3 bg-green-50 text-green-700 rounded-lg text-sm ring-1 ring-green-200">
                    If an account exists for that email, we sent a password reset link. Check your inbox.
                </div>
            @else
                <p class="text-sm text-[#3D2B1F]/75 mb-5">
                    Enter your email and we will send you a link to choose a new password.
                </p>

                <x-recaptcha-form action="forgot_password" method="sendResetLink">
                    <flux:input wire:model="email" label="Email" type="email" placeholder="you@example.com" />

                    <x-recaptcha-v3 action="forgot_password" />

                    <flux:button type="submit" variant="primary" class="w-full" x-bind:disabled="submitting">
                        Send reset link
                    </flux:button>
                </x-recaptcha-form>
            @endif

            <p class="text-center text-sm text-[#3D2B1F]/60 mt-6">
                Remember your password?
                <a href="{{ route('login') }}" class="text-[#FF8C42] font-medium">Sign in</a>
            </p>
        </flux:card>
    </div>
</div>
