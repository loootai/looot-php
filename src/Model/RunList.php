<?php

declare(strict_types=1);

namespace Looot\Model;

/** GET /v1/runs, newest first. nextCursor is null on the last page. */
final class RunList extends Model
{
    /** @var list<RunSummary> */
    public readonly array $runs;
    public readonly ?string $nextCursor;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->runs = $this->listOf("runs", RunSummary::class);
        $this->nextCursor = $this->str("nextCursor");
    }
}
