<?php

declare(strict_types=1);

namespace App\Doctrine\Timing;

use Doctrine\ORM\Internal\Hydration\ObjectHydrator;

final class TimedObjectHydrator extends ObjectHydrator
{
    use TimesHydratedRows;
}
