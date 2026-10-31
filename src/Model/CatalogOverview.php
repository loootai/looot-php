<?php

declare(strict_types=1);

namespace Looot\Model;

/** GET /v1/catalog/overview. With a topic, jobs holds the matches; without, categories and totals. */
final class CatalogOverview extends Model
{
    public readonly ?string $revision;
    public readonly ?string $builtAt;
    public readonly ?string $depth;
    public readonly ?string $topic;
    public readonly ?int $matchCount;
    public readonly ?bool $truncated;
    /** @var array<string, mixed>|null */
    public readonly ?array $totals;
    /** @var list<array<string, mixed>> */
    public readonly array $categories;
    /** @var list<CatalogJob> */
    public readonly array $jobs;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->revision = $this->str("revision");
        $this->builtAt = $this->str("builtAt");
        $this->depth = $this->str("depth");
        $this->topic = $this->str("topic");
        $this->matchCount = $this->int("matchCount");
        $this->truncated = $this->bool("truncated");
        $this->totals = $this->arr("totals");
        $this->categories = $this->arr("categories") ?? [];
        $this->jobs = $this->listOf("jobs", CatalogJob::class);
    }
}
