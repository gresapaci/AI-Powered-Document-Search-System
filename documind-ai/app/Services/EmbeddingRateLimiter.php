<?php

namespace App\Services;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Rolling 60-second budget for Gemini document embeddings, shared by all workers.
 *
 * A rolling window (rather than fixed minutes) means no 60-second span can ever
 * hold more than the budget, so there is no double burst at a minute boundary.
 * Query embeddings are never limited here; the budget is set below the project
 * quota to leave room for them.
 */
class EmbeddingRateLimiter
{
    private const KEY = 'gemini-embedding-usage';

    // One second more than a minute, to absorb whole-second rounding.
    private const WINDOW = 61;

    /**
     * Reserve capacity for one batch.
     *
     * @return int 0 when reserved, otherwise the seconds to wait.
     */
    public function reserve(int $items, int $tokens): int
    {
        try {
            return Cache::lock(self::KEY.':lock', 10)->block(5, function () use ($items, $tokens) {
                $now = now()->getTimestamp();
                $used = array_values(array_filter(
                    (array) Cache::get(self::KEY, []),
                    fn (array $entry) => $now - $entry['at'] < self::WINDOW
                ));

                $wait = $this->secondsUntilItFits($used, $items, $tokens, $now);

                if ($wait > 0) {
                    return $wait;
                }

                $used[] = ['at' => $now, 'items' => $items, 'tokens' => $tokens];
                Cache::put(self::KEY, $used, self::WINDOW);

                return 0;
            });
        } catch (LockTimeoutException) {
            return 5;
        }
    }

    /** Wait until enough of the oldest reservations have left the window. */
    private function secondsUntilItFits(array $used, int $items, int $tokens, int $now): int
    {
        $itemLimit = (int) config('gemini.embedding.items_per_minute');
        $tokenLimit = (int) config('gemini.embedding.tokens_per_minute');
        $usedItems = array_sum(array_column($used, 'items'));
        $usedTokens = array_sum(array_column($used, 'tokens'));
        $wait = 0;

        foreach ($used as $entry) {
            if ($usedItems + $items <= $itemLimit && $usedTokens + $tokens <= $tokenLimit) {
                break;
            }

            $usedItems -= $entry['items'];
            $usedTokens -= $entry['tokens'];
            $wait = $entry['at'] + self::WINDOW - $now;
        }

        // A single batch larger than the whole budget still runs once the window
        // is empty; refusing it would stall the document forever.
        return $wait;
    }
}
