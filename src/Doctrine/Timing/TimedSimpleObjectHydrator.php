<?php

declare(strict_types=1);

namespace App\Doctrine\Timing;

use Doctrine\ORM\Internal\Hydration\SimpleObjectHydrator;

final class TimedSimpleObjectHydrator extends SimpleObjectHydrator
{
    use TimesHydratedRows;
}
