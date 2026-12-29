<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectProduct;
use App\Industry\Application\Decryptors;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionCostPerRun;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Industry\AnalysisSolarSystems;
use App\Service\Industry\ProfitMarginService;

final readonly class ProjectInventionComparator
{
    public function __construct(
        private ProfitMarginService $profitMargin,
        private InventionCatalog $inventions,
        private IndustryUserSettingsRepository $settings,
        private Decryptors $decryptors,
        private ProjectInventorSkills $inventorSkills,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function compare(IndustryProject $project, ?Character $inventor): array
    {
        $owner = $project->getOwner();
        $solarSystems = AnalysisSolarSystems::resolve(null, $this->settings->findOneBy(['user' => $owner]));

        $decryptors = null;
        $entries = [];
        foreach ($this->inventedProductsOf($project) as $product) {
            if (null === $product->getInventionSourceTypeId() && [] !== $this->inventions->relicsOf($product->getTypeId())) {
                $entries[] = $this->relicNotChosenEntryOf($product);
                continue;
            }

            $invention = $this->profitMargin->analyzeInvention(
                $product->getTypeId(),
                $product->getRuns(),
                $product->getMeLevel(),
                $product->getTeLevel(),
                $solarSystems->manufacturingSolarSystemId,
                $solarSystems->reactionSolarSystemId,
                $owner,
                $inventor,
                $product->getInventionSourceTypeId(),
                $decryptors ??= $this->decryptors->all(),
            );
            $planning = $this->inventorSkills->planningOf($project->getInventionInventor(), $product->getTypeId(), $product->getInventionSourceTypeId());
            $entries[] = $this->entryOf($product, $invention, $planning->fallback);
        }

        return $entries;
    }

    /**
     * @return array<string, mixed>
     */
    private function relicNotChosenEntryOf(IndustryProjectProduct $product): array
    {
        return [
            'typeId' => $product->getTypeId(),
            'typeName' => $product->getTypeName(),
            'runs' => $product->getRuns(),
            'me' => $product->getMeLevel(),
            'te' => $product->getTeLevel(),
            'selectedDecryptorTypeId' => $product->getInventionDecryptorTypeId(),
            'planningFallback' => InventorPlanningFallback::None->value,
            'ignoredEfficiency' => self::ignoredEfficiencyOf($product),
            'invention' => [
                'baseProbability' => null,
                'unknownReason' => InventionCostPerRun::UNKNOWN_REASON_RELIC_NOT_CHOSEN,
                'datacores' => [],
                'datacoresCostPerAttempt' => null,
                'inventor' => null,
                'options' => [],
            ],
        ];
    }

    /**
     * @return list<IndustryProjectProduct> one per invented product type, at the total runs of its lines, in the order of its first line
     */
    private function inventedProductsOf(IndustryProject $project): array
    {
        $productsByTypeId = [];
        foreach ($project->getItems() as $line) {
            if (null === $this->inventions->inventionOf($line->getTypeId(), $line->getInventionSourceTypeId())) {
                continue;
            }

            $first = $productsByTypeId[$line->getTypeId()] ?? null;
            if (null === $first) {
                $productsByTypeId[$line->getTypeId()] = (new IndustryProjectProduct())
                    ->setTypeId($line->getTypeId())
                    ->setTypeName($line->getTypeName())
                    ->setRuns($line->getRuns())
                    ->setMeLevel($line->getMeLevel())
                    ->setTeLevel($line->getTeLevel())
                    ->setInventionSourceTypeId($line->getInventionSourceTypeId())
                    ->setInventionDecryptorTypeId($line->getInventionDecryptorTypeId())
                    ->setIgnoredMeLevel($line->getIgnoredMeLevel())
                    ->setIgnoredTeLevel($line->getIgnoredTeLevel());
                continue;
            }

            $first->setRuns($first->getRuns() + $line->getRuns());
        }

        return array_values($productsByTypeId);
    }

    /**
     * @param array<string, mixed> $invention
     *
     * @return array<string, mixed>
     */
    private function entryOf(IndustryProjectProduct $product, array $invention, InventorPlanningFallback $planningFallback): array
    {
        return [
            'typeId' => $product->getTypeId(),
            'typeName' => $product->getTypeName(),
            'runs' => $product->getRuns(),
            'me' => $product->getMeLevel(),
            'te' => $product->getTeLevel(),
            'selectedDecryptorTypeId' => $product->getInventionDecryptorTypeId(),
            'planningFallback' => $planningFallback->value,
            'ignoredEfficiency' => self::ignoredEfficiencyOf($product),
            'invention' => [
                'baseProbability' => $invention['baseProbability'],
                'unknownReason' => $invention['unknownReason'],
                'datacores' => $invention['datacores'],
                'datacoresCostPerAttempt' => $invention['datacoresCostPerAttempt'],
                'inventor' => $invention['inventor'],
                'options' => $invention['options'],
            ],
        ];
    }

    /**
     * @return array{me: int, te: int, keptMe: int, keptTe: int}|null
     */
    private static function ignoredEfficiencyOf(IndustryProjectProduct $product): ?array
    {
        $ignoredMe = $product->getIgnoredMeLevel();
        $ignoredTe = $product->getIgnoredTeLevel();
        if (null === $ignoredMe || null === $ignoredTe) {
            return null;
        }

        return ['me' => $ignoredMe, 'te' => $ignoredTe, 'keptMe' => $product->getMeLevel(), 'keptTe' => $product->getTeLevel()];
    }
}
