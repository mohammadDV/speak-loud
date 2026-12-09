<?php

use App\Models\Language;
use App\Models\Schedule;
use App\Models\ScheduleRecurringRule;
use App\Models\User;
use App\Models\UserProfile;
use App\Support\ProductTour;
use App\Support\ScheduleDescription;
use Livewire\Volt\Volt;

function productTourUser(string $username, bool $hasSeenTour = false): User
{
    $user = $hasSeenTour
        ? User::factory()->create()
        : User::factory()->needsProductTour()->create();

    UserProfile::create([
        'user_id' => $user->id,
        'username' => $username,
        'profile_slug' => $username,
        'display_name' => ucfirst($username),
    ]);

    return $user;
}

test('a new verified user is offered the tour automatically', function () {
    $user = productTourUser('tournewcomer');

    expect(ProductTour::shouldAutoStartFor($user))->toBeTrue();

    $this->actingAs($user)
        ->get(route('profile'))
        ->assertOk()
        ->assertSee('data-product-tour', false)
        ->assertSee('data-autostart="true"', false)
        ->assertSee('Welcome to SpeakLoudMate')
        ->assertSee('Take the tour');
});

test('a user who has seen the tour is not interrupted but can replay it', function () {
    $user = productTourUser('tourveteran', hasSeenTour: true);

    expect(ProductTour::shouldAutoStartFor($user))->toBeFalse();

    $this->actingAs($user)
        ->get(route('profile'))
        ->assertOk()
        ->assertSee('data-autostart="false"', false)
        ->assertSee('data-config=', false)
        ->assertSee('data-product-tour-start="'.route('profile').'"', false);
});

test('guests are not offered the tour', function () {
    expect(ProductTour::isAvailableFor(null))->toBeFalse();

    $this->get(route('discover'))
        ->assertOk()
        ->assertDontSee('data-product-tour', false)
        ->assertDontSee('Take the tour');
});

test('unverified users are not offered the tour', function () {
    $user = User::factory()->unverified()->needsProductTour()->create();

    expect(ProductTour::isAvailableFor($user))->toBeFalse()
        ->and(ProductTour::shouldAutoStartFor($user))->toBeFalse();

    $this->actingAs($user)
        ->get(route('discover'))
        ->assertOk()
        ->assertDontSee('data-product-tour', false)
        ->assertDontSee('Take the tour');
});

test('finishing or skipping the tour records it once', function () {
    $user = productTourUser('tourfinisher');

    $this->actingAs($user);

    $this->travelTo(now()->startOfSecond());

    Volt::test('onboarding.product-tour')->dispatch('product-tour-finished');

    $firstSeenAt = $user->fresh()->product_tour_seen_at;

    expect($firstSeenAt)->not->toBeNull()
        ->and(ProductTour::shouldAutoStartFor($user->fresh()))->toBeFalse();

    $this->travel(1)->hours();

    Volt::test('onboarding.product-tour')->dispatch('product-tour-finished');

    expect($user->fresh()->product_tour_seen_at->equalTo($firstSeenAt))->toBeTrue();
});

test('the finished event is ignored for guests', function () {
    Volt::test('onboarding.product-tour')
        ->dispatch('product-tour-finished')
        ->assertOk()
        ->assertDontSee('data-config=', false);
});

test('every tour section can be reached and has its highlights on the page', function (array $section) {
    $response = $this->actingAs(productTourUser('toursections'))
        ->get(route($section['route']))
        ->assertOk()
        ->assertSee('data-tour-nav="'.$section['route'].'"', false)
        ->assertSee('data-tour-drawer="'.$section['route'].'"', false)
        ->assertSee('data-mobile-nav-toggle', false)
        ->assertSee('data-tour-more', false);

    expect($section['steps'])->not->toBeEmpty();

    foreach ($section['steps'] as $step) {
        $response->assertSee('data-tour="'.$step['anchor'].'"', false);
    }
})->with(
    collect(ProductTour::sections())
        ->mapWithKeys(fn (array $section): array => [$section['route'] => [$section]])
        ->all()
);

test('the tour config resolves every section to a path for the browser', function () {
    $user = productTourUser('tourconfig');
    $config = ProductTour::config($user);

    expect(array_column($config['sections'], 'path'))->toBe([
        '/profile',
        '/schedule',
        '/discover',
        '/claims',
        '/messages',
        '/learn',
    ])
        ->and($config['finish']['action']['path'])->toBe(route('profile.edit', [], false))
        ->and($config['user'])->not->toBe((string) $user->id)
        ->and($config['user'])->toHaveLength(16);
});

test('tour progress keys differ between accounts', function () {
    $first = ProductTour::config(productTourUser('tourfirst'));
    $second = ProductTour::config(productTourUser('toursecond'));

    expect($first['user'])->not->toBe($second['user']);
});

test('only the first discover card is highlighted', function () {
    $language = Language::where('code', 'en')->first()
        ?? Language::create(['code' => 'en', 'name_en' => 'English', 'name_native' => 'English', 'is_active' => true]);

    $host = productTourUser('tourhost', hasSeenTour: true);

    foreach (['Mon', 'Thu'] as $index => $day) {
        $schedule = Schedule::create([
            'user_id' => $host->id,
            'description' => ScheduleDescription::EXAMPLES[$index],
            'type' => 'recurring',
            'language_id' => $language->id,
            'max_participants' => 2,
            'status' => 'active',
        ]);

        ScheduleRecurringRule::create([
            'schedule_id' => $schedule->id,
            'day_of_week' => $day,
            'start_time' => '18:00:00',
            'end_time' => '19:00:00',
        ]);
    }

    $html = $this->actingAs(productTourUser('tourvisitor'))
        ->get(route('discover'))
        ->assertOk()
        ->assertSee(ScheduleDescription::EXAMPLES[0])
        ->assertSee(ScheduleDescription::EXAMPLES[1])
        ->getContent();

    expect(substr_count($html, 'data-tour="discover-slot"'))->toBe(1);
});
