<?php

declare(strict_types=1);

namespace App\Doctrine\Timing;

use App\Service\Timing\RequestTiming;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Internal\Hydration\AbstractHydrator;
use Doctrine\ORM\Query;

class TimedEntityManager extends EntityManager
{
    public function __construct(
        Connection $conn,
        Configuration $config,
        ?EventManager $eventManager,
        private readonly RequestTiming $timing,
    ) {
        parent::__construct($conn, $config, $eventManager);
    }

    public function newHydrator(string|int $hydrationMode): AbstractHydrator
    {
        return match ($hydrationMode) {
            Query::HYDRATE_OBJECT => (new TimedObjectHydrator($this))->timeWith($this->timing),
            Query::HYDRATE_ARRAY => (new TimedArrayHydrator($this))->timeWith($this->timing),
            Query::HYDRATE_SCALAR => (new TimedScalarHydrator($this))->timeWith($this->timing),
            Query::HYDRATE_SIMPLEOBJECT => (new TimedSimpleObjectHydrator($this))->timeWith($this->timing),
            default => parent::newHydrator($hydrationMode),
        };
    }
}
