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
        return new self(self::normalizedName($name), $this->notes);
    }

    public function withNotes(?string $notes): self
    {
        return new self($this->name, '' === $notes ? null : $notes);
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    private static function normalizedName(?string $name): ?string
    {
        if (null === $name) {
            return null;
        }

        $trimmed = trim($name);

        if ('' === $trimmed) {
            return null;
        }

        if (mb_strlen($trimmed) > self::MAXIMUM_NAME_LENGTH) {
            throw new \InvalidArgumentException(sprintf('A project name holds at most %d characters.', self::MAXIMUM_NAME_LENGTH));
        }

        return $trimmed;
    }
}
