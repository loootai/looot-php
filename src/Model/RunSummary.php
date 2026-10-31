<?php

declare(strict_types=1);

namespace Looot\Model;

/** One row of listRuns(). Pass includeResult: true for full records, then Run::from($row->toArray()). */
final class RunSummary extends Model
{
    public readonly ?string $runId;
    public readonly ?string $endpointId;
    public readonly ?string $job;
    public readonly ?string $providerId;
    public readonly ?string $status;
    public readonly ?int $providerResponseStatus;
    public readonly ?string $createdAt;
    public readonly ?string $completedAt;
    public readonly ?float $actualCost;
    public readonly ?RunError $error;
    public readonly ?int $resultBytes;
    public readonly ?string $servedEndpointId;
    public readonly ?string $servedProviderId;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->runId = $this->str("runId");
        $this->endpointId = $this->str("endpointId");
        $this->job = $this->str("job");
        $this->providerId = $this->str("providerId");
        $this->status = $this->str("status");
        $this->providerResponseStatus = $this->int("providerResponseStatus");
        $this->createdAt = $this->str("createdAt");
        $this->completedAt = $this->str("completedAt");
        $this->actualCost = $this->float("actualCost");
        $this->error = $this->one("error", RunError::class);
        $this->resultBytes = $this->int("resultBytes");
        $this->servedEndpointId = $this->str("servedEndpointId");
        $this->servedProviderId = $this->str("servedProviderId");
    }
}
