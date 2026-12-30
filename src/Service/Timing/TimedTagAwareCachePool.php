<?php

declare(strict_types=1);

namespace App\Service\Timing;

use Symfony\Component\Cache\Adapter\TraceableTagAwareAdapter;

final class TimedTagAwareCachePool extends TraceableTagAwareAdapter implements TimedPool
{
    use RecordsCachePoolTime;
}
