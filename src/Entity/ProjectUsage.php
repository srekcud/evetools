<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class ProjectUsage
{
    private function __construct(
        #[ORM\Column(type: 'boolean', options: ['default' => true])]
        private bool $private,
        #[ORM\Column(type: 'boolean', options: ['default' => false])]
        private bool $personalUse,
    ) {
    }

    public static function privateProject(): self
    {
        return new self(true, false);
    }

    public static function reaching(bool $private, bool $personalUse): self
    {
        return new self($private, $personalUse);
    }

    public function shared(): self
    {
        return $this;
    }

    public function madePrivate(): self
    {
        return $this;
    }

    public function forPersonalUse(): self
    {
        return $this;
    }

    public function isPrivate(): bool
    {
        return $this->private;
    }

    public function isPersonalUse(): bool
    {
        return $this->personalUse;
    }
}
