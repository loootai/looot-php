<?php

declare(strict_types=1);

namespace Looot\Model;

/** The error on a failed run. Show retryHint to the user as is. */
final class RunError extends Model
{
    /** A string, not a closed enum: provider_error, route_capped, insufficient_balance and more. */
    public readonly string $code;
    public readonly ?string $message;
    public readonly ?string $requestId;
    /** provider, gateway or customer. */
    public readonly ?string $whoseError;
    /** True when a new run with a new idempotency key may succeed. */
    public readonly bool $retryable;
    public readonly ?string $retryHint;
    public readonly ?int $providerStatus;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->code = $this->str("code") ?? "unknown";
        $this->message = $this->str("message");
        $this->requestId = $this->str("requestId");
        $this->whoseError = $this->str("whoseError");
        $this->retryable = $this->bool("retryable") ?? false;
        $this->retryHint = $this->str("retryHint");
        $this->providerStatus = $this->int("providerStatus");
    }
}
