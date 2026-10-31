<?php

declare(strict_types=1);

namespace Looot;

/** Run lifecycle. Run::$status stays a string, so a status added later still decodes. */
enum RunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case PendingProvider = 'pending_provider';
    case Completed = 'completed';
    case Failed = 'failed';
    case Blocked = 'blocked';
    case Stopped = 'stopped';
    /** Outcome uncertain; the hold stays until an operator settles it. Terminal for polling. */
    case ReconciliationPending = 'reconciliation_pending';

    public function isTerminal(): bool
    {
        return !in_array($this, [self::Queued, self::Running, self::PendingProvider], true);
    }
}
