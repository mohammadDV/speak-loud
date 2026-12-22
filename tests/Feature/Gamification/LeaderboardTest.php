<?php

use App\Domain\Gamification\Enums\XpReason;
use App\Domain\Gamification\Models\UserGamificationProfile;
use App\Domain\Gamification\Models\XpTransaction;
use App\Domain\Gamification\Services\LeaderboardService;
use App\Domain\Gamification\Support\CompetitionPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;

uses(RefreshDatabase::class);

test('leaderboard ranks all active users with weekly xp and excludes soft deleted users', function () {
    $leader = User::factory()->create();
    $runner = User::factory()->create();
    $deleted = User::factory()->create();

    foreach ([$leader, $runner, $deleted] as $user) {
        UserGamificationProfile::factory()->create([
            'user_id' => $user->id,
        ]);
        XpTransaction::factory()->create([
            'user_id' => $user->id,
            'amount' => $user->is($leader) ? 100 : 50,
            'reason' => XpReason::CorrectAnswers,
            'created_at' => now(),
            'idempotency_key' => 'v1:'.$user->id.':article_quiz:'.$user->id.':correct_answers',
        ]);
    }

    $deleted->delete();

    $board = app(LeaderboardService::class)->forPeriod(CompetitionPeriod::forDate(), $leader, 10);

    expect($board['participants'])->toBe(2)
        ->and($board['entries'])->toHaveCount(2)
        ->and($board['entries'][0])->not->toHaveKey('user_id')
        ->and($board['entries'][0]['display_name'])->not->toBeEmpty()
        ->and($board['entries'][0]['weekly_xp'])->toBe(100)
        ->and($board['entries'][1]['weekly_xp'])->toBe(50)
        ->and($board['viewer']['rank'])->toBe(1)
        ->and($board['viewer'])->not->toHaveKey('hidden')
        ->and($board['period'])->toHaveKeys(['start_utc', 'end_utc', 'start_local', 'timezone'])
        ->and($board['period']['start_utc'])->toBeString();
});

test('learn index dehydrates dashboard leaderboard without CompetitionPeriod objects', function () {
    $user = User::factory()->create();
    UserGamificationProfile::factory()->create([
        'user_id' => $user->id,
    ]);

    $this->actingAs($user);

    Volt::test('learn.index')
        ->assertOk()
        ->assertSet('dashboard.leaderboard.period.timezone', (string) config('gamification.competition_timezone', 'Europe/Berlin'));
});

test('leaderboard page renders podium hero and viewer standing', function () {
    $leader = User::factory()->create();
    $second = User::factory()->create();

    UserGamificationProfile::factory()->create([
        'user_id' => $leader->id,
        'leaderboard_display_name' => 'Apex',
    ]);
    UserGamificationProfile::factory()->create([
        'user_id' => $second->id,
        'leaderboard_display_name' => 'Runner',
    ]);

    XpTransaction::factory()->create([
        'user_id' => $leader->id,
        'amount' => 120,
        'reason' => XpReason::CorrectAnswers,
        'created_at' => now(),
        'idempotency_key' => 'v1:'.$leader->id.':article_quiz:ui:correct_answers',
    ]);
    XpTransaction::factory()->create([
        'user_id' => $second->id,
        'amount' => 80,
        'reason' => XpReason::CorrectAnswers,
        'created_at' => now(),
        'idempotency_key' => 'v1:'.$second->id.':article_quiz:ui:correct_answers',
    ]);

    $this->actingAs($leader);

    Volt::test('learn.leaderboard')
        ->assertOk()
        ->assertSee('This week')
        ->assertSee('Your standing')
        ->assertSee('Apex')
        ->assertSee('Runner')
        ->assertSee('120');
});
