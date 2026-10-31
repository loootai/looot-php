<?php

declare(strict_types=1);

namespace Looot\Model;

/** GET /v1/catalog/endpoints. nextCursor is null on the last page. */
final class EndpointPage extends Model
{
    /** @var list<SearchRow> */
    public readonly array $endpoints;
    public readonly ?string $nextCursor;
    public readonly ?array $facets;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->endpoints = $this->listOf("endpoints", SearchRow::class);
        $this->nextCursor = $this->str("nextCursor");
        $this->facets = $this->arr("facets");
    }
}
