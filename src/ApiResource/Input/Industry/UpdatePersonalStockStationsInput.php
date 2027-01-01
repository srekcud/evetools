<?php

declare(strict_types=1);

namespace App\ApiResource\Input\Industry;

use Symfony\Component\Validator\Constraints as Assert;

class UpdatePersonalStockStationsInput
{
    public const int MAXIMUM_STATIONS = 100;

    /**
     * @var list<int>|null
     */
    #[Assert\NotNull]
    #[Assert\Count(max: self::MAXIMUM_STATIONS)]
    #[Assert\Unique]
    #[Assert\All([new Assert\Type('int'), new Assert\Positive()])]
    public ?array $locationIds = null;
}
