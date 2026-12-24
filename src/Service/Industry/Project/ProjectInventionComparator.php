<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectProduct;
use App\Industry\Application\Decryptors;
use App\Industry\Application\InventionCatalog;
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
        foreach ($project->getItems() as $product) {
            if (null === $this->inventions->inventionOf($product->getTypeId())) {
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
            $entries[] = $this->entryOf($product, $invention);
        }

        return $entries;
    }

    /**
     * @param array<string, mixed> $invention
     *
     * @return array<string, mixed>
     */
    private function entryOf(IndustryProjectProduct $product, array $invention): array
    {
        return [
            'typeId' => $product->getTypeId(),
            'typeName' => $product->getTypeName(),
            'runs' => $product->getRuns(),
            'me' => $product->getMeLevel(),
            'te' => $product->getTeLevel(),
            'selectedDecryptorTypeId' => $product->getInventionDecryptorTypeId(),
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
}
