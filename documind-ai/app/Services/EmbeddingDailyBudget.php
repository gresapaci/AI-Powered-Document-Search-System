<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Daily cap on document embedding items, leaving quota for search queries.
 *
 * Items are reserved before a request is sent and are not returned if it fails,
 * so retries and interrupted jobs count again. The same row also keeps simple
 * counters (requests, rejected requests, reused vectors) for diagnosis.
 */
class EmbeddingDailyBudget
{
    private const TABLE = 'embedding_daily_usage';

    // Gemini daily quotas reset at midnight in this zone.
    private const TIMEZONE = 'America/Los_Angeles';

    /**
     * Reserve up to $items; fewer are granted when less budget is left.
     *
     * @return array{0: string, 1: int} the day charged and the items granted
     */
    public function reserveUpTo(int $items): array
    {
        $day = $this->today();
        $limit = $this->limit();

        return DB::transaction(function () use ($day, $items, $limit) {
            DB::table(self::TABLE)->insertOrIgnore(['day' => $day, 'items' => 0]);

            // The row lock serializes parallel workers.
            $used = (int) DB::table(self::TABLE)->where('day', $day)->lockForUpdate()->value('items');
            $granted = $limit > 0 ? max(0, min($items, $limit - $used)) : $items;

            if ($granted > 0) {
                DB::table(self::TABLE)->where('day', $day)->increment('items', $granted);
            }

            return [$day, $granted];
        });
    }

    /** Return a reservation for a request that was never sent. */
    public function release(string $day, int $items): void
    {
        DB::table(self::TABLE)
            ->where('day', $day)
            ->where('items', '>=', $items)
            ->decrement('items', $items);
    }

    /** Count a request, a rejected request or reused vectors for today. */
    public function note(string $day, string $counter, int $amount = 1): void
    {
        if ($amount > 0 && in_array($counter, ['requests', 'rejected', 'cache_hits'], true)) {
            DB::table(self::TABLE)->insertOrIgnore(['day' => $day, 'items' => 0]);
            DB::table(self::TABLE)->where('day', $day)->increment($counter, $amount);
        }
    }

    public function today(): string
    {
        return now(self::TIMEZONE)->toDateString();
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
