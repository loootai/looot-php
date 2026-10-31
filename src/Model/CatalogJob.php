<?php

declare(strict_types=1);

namespace Looot\Model;

/** One job row from catalogOverview(). Prices in USD; per call and per result are never compared. */
final class CatalogJob extends Model
{
    public readonly ?string $id;
    public readonly ?string $title;
    public readonly ?string $category;
    public readonly ?string $platform;
    public readonly ?int $providerCount;
    public readonly ?int $endpointCount;
    public readonly ?int $runnableCount;
    public readonly ?float $cheapestPerCall;
    public readonly ?float $cheapestPerResult;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->id = $this->str("id");
        $this->title = $this->str("title");
        $this->category = $this->str("category");
        $this->platform = $this->str("platform");
        $this->providerCount = $this->int("providerCount");
        $this->endpointCount = $this->int("endpointCount");
        $this->runnableCount = $this->int("runnableCount");
        $this->cheapestPerCall = $this->float("cheapestPerCall");
        $this->cheapestPerResult = $this->float("cheapestPerResult");
    }
}
