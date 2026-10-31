<?php

declare(strict_types=1);

namespace Looot\Model;

/** GET /v1/operations/{endpointId}: inputs, price formula and most it can cost. */
final class Operation extends Model
{
    /** @var array<string, mixed> id, capability, price, effectClassification and more */
    public readonly array $endpoint;
    public readonly mixed $estimatedMaxCost;
    public readonly mixed $priceRange;
    /** @var array<string, mixed>|null JSON Schema of the run input */
    public readonly ?array $inputSchema;
    public readonly ?array $requestBinding;
    public readonly ?array $uiSchema;
    public readonly mixed $outputFormat;
    public readonly mixed $usageHints;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->endpoint = $this->arr("endpoint") ?? [];
        $this->estimatedMaxCost = $data["estimatedMaxCost"] ?? null;
        $this->priceRange = $data["priceRange"] ?? null;
        $this->inputSchema = $this->arr("inputSchema");
        $this->requestBinding = $this->arr("requestBinding");
        $this->uiSchema = $this->arr("uiSchema");
        $this->outputFormat = $data["outputFormat"] ?? null;
        $this->usageHints = $data["usageHints"] ?? null;
    }

    public function endpointId(): ?string
    {
        $id = $this->endpoint["id"] ?? null;
        return is_string($id) ? $id : null;
    }

    /** True for a write action (effectClassification "effectful"). */
    public function isEffectful(): bool
    {
        return ($this->endpoint["effectClassification"] ?? null) === "effectful";
    }
}
