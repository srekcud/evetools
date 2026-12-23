<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Esi;

use App\Industry\Application\SystemCostIndices;
use App\Industry\Domain\ActivityKind;
use App\Service\Industry\EsiCostIndexService;
use Symfony\Contracts\Service\ResetInterface;

final class EsiSystemCostIndices implements SystemCostIndices, ResetInterface
{
    /** @var array<int, array<string, float|null>> by solar system, then by activity */
    private array $costIndices = [];

    public function __construct(private readonly EsiCostIndexService $esiCostIndexService)
    {
    }

    public function reset(): void
    {
        $this->costIndices = [];
    }

    public function costIndexOf(int $solarSystemId, ActivityKind $activity): ?float
    {
        if (!\array_key_exists($activity->name, $this->costIndices[$solarSystemId] ?? [])) {
            $this->costIndices[$solarSystemId][$activity->name] = $this->esiCostIndexService->getCostIndex($solarSystemId, self::esiActivityOf($activity));
        }

        return $this->costIndices[$solarSystemId][$activity->name];
    }

    private static function esiActivityOf(ActivityKind $activity): string
    {
        return match ($activity) {
            ActivityKind::Manufacturing => 'manufacturing',
            ActivityKind::Reaction => 'reaction',
            ActivityKind::Copying => 'copying',
            ActivityKind::Invention => 'invention',
            ActivityKind::ResearchMaterial => 'researching_material_efficiency',
            ActivityKind::ResearchTime => 'researching_time_efficiency',
        };
    }
}
