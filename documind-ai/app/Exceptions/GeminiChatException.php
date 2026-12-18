<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * A classified Gemini generation failure.
 *
 * The technical message is for logs only. getUserMessage() is safe to show:
 * it never contains provider text, prompts, document content or keys.
 */
class GeminiChatException extends RuntimeException
{
    public const RATE_LIMIT = 'rate_limit';

    public const OVERLOADED = 'overloaded';

    public const TIMEOUT = 'timeout';

    public const NETWORK = 'network';

    public const INTERRUPTED = 'interrupted';

    public const AUTH = 'auth';

    public const BAD_REQUEST = 'bad_request';

    public const SAFETY = 'safety';

    public const TRUNCATED = 'truncated';

    public const EMPTY = 'empty';

    public const UNKNOWN = 'unknown';

    private const RETRYABLE = [
        self::RATE_LIMIT, self::OVERLOADED, self::TIMEOUT,
        self::NETWORK, self::INTERRUPTED, self::EMPTY,
    ];

    private const MESSAGES = [
        self::RATE_LIMIT => 'Gemini is receiving too many requests right now. Please wait a minute and try again.',
        self::OVERLOADED => 'Gemini is temporarily overloaded. Please try again in a moment.',
        self::TIMEOUT => 'Gemini took too long to answer. Please try again.',
        self::NETWORK => 'The connection to Gemini was interrupted. Please try again.',
        self::INTERRUPTED => 'The Gemini response was interrupted. Please try again.',
        self::AUTH => 'The Gemini service is not available for this workspace. Please contact an administrator.',
        self::BAD_REQUEST => 'Gemini could not process this request. Try a shorter or simpler question.',
        self::SAFETY => 'Gemini declined to answer this request. Try rephrasing your question.',
        self::TRUNCATED => 'The answer was too long and was cut off. Ask a narrower question.',
        self::EMPTY => 'Gemini returned an empty answer. Please try again.',
        self::UNKNOWN => 'Unable to complete AI generation. Please try again.',
    ];

    public function __construct(
        public readonly string $kind,
        public readonly ?int $httpStatus = null,
        public readonly ?string $providerStatus = null,
        public readonly ?int $retryAfter = null,
        ?Throwable $previous = null
    ) {
        parent::__construct(
            'Gemini generation failed ('.$kind
            .($httpStatus ? ', HTTP '.$httpStatus : '')
            .($providerStatus ? ', '.$providerStatus : '').').',
            0,
            $previous
        );
    }

    public function retryable(): bool
    {
        return in_array($this->kind, self::RETRYABLE, true);
    }

    public function getUserMessage(): string
    {
        return self::MESSAGES[$this->kind] ?? self::MESSAGES[self::UNKNOWN];
    }

    /** Fields that are safe to write to the log. */
    public function context(): array
    {
        return [
            'kind' => $this->kind,
            'http_status' => $this->httpStatus,
            'provider_status' => $this->providerStatus,
            'retry_after' => $this->retryAfter,
        ];
    }

    public static function fromHttp(
        int $status,
        ?string $providerStatus = null,
        ?int $retryAfter = null
    ): self {
        $providerStatus = self::cleanStatus($providerStatus);

        $kind = match (true) {
            $status === 429 || $providerStatus === 'RESOURCE_EXHAUSTED' => self::RATE_LIMIT,
            $status === 408 || $status === 504
                || $providerStatus === 'DEADLINE_EXCEEDED' => self::TIMEOUT,
            $status === 401 || $status === 403 => self::AUTH,
            $status >= 500 || in_array($providerStatus, ['UNAVAILABLE', 'INTERNAL'], true) => self::OVERLOADED,
            $status === 400 || $status === 404 => self::BAD_REQUEST,
            default => self::UNKNOWN,
        };

        return new self($kind, $status ?: null, $providerStatus, $retryAfter);
    }

    /**
     * An "error" object received inside a 200 event stream.
     *
     * @param  array<string, mixed>  $error
     */
    public static function fromStreamError(array $error): self
    {
        $code = isset($error['code']) ? (int) $error['code'] : 0;
        $status = self::cleanStatus(
            is_string($error['status'] ?? null) ? $error['status'] : null
        );

        $exception = self::fromHttp($code, $status);

        // An error without any classification was cut off mid-stream.
        return $exception->kind === self::UNKNOWN
            ? new self(self::INTERRUPTED, $code ?: null, $status)
            : $exception;
    }

    public static function fromFinishReason(string $reason): self
    {
        $kind = match ($reason) {
            'MAX_TOKENS' => self::TRUNCATED,
            'SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT',
            'SPII', 'IMAGE_SAFETY' => self::SAFETY,
            default => self::INTERRUPTED,
        };

        return new self($kind, null, self::cleanStatus($reason));
    }

    private static function cleanStatus(?string $status): ?string
    {
        return $status !== null && preg_match('/^[A-Z_]{3,40}$/', $status)
            ? $status
            : null;
    }
}
