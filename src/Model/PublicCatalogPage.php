<?php

declare(strict_types=1);

namespace Looot\Model;

/** GET /v1/public-catalog. nextCursor is null on the last page. */
final class PublicCatalogPage extends Model
{
    /** @var list<PublicCatalogItem> */
    public readonly array $items;
    public readonly ?string $catalogDigest;
    public readonly ?string $nextCursor;
    public readonly ?array $unsuppliedJobs;
    public readonly ?array $warnings;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->items = $this->listOf("items", PublicCatalogItem::class);
        $this->catalogDigest = $this->str("catalogDigest");
        $this->nextCursor = $this->str("nextCursor");
        $this->unsuppliedJobs = $this->arr("unsuppliedJobs");
        $this->warnings = $this->arr("warnings");
    }
}
