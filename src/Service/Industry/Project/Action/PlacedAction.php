<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Enum\StructureAccessStatus;

final readonly class PlacedAction
{
    private const string NO_LINE = '-';

    /**
     * @param list<array{characterName: ?string, quantity: int}> $reservedByOthers
     * @param list<array{characterName: string|null, runs: int, count: int}> $jobs the jobs a launch of the quantity is split into, under the max runs of the blueprint and over the free slots
     */
    public function __construct(
        public string $projectId,
        public ?string $projectName,
        public PlacedActionCode $code,
        public ?string $bomLineId,
        public ?int $typeId,
        public ?string $typeName,
        public ?int $quantity,
        public ActionPlace $place,
        public ?StructureAccessStatus $access = null,
        public array $reservedByOthers = [],
        public array $jobs = [],
    ) {
    }

    public function id(): string
    {
        return sprintf('%s:%s:%s', $this->projectId, $this->code->value, $this->bomLineId ?? self::NO_LINE);
    }
}
