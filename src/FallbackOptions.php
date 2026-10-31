<?php

declare(strict_types=1);

namespace Looot;

/**
 * The fallback object on a run. Every field is optional; unset fields are not sent and the
 * gateway uses its default (on, 3 attempts, balanced, capped at the sum of the attempted prices).
 */
final class FallbackOptions
{
    /**
     * @param bool|null $enabled false turns fallback off.
     * @param int|null $maxAttempts Providers tried, 1 to 10.
     * @param float|null $maxCostUsd Cap for the whole route, above 0 and at most 100. Can only lower the default.
     * @param Prefer|string|null $prefer cheapest, reliable, fastest or balanced.
     * @param list<string>|null $exclude Up to 50 endpoint or provider ids.
     * @param bool|null $stopAtFirstMiss Stop at the first empty answer.
     */
    public function __construct(
        public readonly ?bool $enabled = null,
        public readonly ?int $maxAttempts = null,
        public readonly ?float $maxCostUsd = null,
        public readonly Prefer|string|null $prefer = null,
        public readonly ?array $exclude = null,
        public readonly ?bool $stopAtFirstMiss = null,
    ) {
    }

    /** @return array<string, mixed> The wire shape, unset fields dropped. */
    public function toArray(): array
    {
        return array_filter([
            'enabled' => $this->enabled,
            'maxAttempts' => $this->maxAttempts,
            'maxCostUsd' => $this->maxCostUsd,
            'prefer' => $this->prefer instanceof Prefer ? $this->prefer->value : $this->prefer,
            'exclude' => $this->exclude,
            'stopAtFirstMiss' => $this->stopAtFirstMiss,
        ], static fn ($v) => $v !== null);
    }
}
