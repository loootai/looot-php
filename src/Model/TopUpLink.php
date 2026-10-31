<?php

declare(strict_types=1);

namespace Looot\Model;

/** Where to add credit: from balance()->topUpLink and from a 402 error's topUp. */
final class TopUpLink extends Model
{
    public readonly ?float $minimumUsd;
    public readonly ?float $suggestedUsd;
    /** Set only when a Stripe session is already open. */
    public readonly ?string $checkoutUrl;
    /** Always set on balance(). */
    public readonly ?string $dashboardUrl;
    public readonly ?string $message;
    public readonly ?string $reason;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->minimumUsd = $this->float("minimumUsd");
        $this->suggestedUsd = $this->float("suggestedUsd");
        $this->checkoutUrl = $this->str("checkoutUrl");
        $this->dashboardUrl = $this->str("dashboardUrl");
        $this->message = $this->str("message");
        $this->reason = $this->str("reason");
    }

    /** The link to show the user: checkoutUrl when open, else dashboardUrl. */
    public function url(): ?string
    {
        return $this->checkoutUrl ?? $this->dashboardUrl;
    }
}
