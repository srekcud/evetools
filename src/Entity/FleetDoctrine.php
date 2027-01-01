<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\FleetDoctrineRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: FleetDoctrineRepository::class)]
#[ORM\Table(name: 'fleet_doctrines')]
#[ORM\Index(columns: ['owner_id'])]
class FleetDoctrine
{
    public const int MAXIMUM_PER_OWNER = 50;
    public const int MAXIMUM_FITS = 30;
    public const int MAXIMUM_NAME_LENGTH = 80;
    public const int MAXIMUM_EFT_LENGTH = 20_000;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $owner;
    #[ORM\Column(type: 'string', length: self::MAXIMUM_NAME_LENGTH)]
    private string $name = '';
    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;
    /** @var Collection<int, FleetDoctrineFit> */
    #[ORM\OneToMany(targetEntity: FleetDoctrineFit::class, mappedBy: 'doctrine', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $fits;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
        $this->fits = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function setOwner(User $owner): static
    {
        $this->owner = $owner;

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

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return Collection<int, FleetDoctrineFit>
     */
    public function getFits(): Collection
    {
        return $this->fits;
    }

    public function addFit(FleetDoctrineFit $fit): static
    {
        if (!$this->fits->contains($fit)) {
            $this->fits->add($fit);
            $fit->setDoctrine($this);
        }

        return $this;
    }

    public function removeFit(FleetDoctrineFit $fit): static
    {
        $this->fits->removeElement($fit);

        return $this;
    }
}
