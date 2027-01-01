<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CorporationStructureRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: CorporationStructureRepository::class)]
#[ORM\Table(name: 'corporation_structures')]
#[ORM\Index(name: 'idx_corporation_structures_corporation', columns: ['corporation_id'])]
class CorporationStructure
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\Column(type: 'bigint')]
    private int $corporationId;

    #[ORM\Column(type: 'bigint', unique: true)]
    private int $structureId;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $name = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $typeId = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $systemId = null;

    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $state = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $fuelExpiresAt = null;

    /**
     * @var list<string>
     */
    #[ORM\Column(type: 'json')]
    private array $offlineServiceNames = [];

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $syncedAt;

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getCorporationId(): int
    {
        return $this->corporationId;
    }

    public function setCorporationId(int $corporationId): static
    {
        $this->corporationId = $corporationId;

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

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getTypeId(): ?int
    {
        return $this->typeId;
    }

    public function setTypeId(?int $typeId): static
    {
        $this->typeId = $typeId;

        return $this;
    }

    public function getSystemId(): ?int
    {
        return $this->systemId;
    }

    public function setSystemId(?int $systemId): static
    {
        $this->systemId = $systemId;

        return $this;
    }

    public function getState(): ?string
    {
        return $this->state;
    }

    public function setState(?string $state): static
    {
        $this->state = $state;

        return $this;
    }

    public function getFuelExpiresAt(): ?\DateTimeImmutable
    {
        return $this->fuelExpiresAt;
    }

    public function setFuelExpiresAt(?\DateTimeImmutable $fuelExpiresAt): static
    {
        $this->fuelExpiresAt = $fuelExpiresAt;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getOfflineServiceNames(): array
    {
        return $this->offlineServiceNames;
    }

    /**
     * @param list<string> $offlineServiceNames
     */
    public function setOfflineServiceNames(array $offlineServiceNames): static
    {
        $this->offlineServiceNames = $offlineServiceNames;

        return $this;
    }

    public function getSyncedAt(): \DateTimeImmutable
    {
        return $this->syncedAt;
    }

    public function setSyncedAt(\DateTimeImmutable $syncedAt): static
    {
        $this->syncedAt = $syncedAt;

        return $this;
    }
}
