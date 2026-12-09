<?php

namespace App\Actions;

use App\Models\User;

class MarkProductTourSeen
{
    public function execute(User $user): void
    {
        if ($user->product_tour_seen_at !== null) {
            return;
        }

        $user->forceFill([
            'product_tour_seen_at' => now(),
        ])->save();
    }
}
