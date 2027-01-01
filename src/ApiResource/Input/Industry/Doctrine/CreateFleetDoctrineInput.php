<?php

declare(strict_types=1);

namespace App\ApiResource\Input\Industry\Doctrine;

use App\Entity\FleetDoctrine;
use Symfony\Component\Validator\Constraints as Assert;

class CreateFleetDoctrineInput
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: FleetDoctrine::MAXIMUM_NAME_LENGTH)]
    public ?string $name = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: FleetDoctrine::MAXIMUM_EFT_LENGTH)]
    public ?string $eft = null;
}
