<?php

declare(strict_types=1);

namespace Looot\Model;

/** A public catalog price: state "known" with amountMicros, or "unknown" / "uncomputable" with a reason. */
final class Price extends Model
{
    public readonly ?string $state;
    public readonly ?int $amountMicros;
    public readonly ?string $currency;
    public readonly ?string $unit;
    public readonly ?string $effectiveAt;
    public readonly ?string $reason;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->state = $this->str("state");
        $this->amountMicros = $this->int("amountMicros");
        $this->currency = $this->str("currency");
        $this->unit = $this->str("unit");
        $this->effectiveAt = $this->str("effectiveAt");
        $this->reason = $this->str("reason");
    }

    public function isKnown(): bool
    {
        return $this->state === "known";
    }
}
