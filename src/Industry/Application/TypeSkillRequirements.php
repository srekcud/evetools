<?php

declare(strict_types=1);

namespace App\Industry\Application;

interface TypeSkillRequirements
{
    /**
     * @return list<array{skillId: int, level: int}>
     */
    public function of(int $typeId): array;
}
