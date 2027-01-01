<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StructureNotificationReceiptRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: StructureNotificationReceiptRepository::class)]
#[ORM\Table(name: 'structure_notification_receipts')]
#[ORM\UniqueConstraint(name: 'uniq_structure_notification_receipt_user_notification', columns: ['user_id', 'notification_id'])]
class StructureNotificationReceipt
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
    private int $notificationId;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $receivedAt;

    public function __construct(User $user, int $notificationId, \DateTimeImmutable $receivedAt)
    {
        $this->user = $user;
        $this->notificationId = $notificationId;
        $this->receivedAt = $receivedAt;
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getNotificationId(): int
    {
        return $this->notificationId;
    }

    public function getReceivedAt(): \DateTimeImmutable
    {
        return $this->receivedAt;
    }
}
