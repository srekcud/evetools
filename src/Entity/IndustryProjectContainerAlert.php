<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\IndustryProjectContainerAlertRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: IndustryProjectContainerAlertRepository::class)]
#[ORM\Table(name: 'industry_project_container_alerts')]
#[ORM\UniqueConstraint(columns: ['project_id', 'location_id'])]
class IndustryProjectContainerAlert
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: IndustryProject::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private IndustryProject $project;

    #[ORM\Column(type: 'bigint')]
    private int $locationId;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $notifiedAt;

    public function __construct(IndustryProject $project, int $locationId, \DateTimeImmutable $notifiedAt)
    {
        $this->id = Uuid::v7();
        $this->project = $project;
        $this->locationId = $locationId;
        $this->notifiedAt = $notifiedAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getProject(): IndustryProject
    {
        return $this->project;
    }

    public function getLocationId(): int
    {
        return $this->locationId;
    }

    public function getNotifiedAt(): \DateTimeImmutable
    {
        return $this->notifiedAt;
    }
}
