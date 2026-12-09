<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Accounts that existed before the product tour shipped already know the app,
     * so they are marked as having seen it. They can still replay it on demand.
     */
    public function up(): void
    {
        DB::table('users')
            ->whereNull('product_tour_seen_at')
            ->update(['product_tour_seen_at' => now()]);
    }

    /**
     * The backfilled values cannot be told apart from real ones, and the column
     * itself is dropped by the preceding migration's rollback.
     */
    public function down(): void
    {
        //
    }
};
