<?php

declare(strict_types=1);

namespace Looot\Model;

/** GET /v1/top-ups. */
final class TopUpList extends Model
{
    /** @var list<array<string, mixed>> */
    public readonly array $topUps;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->topUps = $this->arr("topUps") ?? [];
    }
}
