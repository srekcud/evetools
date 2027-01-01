<?php

declare(strict_types=1);

namespace App\ApiResource\Input\Intel;

use Symfony\Component\Validator\Constraints as Assert;

class IntelAlertInput
{
    #[Assert\Sequentially([
        new Assert\NotNull(),
        new Assert\Type('int'),
        new Assert\Range(min: 1, max: RelayedIntelReportInput::MAXIMUM_SOLAR_SYSTEM_ID),
    ])]
    public mixed $solarSystemId = null;

    #[Assert\Type('int')]
    #[Assert\Range(min: 0, max: RelayedIntelReportInput::MAXIMUM_HOSTILE_COUNT)]
    public mixed $hostileCount = null;

    #[Assert\Sequentially([
        new Assert\NotNull(),
        new Assert\Type('string'),
        new Assert\NotBlank(normalizer: 'trim'),
        new Assert\Length(max: RelayedIntelReportInput::MAXIMUM_NAME_LENGTH),
    ])]
    public mixed $channel = null;
}
