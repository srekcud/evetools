<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Enum\IndustryActivityType;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\InvTypeRepository;

final readonly class PlanningBlueprintNames
{
    public function __construct(
        private IndustryActivityProductRepository $activityProductRepository,
        private InvTypeRepository $typeRepository,
    ) {
    }

    /**
     * @param list<PlanningLine> $lines
     *
     * @return array<string, string> line id => name of the blueprint or formula that builds the product, absent when unknown
     */
    public function byLineId(array $lines): array
    {
        $products = [];
        foreach ($lines as $line) {
            $products[$line->lineId] = ['typeId' => $line->typeId, 'activity' => $line->activity];
        }

        return $this->byKey($products);
    }

    /**
     * @param array<string, array{typeId: int, activity: 'manufacturing'|'reaction'|'copy'}> $products
     *
     * @return array<string, string> key => name of the blueprint or formula that builds the product, absent when unknown
     */
    public function byKey(array $products): array
    {
        $blueprintIdByKey = $this->blueprintIdByKey($products);

        if ([] === $blueprintIdByKey) {
            return [];
        }

        $blueprintTypes = $this->typeRepository->findByTypeIds(array_values(array_unique($blueprintIdByKey)));

        $names = [];
        foreach ($blueprintIdByKey as $key => $blueprintTypeId) {
            if (isset($blueprintTypes[$blueprintTypeId])) {
                $names[$key] = $blueprintTypes[$blueprintTypeId]->getTypeName();
            }
        }

        return $names;
    }

    /**
     * @param array<string, array{typeId: int, activity: 'manufacturing'|'reaction'|'copy'}> $products
     *
     * @return array<string, int>
     */
    private function blueprintIdByKey(array $products): array
    {
        $typeIdsByActivityId = [];
        foreach ($products as $product) {
            $typeIdsByActivityId[$this->activityIdOf($product['activity'])][] = $product['typeId'];
        }

        $blueprintIdsByActivityId = [];
        foreach ($typeIdsByActivityId as $activityId => $typeIds) {
            $blueprintIdsByActivityId[$activityId] = $this->activityProductRepository->findBlueprintTypeIdsByProduct(array_values(array_unique($typeIds)), $activityId);
        }

        $blueprintIdByKey = [];
        foreach ($products as $key => $product) {
            $blueprintTypeId = $blueprintIdsByActivityId[$this->activityIdOf($product['activity'])][$product['typeId']] ?? null;
            if (null !== $blueprintTypeId) {
                $blueprintIdByKey[$key] = $blueprintTypeId;
            }
        }

        return $blueprintIdByKey;
    }

    private function activityIdOf(string $activity): int
    {
        return 'reaction' === $activity ? IndustryActivityType::Reaction->value : IndustryActivityType::Manufacturing->value;
    }
}
