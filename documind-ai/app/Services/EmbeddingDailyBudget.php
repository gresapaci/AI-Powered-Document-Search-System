<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Daily cap on document embedding items, leaving quota for search queries.
 *
 * Items are reserved before a request is sent and are not returned if it fails,
 * so retries and interrupted jobs count again.
 */
class EmbeddingDailyBudget
{
    private const TABLE = 'embedding_daily_usage';

    // Gemini daily quotas reset at midnight in this zone.
    private const TIMEZONE = 'America/Los_Angeles';

    /**
     * @return string|null the day charged, or null when the budget is used up.
     */
    public function reserve(int $items): ?string
    {
        $day = now(self::TIMEZONE)->toDateString();
        $limit = $this->limit();

        DB::table(self::TABLE)->insertOrIgnore(['day' => $day, 'items' => 0]);

        $query = DB::table(self::TABLE)->where('day', $day);

        // Checking and adding in one statement keeps parallel workers in bounds.
        if ($limit > 0) {
            $query->where('items', '<=', $limit - $items);
        }

        return $query->increment('items', $items) === 1 ? $day : null;
    }

    /** Return a reservation for a request that was never sent. */
    public function release(string $day, int $items): void
    {
        DB::table(self::TABLE)
            ->where('day', $day)
            ->where('items', '>=', $items)
            ->decrement('items', $items);
    }

    /** Items per day; zero or less means no cap. */
    public function limit(): int
    {
        return (int) config('gemini.embedding.items_per_day');
    }

    public function nextReset(): Carbon
    {
        return Carbon::now(self::TIMEZONE)->addDay()->startOfDay();
    }
}
