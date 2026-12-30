<?php

declare(strict_types=1);

namespace App\Doctrine\Timing;

use Doctrine\ORM\Internal\Hydration\ScalarHydrator;

final class TimedScalarHydrator extends ScalarHydrator
{
    use TimesHydratedRows;
}
