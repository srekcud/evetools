<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\StructureFuelStage;
use App\Repository\StructureFuelAlertRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: StructureFuelAlertRepository::class)]
#[ORM\Table(name: 'structure_fuel_alerts')]
#[ORM\UniqueConstraint(name: 'uniq_structure_fuel_alert_user_structure_stage', columns: ['user_id', 'structure_id', 'stage'])]
class StructureFuelAlert
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'bigint')]
    private int $structureId;

    #[ORM\Column(type: 'string', length: 16, enumType: StructureFuelStage::class)]
    private StructureFuelStage $stage;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $fuelExpiresAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $sentAt;

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getStructureId(): int
    {
        return $this->structureId;
    }

    public function setStructureId(int $structureId): static
    {
        $this->structureId = $structureId;

        return $this;
    }

    public function getStage(): StructureFuelStage
    {
        return $this->stage;
    }

    public function setStage(StructureFuelStage $stage): static
    {
        $this->stage = $stage;

        return $this;
    }

    public function getFuelExpiresAt(): \DateTimeImmutable
    {
        return $this->fuelExpiresAt;
    }

    public function setFuelExpiresAt(\DateTimeImmutable $fuelExpiresAt): static
    {
        $this->fuelExpiresAt = $fuelExpiresAt;

        return $this;
    }

    public function getSentAt(): \DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function setSentAt(\DateTimeImmutable $sentAt): static
    {
        $this->sentAt = $sentAt;

        return $this;
    }
}
