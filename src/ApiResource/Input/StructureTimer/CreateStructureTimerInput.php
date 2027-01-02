<?php

declare(strict_types=1);

namespace App\ApiResource\Input\StructureTimer;

use App\Entity\StructureTimer;
use App\Enum\StructureTimerKind;
use Symfony\Component\Validator\Constraints as Assert;

class CreateStructureTimerInput
{
    #[Assert\Positive]
    public int $corporationId;

    #[Assert\Choice(callback: [StructureTimerKind::class, 'manualValues'])]
    public string $kind;

    #[Assert\Positive]
    public int $solarSystemId;

    #[Assert\Length(max: StructureTimer::NAME_MAX_LENGTH)]
    public ?string $structureName = null;

    #[Assert\NotBlank]
    #[Assert\DateTime(format: \DateTimeInterface::ATOM)]
    public string $exitAt;

    #[Assert\Length(max: StructureTimer::NOTE_MAX_LENGTH)]
    public ?string $note = null;
}
