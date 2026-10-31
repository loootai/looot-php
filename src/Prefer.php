<?php

declare(strict_types=1);

namespace Looot;

/** How looot ranks providers for a search, a job or a fallback route. */
enum Prefer: string
{
    case Balanced = 'balanced';
    case Cheapest = 'cheapest';
    case Reliable = 'reliable';
    case Fastest = 'fastest';
}
