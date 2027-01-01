<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\StructureTimerKind;
use App\Enum\StructureTimerSource;
use App\Repository\StructureTimerRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: StructureTimerRepository::class)]
#[ORM\Table(name: 'structure_timers')]
#[ORM\Index(name: 'idx_structure_timer_corporation_exit', columns: ['corporation_id', 'exit_at'])]
class StructureTimer
{
    public const int NAME_MAX_LENGTH = 120;
    public const int NOTE_MAX_LENGTH = 255;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\Column(type: 'bigint')]
    private int $corporationId;

    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?int $structureId;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $structureTypeId;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $solarSystemId;

    #[ORM\Column(type: 'string', length: self::NAME_MAX_LENGTH, nullable: true)]
    private ?string $structureName;

    #[ORM\Column(type: 'string', length: 16, enumType: StructureTimerKind::class)]
    private StructureTimerKind $kind;

    #[ORM\Column(type: 'string', length: 16, enumType: StructureTimerSource::class)]
    private StructureTimerSource $source;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $exitAt;

    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?int $notificationId;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy;

    #[ORM\Column(type: 'string', length: self::NOTE_MAX_LENGTH, nullable: true)]
    private ?string $note;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $reminderSentAt = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        int $corporationId,
        StructureTimerKind $kind,
        StructureTimerSource $source,
        \DateTimeImmutable $exitAt,
        \DateTimeImmutable $createdAt,
        ?int $structureId = null,
        ?int $structureTypeId = null,
        ?int $solarSystemId = null,
        ?string $structureName = null,
        ?int $notificationId = null,
        ?User $createdBy = null,
        ?string $note = null,
    ) {
        $this->corporationId = $corporationId;
        $this->kind = $kind;
        $this->source = $source;
        $this->exitAt = $exitAt;
        $this->createdAt = $createdAt;
        $this->structureId = $structureId;
        $this->structureTypeId = $structureTypeId;
        $this->solarSystemId = $solarSystemId;
        $this->structureName = $structureName;
        $this->notificationId = $notificationId;
        $this->createdBy = $createdBy;
        $this->note = $note;
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getCorporationId(): int
    {
        return $this->corporationId;
    }

    public function getStructureId(): ?int
    {
        return $this->structureId;
    }

    public function getStructureTypeId(): ?int
    {
        return $this->structureTypeId;
    }

    public function getSolarSystemId(): ?int
    {
        return $this->solarSystemId;
    }

    public function getStructureName(): ?string
    {
        return $this->structureName;
    }

    public function getKind(): StructureTimerKind
    {
        return $this->kind;
    }

    public function getSource(): StructureTimerSource
    {
        return $this->source;
    }

    public function getExitAt(): \DateTimeImmutable
    {
        return $this->exitAt;
    }

    public function getNotificationId(): ?int
    {
        return $this->notificationId;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getReminderSentAt(): ?\DateTimeImmutable
    {
        return $this->reminderSentAt;
    }

    public function markReminderSent(\DateTimeImmutable $sentAt): void
    {
        $this->reminderSentAt = $sentAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
