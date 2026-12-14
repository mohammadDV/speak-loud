<?php

use App\Domain\Gamification\Actions\ChangeDailyGoal;
use App\Domain\Gamification\Actions\UpdateGamificationSettings;
use App\Domain\Gamification\Models\UserDailyActivity;
use App\Domain\Gamification\Models\UserGamificationProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

test('changing timezone forward is blocked after activity today', function () {
    // Evening in Berlin is already the next calendar day on Kiritimati (UTC+14).
    $this->travelTo(CarbonImmutable::parse('2026-06-15 20:00:00', 'Europe/Berlin'));

    $user = User::factory()->create();
    UserGamificationProfile::factory()->create([
        'user_id' => $user->id,
        'timezone' => 'Europe/Berlin',
        'total_xp' => 40,
    ]);

    UserDailyActivity::factory()->create([
        'user_id' => $user->id,
        'activity_date' => '2026-06-15',
        'xp_earned' => 40,
        'questions_answered' => 10,
        'qualifying_activity_count' => 1,
        'daily_goal' => 100,
    ]);

    expect(fn () => app(UpdateGamificationSettings::class)->execute($user, [
        'timezone' => 'Pacific/Kiritimati',
    ]))->toThrow(ValidationException::class);

    expect(UserGamificationProfile::query()->where('user_id', $user->id)->value('timezone'))
        ->toBe('Europe/Berlin');
});

test('changing timezone is allowed when there is no activity today', function () {
    $user = User::factory()->create();
    UserGamificationProfile::factory()->create([
        'user_id' => $user->id,
        'timezone' => 'Europe/Berlin',
    ]);

    app(UpdateGamificationSettings::class)->execute($user, [
        'timezone' => 'Asia/Tokyo',
    ]);

    expect(UserGamificationProfile::query()->where('user_id', $user->id)->value('timezone'))
        ->toBe('Asia/Tokyo');
});

test('lowering daily goal after earning xp does not grant completion bonus', function () {
    $user = User::factory()->create();
    UserGamificationProfile::factory()->create([
        'user_id' => $user->id,
        'timezone' => 'UTC',
        'daily_goal' => 100,
        'daily_goal_chosen_at' => now(),
        'total_xp' => 50,
    ]);

    $today = CarbonImmutable::now('UTC')->toDateString();

    UserDailyActivity::factory()->create([
        'user_id' => $user->id,
        'activity_date' => $today,
        'xp_earned' => 50,
        'questions_answered' => 20,
        'qualifying_activity_count' => 1,
        'daily_goal' => 100,
        'goal_completed_at' => null,
    ]);

    app(ChangeDailyGoal::class)->execute($user, 50);

    $profile = UserGamificationProfile::query()->where('user_id', $user->id)->first();
    $daily = UserDailyActivity::query()
        ->where('user_id', $user->id)
        ->where('activity_date', $today)
        ->first();

    expect($profile->daily_goal)->toBe(50)
        ->and($profile->total_xp)->toBe(50)
        ->and($daily->daily_goal)->toBe(50)
        ->and($daily->goal_completed_at)->not->toBeNull();
});
