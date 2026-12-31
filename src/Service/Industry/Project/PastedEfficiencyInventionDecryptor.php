<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\User;
use App\Industry\Application\Decryptors;
use App\Industry\Application\InventionCatalog;
use App\Industry\Domain\Decryptor;
use App\Industry\Domain\DecryptorsGivingEfficiency;
use App\Industry\Domain\InventionOutcome;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Industry\AnalysisSolarSystems;
use App\Service\Industry\ProfitMarginService;

final readonly class PastedEfficiencyInventionDecryptor
{
    public function __construct(
        private Decryptors $decryptors,
        private InventionCatalog $inventions,
        private ProfitMarginService $profitMargin,
        private IndustryUserSettingsRepository $settings,
    ) {
    }

    /**
     * @param list<array{typeId: int, typeName: string, meLevel: int, teLevel: int, runs: int, inventionSourceTypeId?: ?int, inventionDecryptorTypeId?: ?int, ignoredMeLevel?: ?int, ignoredTeLevel?: ?int}> $items
     *
     * @return list<array{typeId: int, typeName: string, meLevel: int, teLevel: int, runs: int, inventionSourceTypeId?: ?int, inventionDecryptorTypeId?: ?int, ignoredMeLevel?: ?int, ignoredTeLevel?: ?int}>
     *
     * @throws \InvalidArgumentException when the efficiencies of an item are not valid levels
     */
    public function resolve(User $owner, array $items, bool $excludesInvention): array
    {
        if ($excludesInvention) {
            return $items;
        }

        $this->inventions->preload(array_values(array_unique(array_column($items, 'typeId'))));

        $decryptorOfProductTypeId = [];
        $resolved = [];
        foreach ($items as $item) {
            $recipe = $this->inventions->inventionOf($item['typeId'], $item['inventionSourceTypeId'] ?? null);
            if (null === $recipe) {
                $resolved[] = $item;
                continue;
            }

            $explicitDecryptorTypeId = $item['inventionDecryptorTypeId'] ?? null;
            if (null !== $explicitDecryptorTypeId) {
                $decryptorOfProductTypeId[$item['typeId']] ??= $this->decryptors->ofType($explicitDecryptorTypeId);
                $resolved[] = $item;
                continue;
            }

            $typed = [new MaterialEfficiency($item['meLevel']), new TimeEfficiency($item['teLevel'])];
            $decryptor = \array_key_exists($item['typeId'], $decryptorOfProductTypeId)
                ? $decryptorOfProductTypeId[$item['typeId']]
                : $this->decryptorGiving($owner, $item, $recipe->baseRuns, ...$typed);
            $decryptorOfProductTypeId[$item['typeId']] = $decryptor;

            $resolved[] = $this->alignedOn($item, InventionOutcome::of($recipe->baseRuns, $decryptor), $decryptor, $typed);
        }

        return $resolved;
    }

    /**
     * @param array{typeId: int, typeName: string, meLevel: int, teLevel: int, runs: int, inventionSourceTypeId?: ?int, inventionDecryptorTypeId?: ?int, ignoredMeLevel?: ?int, ignoredTeLevel?: ?int} $item
     * @param array{MaterialEfficiency, TimeEfficiency}                                                                                                                                              $typed
     *
     * @return array{typeId: int, typeName: string, meLevel: int, teLevel: int, runs: int, inventionSourceTypeId?: ?int, inventionDecryptorTypeId?: ?int, ignoredMeLevel?: ?int, ignoredTeLevel?: ?int}
     */
    private function alignedOn(array $item, InventionOutcome $outcome, ?Decryptor $decryptor, array $typed): array
    {
        $aligned = $outcome->materialEfficiency->value === $typed[0]->value && $outcome->timeEfficiency->value === $typed[1]->value;
        if (null !== $decryptor) {
            $item['inventionDecryptorTypeId'] = $decryptor->typeId;
        } elseif (!$aligned) {
            $item['ignoredMeLevel'] = $typed[0]->value;
            $item['ignoredTeLevel'] = $typed[1]->value;
        }
        $item['meLevel'] = $outcome->materialEfficiency->value;
        $item['teLevel'] = $outcome->timeEfficiency->value;

        return $item;
    }

    /**
     * @param array{typeId: int, typeName: string, meLevel: int, teLevel: int, runs: int, inventionSourceTypeId?: ?int, inventionDecryptorTypeId?: ?int, ignoredMeLevel?: ?int, ignoredTeLevel?: ?int} $item
     */
    private function decryptorGiving(User $owner, array $item, Runs $baseRuns, MaterialEfficiency $materialEfficiency, TimeEfficiency $timeEfficiency): ?Decryptor
    {
        $candidates = DecryptorsGivingEfficiency::among($this->decryptors->all(), $baseRuns, $materialEfficiency, $timeEfficiency);
        if ([] === $candidates) {
            return null;
        }
        if (1 === \count($candidates)) {
            return $candidates[0];
        }

        return $this->cheapestToInvent($owner, $item, $candidates);
    }

    /**
     * @param array{typeId: int, typeName: string, meLevel: int, teLevel: int, runs: int, inventionSourceTypeId?: ?int, inventionDecryptorTypeId?: ?int, ignoredMeLevel?: ?int, ignoredTeLevel?: ?int} $item
     * @param non-empty-list<Decryptor>                                                                                                                                                              $candidates
     */
    private function cheapestToInvent(User $owner, array $item, array $candidates): Decryptor
    {
        $solarSystems = AnalysisSolarSystems::resolve(null, $this->settings->findOneBy(['user' => $owner]));
        $analysis = $this->profitMargin->analyzeInvention(
            $item['typeId'],
            $item['runs'],
            $item['meLevel'],
            $item['teLevel'],
            $solarSystems->manufacturingSolarSystemId,
            $solarSystems->reactionSolarSystemId,
            $owner,
            null,
            $item['inventionSourceTypeId'] ?? null,
            $candidates,
        );

        $costByDecryptorTypeId = [];
        foreach ($analysis['options'] as $option) {
            if (null !== $option['decryptorTypeId'] && null !== $option['inventionCost']) {
                $costByDecryptorTypeId[$option['decryptorTypeId']] = $option['inventionCost'];
            }
        }

        usort($candidates, static fn (Decryptor $first, Decryptor $second): int => self::inventionRankOf($first, $costByDecryptorTypeId) <=> self::inventionRankOf($second, $costByDecryptorTypeId));

        return $candidates[0];
    }

    /**
     * @param array<int, float> $costByDecryptorTypeId
     *
     * @return array{int, float, int} unknown costs after known ones, then the lowest cost, then the smallest type id
     */
    private static function inventionRankOf(Decryptor $decryptor, array $costByDecryptorTypeId): array
    {
        if (!\array_key_exists($decryptor->typeId, $costByDecryptorTypeId)) {
            return [1, 0.0, $decryptor->typeId];
        }

        return [0, $costByDecryptorTypeId[$decryptor->typeId], $decryptor->typeId];
    }
}
