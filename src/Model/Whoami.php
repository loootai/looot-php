<?php

declare(strict_types=1);

namespace Looot\Model;

/** GET /v1/whoami. */
final class Whoami extends Model
{
    public readonly ?string $workspaceId;
    public readonly ?string $membershipId;
    public readonly ?string $role;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->workspaceId = $this->str("workspaceId");
        $this->membershipId = $this->str("membershipId");
        $this->role = $this->str("role");
    }
}
