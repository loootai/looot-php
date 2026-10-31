<?php

declare(strict_types=1);

namespace Looot\Model;

/** One published catalog item, from publicCatalog() or publicCatalogItem(). */
final class PublicCatalogItem extends Model
{
    public readonly ?string $catalogItemId;
    public readonly ?string $revision;
    public readonly ?string $providerId;
    public readonly ?string $operationId;
    public readonly ?string $title;
    public readonly ?string $description;
    /** @var list<string> */
    public readonly array $categories;
    /** @var list<string> */
    public readonly array $capabilities;
    /** @var list<array<string, mixed>> name, location, required, description */
    public readonly array $parameters;
    public readonly ?Price $price;
    public readonly mixed $verification;
    public readonly ?string $publishedAt;
    public readonly ?string $itemDigest;
    public readonly ?string $provenanceTier;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->catalogItemId = $this->str("catalogItemId");
        $this->revision = $this->str("revision");
        $this->providerId = $this->str("providerId");
        $this->operationId = $this->str("operationId");
        $this->title = $this->str("title");
        $this->description = $this->str("description");
        $this->categories = $this->arr("categories") ?? [];
        $this->capabilities = $this->arr("capabilities") ?? [];
        $this->parameters = $this->arr("parameters") ?? [];
        $this->price = $this->one("price", Price::class);
        $this->verification = $data["verification"] ?? null;
        $this->publishedAt = $this->str("publishedAt");
        $this->itemDigest = $this->str("itemDigest");
        $this->provenanceTier = $this->str("provenanceTier");
    }
}
