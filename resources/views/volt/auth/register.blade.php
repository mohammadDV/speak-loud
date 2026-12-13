<?php

use App\Support\AuthSession;
use App\Support\FormFeedback;
use App\Support\NormalizeEmail;
use App\Support\PasswordRules;
use App\Support\ProfileSlug;
use App\Support\Recaptcha;
use App\Support\Seo;
use function Livewire\Volt\{state, rules, mount, title};
use App\Actions\RegisterUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

mount(function () {
    Seo::share([
        'seoTitle'       => 'Create account',
        'seoDescription' => 'Join SpeakLoudMate for free. Create your profile, publish practice slots, and find language partners.',
        'seoUrl'         => route('register'),
        'seoRobots'      => 'noindex, nofollow',
    ]);
});

title(fn () => Seo::pageTitle('Create account'));

state([
    'username'              => '',
    'email'                 => '',
    'password'              => '',
    'password_confirmation' => '',
    'accepted_terms'        => false,
    'recaptchaToken'        => '',
]);

rules([
    'username' => [
        'required',
        'string',
        'min:3',
        'max:50',
        'regex:/^[a-zA-Z0-9]+$/',
        'unique:user_profiles,username',
        function (string $attribute, mixed $value, \Closure $fail): void {
            if (is_string($value) && ProfileSlug::isReserved($value)) {
                $fail('This profile link is reserved. Please choose another.');
            }
        },
    ],
    'email'                 => 'required|email|unique:users,email',
    'password'              => PasswordRules::validationRules(),
    'password_confirmation' => 'required',
    'accepted_terms'        => 'accepted',
])->messages([
    'accepted_terms.accepted' => 'You must read and accept the Terms of Service to create an account.',
]);

$register = function (RegisterUser $action) {
    $this->validate();

    $recaptchaOk = Recaptcha::verify($this->recaptchaToken, 'register');
    $this->recaptchaToken = '';

    if (! $recaptchaOk) {
        FormFeedback::fail('recaptchaToken', Recaptcha::FailureMessage);
    }

    $throttleKey = 'register|'.request()->ip();

    if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
        $seconds = RateLimiter::availableIn($throttleKey);
        FormFeedback::fail('email', 'Too many registration attempts. Please try again in '.$seconds.' seconds.');
    }

    RateLimiter::hit($throttleKey, 60);

    $user = $action->execute([
        'username' => $this->username,
        'email'    => NormalizeEmail::normalize($this->email),
        'password' => $this->password,
    ]);

    Auth::login($user);
    session()->regenerate();
    AuthSession::syncVersion($user);
    $user->sendEmailVerificationNotification();
    $this->redirect(route('verification.notice'), navigate: true);
};

?>

<div class="min-h-screen flex items-center justify-center bg-[#FFF8F0] px-5 py-8">
    <div class="w-full max-w-md">
        <div class="text-center mb-8">
            <h1 class="flex justify-center mb-3">
                <x-brand-logo :size="40" wordmark-class="text-3xl font-bold text-[#3D2B1F]" />
            </h1>
            <p class="text-[#3D2B1F]/60 mt-1">Create your account</p>
        </div>

        <flux:card class="bg-[#FFF0E0] p-8">
            <x-recaptcha-form action="register" method="register">
                <flux:input wire:model="username" label="Username" placeholder="speakloudmate.com/ alex" />
                <flux:input wire:model="email" label="Email" type="email" placeholder="you@example.com" />
                <div class="space-y-2">
                    <flux:input wire:model="password" label="Password" type="password" placeholder="Create a strong password" />
                    <x-password-requirements />
                </div>
                <flux:input wire:model="password_confirmation" label="Confirm Password" type="password" placeholder="Repeat password" />

                <label class="flex items-start gap-3 text-sm text-[#3D2B1F]/75 cursor-pointer">
                    <input
                        type="checkbox"
                        wire:model="accepted_terms"
                        class="mt-1 rounded border-[#3D2B1F]/25 text-[#FF8C42] focus:ring-[#FF8C42]"
                    />
                    <span>
                        I have read and agree to the
                        <a href="{{ route('terms') }}" target="_blank" rel="noopener noreferrer" class="text-[#FF8C42] font-semibold hover:underline">Terms of Service</a>,
                        including rules, and privacy policy.
                    </span>
                </label>
                @error('accepted_terms')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror

                <x-recaptcha-v3 action="register" />

                <flux:button type="submit" variant="primary" class="w-full" x-bind:disabled="submitting">
                    Create account
                </flux:button>
            </x-recaptcha-form>

            <x-google-oauth-button class="mt-5" label="Continue with Google" />

            <p class="text-center text-sm text-[#3D2B1F]/60 mt-6">
                Already have an account?
                <a href="{{ route('login') }}" class="text-[#FF8C42] font-medium">Sign in</a>
            </p>
        </flux:card>
    </div>
</div>
