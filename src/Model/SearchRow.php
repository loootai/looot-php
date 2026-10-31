<?php

declare(strict_types=1);

namespace Looot\Model;

/** One endpoint row from search() or catalogEndpoints(). estimatedPrice is USD. */
final class SearchRow extends Model
{
    public readonly ?string $endpointId;
    public readonly ?string $provider;
    public readonly ?string $name;
    /** Resolved job id, for example people.email.find. */
    public readonly ?string $capability;
    public readonly ?string $sourceCapability;
    public readonly ?string $category;
    /** runs_now, needs_your_account or coming_soon. */
    public readonly ?string $access;
    public readonly ?float $estimatedPrice;
    /** perCall or perResult. */
    public readonly ?string $priceBasis;
    public readonly ?float $costPerSuccessUsd;
    /** @var array<string, mixed>|null rate, runs, p50Ms, thin */
    public readonly ?array $works;
    public readonly ?bool $async;
    public readonly mixed $credential;
    /** @var array<string, mixed>|null id, title */
    public readonly ?array $job;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->endpointId = $this->str("endpointId");
        $this->provider = $this->str("provider");
        $this->name = $this->str("name");
        $this->capability = $this->str("capability");
        $this->sourceCapability = $this->str("sourceCapability");
        $this->category = $this->str("category");
        $this->access = $this->str("access");
        $this->estimatedPrice = $this->float("estimatedPrice");
        $this->priceBasis = $this->str("priceBasis");
        $this->costPerSuccessUsd = $this->float("costPerSuccessUsd");
        $this->works = $this->arr("works");
        $this->async = $this->bool("async");
        $this->credential = $data["credential"] ?? null;
        $this->job = $this->arr("job");
    }
}
