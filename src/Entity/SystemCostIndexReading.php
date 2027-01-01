<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\SystemCostIndexReadingRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: SystemCostIndexReadingRepository::class)]
#[ORM\Table(name: 'system_cost_index_readings')]
#[ORM\UniqueConstraint(columns: ['solar_system_id', 'activity', 'read_on'])]
#[ORM\Index(columns: ['read_on'])]
class SystemCostIndexReading
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(type: Types::INTEGER)]
    private int $solarSystemId;

    #[ORM\Column(length: 40)]
    private string $activity;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $readOn;

    #[ORM\Column(type: Types::FLOAT)]
    private float $costIndex;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $alertedAt = null;

    public function __construct(int $solarSystemId, string $activity, \DateTimeImmutable $readOn, float $costIndex)
    {
        $this->id = Uuid::v7();
        $this->solarSystemId = $solarSystemId;
        $this->activity = $activity;
        $this->readOn = $readOn;
        $this->costIndex = $costIndex;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getSolarSystemId(): int
    {
        return $this->solarSystemId;
    }

    public function getActivity(): string
    {
        return $this->activity;
    }

    public function getReadOn(): \DateTimeImmutable
    {
        return $this->readOn;
    }

    public function getCostIndex(): float
    {
        return $this->costIndex;
    }

    public function updateCostIndex(float $costIndex): void
    {
        $this->costIndex = $costIndex;
    }

    public function getAlertedAt(): ?\DateTimeImmutable
    {
        return $this->alertedAt;
    }

    public function markAlerted(\DateTimeImmutable $alertedAt): void
    {
        $this->alertedAt = $alertedAt;
    }
}
