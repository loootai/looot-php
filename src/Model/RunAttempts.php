<?php

declare(strict_types=1);

namespace Looot\Model;

/** GET /v1/runs/{runId}/attempts. */
final class RunAttempts extends Model
{
    /** @var list<array<string, mixed>> providerId, status, costMicros, latency, receipt id */
    public readonly array $attempts;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->attempts = $this->arr("attempts") ?? [];
    }
}
