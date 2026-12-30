<?php

declare(strict_types=1);

namespace App\Service\Timing;

use Symfony\Component\Cache\Adapter\TraceableAdapter;

final class TimedCachePool extends TraceableAdapter implements TimedPool
{
    use RecordsCachePoolTime;
}
