<?php

declare(strict_types=1);

namespace Looot;

/** Was the answer any good. A completed run can be a Miss. Run::$outcome stays a string. */
enum RunOutcome: string
{
    case Hit = 'hit';
    case Weak = 'weak';
    case Miss = 'miss';
    case Error = 'error';
    case Rejected = 'rejected';
    case Skipped = 'skipped';
    case Pending = 'pending';
}
