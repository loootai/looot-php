<?php

declare(strict_types=1);

namespace Looot\Model;

/** GET /v1/balance. Amounts in USD unless the name ends in Micros. */
final class Balance extends Model
{
    public readonly ?string $workspaceId;
    public readonly ?string $currency;
    public readonly float $available;
    public readonly float $reserved;
    public readonly mixed $holds;
    public readonly ?int $trialCreditMicros;
    public readonly ?int $recentSpendMicros;
    public readonly ?TopUpLink $topUpLink;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->workspaceId = $this->str("workspaceId");
        $this->currency = $this->str("currency");
        $this->available = $this->float("available") ?? 0.0;
        $this->reserved = $this->float("reserved") ?? 0.0;
        $this->holds = $data["holds"] ?? null;
        $this->trialCreditMicros = $this->int("trialCreditMicros");
        $this->recentSpendMicros = $this->int("recentSpendMicros");
        $this->topUpLink = $this->one("topUpLink", TopUpLink::class);
    }

    /** True when the available balance covers $estimatedUsd. */
    public function covers(float $estimatedUsd): bool
    {
        return $this->available >= $estimatedUsd;
    }
}
