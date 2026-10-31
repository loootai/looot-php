<?php

declare(strict_types=1);

namespace Looot;

use Looot\Model\TopUpLink;

/**
 * The one error the client throws: every non-2xx answer, a missing token and a transport failure.
 *
 * A run that failed is not a LoootError. It comes back as a Run with status "failed" and an error.
 * The gateway error code lives in $errorCode, because PHP reserves Exception::$code for an int.
 */
final class LoootError extends \RuntimeException
{
    /** 503 codes that clear on their own; wait retry-after and send the same request again. */
    public const RETRYABLE_503_CODES = ['catalog_loading', 'storage_busy', 'storage_uncertain', 'runtime_bridge_timeout'];

    /**
     * @param int $status HTTP status, or 0 for a transport failure.
     * @param string $errorCode Gateway code such as insufficient_balance, or http_<status>.
     * @param mixed $body Decoded JSON body, or the raw text when it is not JSON.
     * @param bool $retryable True when the same request may succeed later.
     * @param string|null $retryHint One sentence on what to do next.
     * @param float|null $retryAfterSeconds From the body or the retry-after header.
     * @param TopUpLink|null $topUp Payment links from a 402 insufficient_balance body.
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly ?string $requestId = null,
        public readonly mixed $body = null,
        public readonly bool $retryable = false,
        public readonly ?string $retryHint = null,
        public readonly ?float $retryAfterSeconds = null,
        public readonly ?TopUpLink $topUp = null,
    ) {
        parent::__construct($message, $status);
    }

    /** The gateway error code, for example insufficient_balance. */
    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * Builds the error for a non-2xx answer.
     *
     * @param array<string, string> $headers Lower-cased response headers.
     */
    public static function fromResponse(string $method, string $path, int $status, mixed $body, array $headers): self
    {
        $root = is_array($body) ? $body : [];
        $err = isset($root['error']) && is_array($root['error']) ? $root['error'] : [];
        $code = self::str($err['code'] ?? null) ?? "http_{$status}";
        $message = self::str($err['message'] ?? null) ?? "{$method} {$path} failed with HTTP {$status}";
        $requestId = self::str($err['requestId'] ?? null) ?? self::str($headers['x-request-id'] ?? null);

        $retryAfter = $root['retryAfterSeconds'] ?? $err['retryAfterSeconds'] ?? null;
        $retryAfter = is_int($retryAfter) || is_float($retryAfter) ? (float) $retryAfter : null;
        if ($retryAfter === null && isset($headers['retry-after']) && is_numeric($headers['retry-after'])) {
            $retryAfter = (float) $headers['retry-after'];
        }

        $retryable = is_bool($err['retryable'] ?? null) ? $err['retryable'] : self::retryableByTable($status, $code);
        $hint = self::str($err['retryHint'] ?? null) ?? self::str($root['retryHint'] ?? null) ?? self::hintByTable($status, $code);
        $topUp = isset($root['topUp']) && is_array($root['topUp']) ? new TopUpLink($root['topUp']) : null;

        return new self($status, $code, $message, $requestId, $body, $retryable, $hint, $retryAfter, $topUp);
    }

    /** The token is never part of an error; this keeps var_dump short. */
    public function __debugInfo(): array
    {
        return [
            'status' => $this->status,
            'errorCode' => $this->errorCode,
            'message' => $this->getMessage(),
            'requestId' => $this->requestId,
            'retryable' => $this->retryable,
            'retryHint' => $this->retryHint,
            'retryAfterSeconds' => $this->retryAfterSeconds,
        ];
    }

    public function __toString(): string
    {
        return sprintf('LoootError(status=%d, code=%s, message=%s)', $this->status, $this->errorCode, $this->getMessage());
    }

    /** Contract section 6.1: used when the body carries no error.retryable. */
    private static function retryableByTable(int $status, string $code): bool
    {
        return match (true) {
            $status === 0, $status === 429 => true,
            $status === 500 => $code === 'internal_error' || $code === 'http_500',
            $status === 503 => $code !== 'billing_unavailable',
            default => false,
        };
    }

    private static function hintByTable(int $status, string $code): ?string
    {
        return match (true) {
            $code === 'insufficient_balance' => 'Top up at the link in topUp, then run again with a new idempotency key.',
            $code === 'key_spend_limit_reached' => "Raise this key's monthly spend limit in the dashboard.",
            $code === 'idempotency_conflict' => 'This key was used for a different request. Use a new idempotency key.',
            $code === 'runs_cursor_invalid', $code === 'catalog_cursor_stale' => 'Page again with no cursor.',
            $status === 401 => 'Create a new token at looot.ai and set LOOOT_TOKEN.',
            $status === 403 => 'Give the token the scope this route needs.',
            $status === 429 => 'Wait retryAfterSeconds, then send the same request with the same idempotency key.',
            $status === 503 && $code !== 'billing_unavailable' => 'Wait retryAfterSeconds, then send the same request again.',
            $status === 500 => 'Retry once. If it repeats, report the requestId.',
            $status === 0 => 'Check the network and send the same request again with the same idempotency key.',
            default => null,
        };
    }

    private static function str(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
