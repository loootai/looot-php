<?php

declare(strict_types=1);

namespace Looot\Model;

/** GET /v1/discover: up to 5 candidates and the meta block. */
final class DiscoverResult extends Model
{
    /** @var list<SearchRow> */
    public readonly array $candidates;
    public readonly ?array $meta;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->candidates = $this->listOf("candidates", SearchRow::class);
        $this->meta = $this->arr("meta");
    }
}
