<?php

declare(strict_types=1);

namespace Looot\Model;

/** POST /v1/public-catalog/compare. */
final class CompareResult extends Model
{
    /** @var list<PublicCatalogItem> */
    public readonly array $items;
    public readonly ?array $priceComparison;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->items = $this->listOf("items", PublicCatalogItem::class);
        $this->priceComparison = $this->arr("priceComparison");
    }
}
