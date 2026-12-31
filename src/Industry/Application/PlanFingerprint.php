<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\ActivityKind;

final readonly class PlanFingerprint
{
    public static function of(ProductionPlanRequest $request, SystemCostIndices $costIndices): string
    {
        $copyIndexByStructureId = [];
        $structuresById = [];
        foreach ($request->structures as $structure) {
            $structuresById[$structure->id] = $structure;
            $solarSystemId = $request->favoriteSystems->systemOrFavorite($structure, ActivityKind::Copying);
            $copyIndexByStructureId[$structure->id] = null === $solarSystemId ? null : $costIndices->costIndexOf($solarSystemId, ActivityKind::Copying);
        }
        ksort($structuresById);
        ksort($copyIndexByStructureId);

        $blacklist = $request->blacklist;
        sort($blacklist);

        return hash('xxh128', var_export([
            $request->targets,
            $structuresById,
            $request->favoriteSystems,
            $blacklist,
            self::sortedByKey($request->startingStock),
            $request->selectionPolicy,
            self::sortedByKey($request->ownedBlueprints),
            self::sortedByKey($request->workStructures),
            self::sortedByKey($request->inventedCopyRuns),
            $request->keepsEveryTarget,
            $copyIndexByStructureId,
        ], true));
    }

    /**
     * @template TKey of array-key
     * @template TValue
     *
     * @param array<TKey, TValue> $values
     *
     * @return array<TKey, TValue>
     */
    private static function sortedByKey(array $values): array
    {
        ksort($values);

        return $values;
    }
}
