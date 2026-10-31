<?php

declare(strict_types=1);

namespace Looot\Model;

/** POST /v1/capability-requests: your ask for a missing provider or job. */
final class CapabilityRequest extends Model
{
    public readonly ?string $requestId;
    public readonly ?string $title;
    public readonly ?string $description;
    public readonly ?string $status;
    public readonly ?string $createdAt;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->requestId = $this->str("requestId");
        $this->title = $this->str("title");
        $this->description = $this->str("description");
        $this->status = $this->str("status");
        $this->createdAt = $this->str("createdAt");
    }
}
