<?php

declare(strict_types=1);

namespace Looot\Model;

/** The fallback route on a run: who served it, what each attempt cost. */
final class RunRoute extends Model
{
    public readonly ?string $servedBy;
    public readonly ?string $outcome;
    public readonly ?float $chargedUsd;
    public readonly ?bool $capped;
    /** @var list<array<string, mixed>> n, endpointId, provider, outcome, status, chargedUsd, billed, ms, reason, verdict */
    public readonly array $attempts;
    /** @var list<array<string, mixed>> endpointId, providerId, code, reason */
    public readonly array $skipped;
    public readonly mixed $summary;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->servedBy = $this->str("servedBy");
        $this->outcome = $this->str("outcome");
        $this->chargedUsd = $this->float("chargedUsd");
        $this->capped = $this->bool("capped");
        $this->attempts = $this->arr("attempts") ?? [];
        $this->skipped = $this->arr("skipped") ?? [];
        $this->summary = $data["summary"] ?? null;
    }
}
