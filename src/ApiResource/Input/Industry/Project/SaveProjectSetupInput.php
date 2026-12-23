<?php

declare(strict_types=1);

namespace App\ApiResource\Input\Industry\Project;

class SaveProjectSetupInput
{
    /** @var array<string, string|null> */
    public array $workStations = [];

    /** @var list<int>|null */
    public ?array $blacklistTypeIds = null;

    /** @var array<int|string, string> */
    public array $markets = [];
}
