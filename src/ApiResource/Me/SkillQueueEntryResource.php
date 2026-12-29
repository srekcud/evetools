<?php

declare(strict_types=1);

namespace App\ApiResource\Me;

class SkillQueueEntryResource
{
    public string $characterId;

    public ?int $skillId = null;

    public ?string $skillName = null;

    public ?int $finishedLevel = null;

    public ?string $finishDate = null;

    public ?int $queueSize = null;

    public bool $unknown = false;
}
