<?php

declare(strict_types=1);

namespace App\ApiResource\Input\Intel;

use Symfony\Component\Validator\Constraints as Assert;

class ResolveIntelPilotsInput
{
    public const int MAXIMUM_NAMES = 50;
    public const int MAXIMUM_NAME_LENGTH = 100;

    /** @var list<string>|null */
    #[Assert\NotNull]
    #[Assert\Count(max: self::MAXIMUM_NAMES)]
    #[Assert\All([
        new Assert\Type('string'),
        new Assert\NotBlank(normalizer: 'trim'),
        new Assert\Length(max: self::MAXIMUM_NAME_LENGTH),
    ])]
    public ?array $names = null;
}
