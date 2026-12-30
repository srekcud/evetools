<?php

declare(strict_types=1);

namespace App\Doctrine\Timing;

use Doctrine\ORM\Internal\Hydration\ArrayHydrator;

final class TimedArrayHydrator extends ArrayHydrator
{
    use TimesHydratedRows;
}
