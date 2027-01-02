<?php

declare(strict_types=1);

namespace App\ApiResource\Input\Industry\Doctrine;

use Symfony\Component\Validator\Constraints as Assert;

class RestockFleetDoctrineLossesInput
{
    public const int DEFAULT_DAYS = 7;
    public const int MINIMUM_DAYS = 1;
    public const int MAXIMUM_DAYS = 30;

    #[Assert\Range(min: self::MINIMUM_DAYS, max: self::MAXIMUM_DAYS)]
    public int $days = self::DEFAULT_DAYS;
}
