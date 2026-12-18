<?php

namespace App\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;

class GeminiRateLimitException extends RuntimeException
{
    public function __construct(
        public readonly ?int $retryAfter = null,
        public readonly bool $dailyQuota = false,
        public readonly array $quotaIds = []
    ) {
        parent::__construct('Gemini request failed (HTTP 429).');
    }

    public static function fromResponse(Response $response): self
    {
        $retryAfter = self::parseRetryAfter($response->header('Retry-After'));
        $dailyQuota = false;
        $quotaIds = [];
        $details = $response->json('error.details');

        foreach (is_array($details) ? $details : [] as $detail) {
            if (! is_array($detail)) {
                continue;
            }

            // google.rpc.RetryInfo, for example {"retryDelay": "30s"}
            if (preg_match('/^(\d+(?:\.\d+)?)s$/', (string) ($detail['retryDelay'] ?? ''), $match)) {
                $retryAfter = max($retryAfter ?? 0, (int) ceil((float) $match[1]));
            }

            // google.rpc.QuotaFailure names the exhausted quota window.
            foreach ((array) ($detail['violations'] ?? []) as $violation) {
                $quotaId = (string) ($violation['quotaId'] ?? '');

                if ($quotaId !== '') {
                    $quotaIds[] = $quotaId;
                }

                if (stripos($quotaId, 'PerDay') !== false) {
                    $dailyQuota = true;
                }
            }
        }

        $message = (string) $response->json('error.message');

        if (preg_match('/per[ _-]?day|daily/i', $message)) {
            $dailyQuota = true;
        }

        return new self($retryAfter, $dailyQuota, array_values(array_unique($quotaIds)));
    }

    private static function parseRetryAfter(string $value): ?int
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (ctype_digit($value)) {
            return (int) $value;
        }

        $date = strtotime($value);

        return $date === false ? null : max(0, $date - now()->getTimestamp());
    }
}
