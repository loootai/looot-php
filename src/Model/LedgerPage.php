<?php

declare(strict_types=1);

namespace Looot\Model;

/** GET /v1/ledger, newest first. nextCursor is null on the last page. */
final class LedgerPage extends Model
{
    /** @var list<array<string, mixed>> */
    public readonly array $entries;
    public readonly ?string $nextCursor;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->entries = $this->arr("entries") ?? [];
        $this->nextCursor = $this->str("nextCursor");
    }
}
