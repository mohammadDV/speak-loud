<?php

namespace App\Domain\Gamification\Actions;

use App\Domain\Gamification\Models\UserDailyActivity;
use App\Domain\Gamification\Services\GamificationProfileService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateGamificationSettings
{
    public function __construct(
        private readonly GamificationProfileService $profiles,
    ) {}

    /**
     * @param  array{timezone?: string, show_on_leaderboard?: bool, leaderboard_display_name?: string|null}  $data
     */
    public function execute(User $user, array $data): void
    {
        if (array_key_exists('timezone', $data)) {
            $timezone = (string) $data['timezone'];
            if ($timezone === '' || ! in_array($timezone, timezone_identifiers_list(), true)) {
                throw ValidationException::withMessages([
                    'timezone' => 'Choose a valid timezone.',
                ]);
            }
        }

        if (array_key_exists('leaderboard_display_name', $data) && $data['leaderboard_display_name'] !== null) {
            $name = trim((string) $data['leaderboard_display_name']);
            if (mb_strlen($name) > 40) {
                throw ValidationException::withMessages([
                    'leaderboard_display_name' => 'Display name may be at most 40 characters.',
                ]);
            }
            $data['leaderboard_display_name'] = $name === '' ? null : $name;
        }

        DB::transaction(function () use ($user, $data): void {
            $profile = $this->profiles->lockForUser($user->id);

            if (array_key_exists('timezone', $data)) {
                $newTimezone = (string) $data['timezone'];
                $oldTimezone = $profile->timezone ?: (string) config('gamification.default_user_timezone', 'Europe/Berlin');

                if ($newTimezone !== $oldTimezone) {
                    $this->assertTimezoneChangeAllowed($user->id, $oldTimezone, $newTimezone);
                    $profile->timezone = $newTimezone;
                }
            }
            if (array_key_exists('show_on_leaderboard', $data)) {
                $profile->show_on_leaderboard = (bool) $data['show_on_leaderboard'];
            }
            if (array_key_exists('leaderboard_display_name', $data)) {
                $profile->leaderboard_display_name = $data['leaderboard_display_name'];
            }

            $profile->save();
            Cache::forget('gamification.next-step.'.$user->id);
        });
    }

    private function assertTimezoneChangeAllowed(int $userId, string $oldTimezone, string $newTimezone): void
    {
        $oldToday = CarbonImmutable::now($oldTimezone)->toDateString();
        $newToday = CarbonImmutable::now($newTimezone)->toDateString();

        if ($newToday <= $oldToday) {
            return;
        }

        $hasActivityToday = UserDailyActivity::query()
            ->where('user_id', $userId)
            ->where('activity_date', $oldToday)
            ->where(function ($query): void {
                $query->where('xp_earned', '>', 0)
                    ->orWhere('questions_answered', '>', 0)
                    ->orWhere('qualifying_activity_count', '>', 0);
            })
            ->exists();

        if ($hasActivityToday) {
            throw ValidationException::withMessages([
                'timezone' => 'You already have activity today. Change timezone after that day ends in your current timezone.',
            ]);
        }
    }
}
