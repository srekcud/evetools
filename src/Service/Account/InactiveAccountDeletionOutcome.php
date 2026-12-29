<?php

declare(strict_types=1);

namespace App\Service\Account;

enum InactiveAccountDeletionOutcome
{
    case Deleted;
    case Failed;
    case Skipped;
}
