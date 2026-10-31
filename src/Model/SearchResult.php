<?php

declare(strict_types=1);

namespace Looot\Model;

/** GET /v1/catalog/search. nextOffset is null on the last page. */
final class SearchResult extends Model
{
    public readonly ?string $query;
    public readonly ?int $total;
    /** @var list<SearchRow> */
    public readonly array $endpoints;
    public readonly ?int $nextOffset;
    public readonly ?string $prefer;
    public readonly ?array $warnings;
    public readonly mixed $priceHint;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->query = $this->str("query");
        $this->total = $this->int("total");
        $this->endpoints = $this->listOf("endpoints", SearchRow::class);
        $this->nextOffset = $this->int("nextOffset");
        $this->prefer = $this->str("prefer");
        $this->warnings = $this->arr("warnings");
        $this->priceHint = $data["priceHint"] ?? null;
    }
}
