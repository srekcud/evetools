<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class CharacterSkills
{
    /**
     * @param array<int, int>|null $levelsBySkillId null when the skills of the character were never synchronised
     */
    private function __construct(private ?array $levelsBySkillId)
    {
    }

    /**
     * @param array<int, int> $levelsBySkillId a skill the synchronisation did not return is untrained
     */
    public static function synchronised(array $levelsBySkillId): self
    {
        return new self($levelsBySkillId);
    }

    public static function neverSynchronised(): self
    {
        return new self(null);
    }

    public function levelOf(int $skillId): ?int
    {
        if (null === $this->levelsBySkillId) {
            return null;
        }

        return $this->levelsBySkillId[$skillId] ?? 0;
    }
}
