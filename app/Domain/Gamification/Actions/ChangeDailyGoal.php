<?php

namespace App\Domain\Gamification\Actions;

use App\Domain\Gamification\Models\UserDailyActivity;
use App\Domain\Gamification\Services\GamificationProfileService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ChangeDailyGoal
{
    public function __construct(
        private readonly GamificationProfileService $profiles,
    ) {}

    public function execute(User $user, int $dailyGoal): void
    {
        $min = (int) config('gamification.daily_goal.minimum', 5);
        $max = (int) config('gamification.daily_goal.maximum', 500);

        if ($dailyGoal < $min || $dailyGoal > $max) {
            throw ValidationException::withMessages([
                'daily_goal' => "Choose a daily goal between {$min} and {$max} XP.",
            ]);
        }

        DB::transaction(function () use ($user, $dailyGoal): void {
            $profile = $this->profiles->lockForUser($user->id);
            $profile->daily_goal = $dailyGoal;
            $profile->daily_goal_chosen_at ??= now();
            $profile->save();

            $timezone = $profile->timezone ?: (string) config('gamification.default_user_timezone', 'Europe/Berlin');
            $today = CarbonImmutable::now($timezone)->toDateString();

            $daily = UserDailyActivity::query()
                ->where('user_id', $user->id)
                ->where('activity_date', $today)
                ->first();

            // Update today's target only. Never award completion bonuses from a mid-day
            // goal change — that would let users lower the goal after earning XP.
            if ($daily !== null && $daily->goal_completed_at === null) {
                $daily->daily_goal = $dailyGoal;

                // If earned XP already meets the new (possibly lowered) goal, seal the day
                // without paying the bonus so the next quiz cannot claim it either.
                if ($daily->xp_earned >= $dailyGoal) {
                    $daily->goal_completed_at = now();
                }

                $daily->save();
            }

            Cache::forget('gamification.next-step.'.$user->id);
        });
    }
}
