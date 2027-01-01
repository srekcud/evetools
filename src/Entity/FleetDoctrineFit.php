<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\FleetDoctrineFitRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: FleetDoctrineFitRepository::class)]
#[ORM\Table(name: 'fleet_doctrine_fits')]
#[ORM\Index(columns: ['doctrine_id'])]
class FleetDoctrineFit
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;
    #[ORM\ManyToOne(targetEntity: FleetDoctrine::class, inversedBy: 'fits')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private FleetDoctrine $doctrine;
    #[ORM\Column(type: 'text')]
    private string $name = '';
    #[ORM\Column(type: 'text')]
    private string $eft = '';
    #[ORM\Column(type: 'integer')]
    private int $hullTypeId;
    #[ORM\Column(type: 'string', length: 255)]
    private string $hullName = '';
    /** @var list<array{typeId: int, typeName: string, kind: string}> */
    #[ORM\Column(type: 'json')]
    private array $entries = [];
    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $unresolvedNames = [];

    public function __construct()
    {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getDoctrine(): FleetDoctrine
    {
        return $this->doctrine;
    }

    public function setDoctrine(FleetDoctrine $doctrine): static
    {
        $this->doctrine = $doctrine;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getEft(): string
    {
        return $this->eft;
    }

    public function setEft(string $eft): static
    {
        $this->eft = $eft;

        return $this;
    }

    public function getHullTypeId(): int
    {
        return $this->hullTypeId;
    }

    public function setHullTypeId(int $hullTypeId): static
    {
        $this->hullTypeId = $hullTypeId;

        return $this;
    }

    public function getHullName(): string
    {
        return $this->hullName;
    }

    public function setHullName(string $hullName): static
    {
        $this->hullName = $hullName;

        return $this;
    }

    /**
     * @return list<array{typeId: int, typeName: string, kind: string}>
     */
    public function getEntries(): array
    {
        return $this->entries;
    }

    /**
     * @param list<array{typeId: int, typeName: string, kind: string}> $entries
     */
    public function setEntries(array $entries): static
    {
        $this->entries = $entries;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getUnresolvedNames(): array
    {
        return $this->unresolvedNames;
    }

    /**
     * @param list<string> $unresolvedNames
     */
    public function setUnresolvedNames(array $unresolvedNames): static
    {
        $this->unresolvedNames = $unresolvedNames;

        return $this;
    }
}
