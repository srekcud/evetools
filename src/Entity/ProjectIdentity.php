<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class ProjectIdentity
{
    public const int MAXIMUM_NAME_LENGTH = 255;

    private function __construct(
        #[ORM\Column(type: 'string', length: self::MAXIMUM_NAME_LENGTH, nullable: true)]
        private ?string $name,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $notes,
    ) {
    }

    public static function unnamed(): self
    {
        return new self(null, null);
    }

    public function renamed(?string $name): self
    {
        return new self($name, $this->notes);
    }

    public function withNotes(?string $notes): self
    {
        return new self($this->name, $notes);
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }
}
