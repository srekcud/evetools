<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Sde\IndustryActivityProduct;
use App\Entity\Sde\IndustryBlueprint;
use App\Repository\Sde\IndustryBlueprintRepository;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1737')]
final class IndustryBlueprintRepositoryTest extends IntegrationTestCase
{
    private const int MANUFACTURING = 1;
    private const int COPYING = 5;
    private const int REACTION = 11;
    private const int HULL_BLUEPRINT = 970_001;
    private const int HULL = 970_002;
    private const int FORMULA = 970_003;
    private const int POLYMER = 970_004;
    private const int COPIED_ONLY_PRODUCT = 970_005;
    private const int HULL_MAX_RUNS = 20;
    private const int FORMULA_MAX_RUNS = 544;

    private IndustryBlueprintRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(IndustryBlueprintRepository::class);
    }

    public function testMaxProductionLimitsAreReadByProductForManufacturingAndReactionBlueprints(): void
    {
        $this->seedBlueprint(self::HULL_BLUEPRINT, self::HULL_MAX_RUNS, self::MANUFACTURING, self::HULL);
        $this->seedBlueprint(self::FORMULA, self::FORMULA_MAX_RUNS, self::REACTION, self::POLYMER);
        $this->flushAndClear();

        $limits = $this->repository->maxProductionLimitsByProduct([self::HULL, self::POLYMER]);

        self::assertSame([self::HULL => self::HULL_MAX_RUNS, self::POLYMER => self::FORMULA_MAX_RUNS], $limits);
    }

    public function testProductOfAnotherActivityOrNotAskedForIsNotReturned(): void
    {
        $this->seedBlueprint(self::HULL_BLUEPRINT, self::HULL_MAX_RUNS, self::COPYING, self::COPIED_ONLY_PRODUCT);
        $this->seedBlueprint(self::FORMULA, self::FORMULA_MAX_RUNS, self::REACTION, self::POLYMER);
        $this->flushAndClear();

        self::assertSame([], $this->repository->maxProductionLimitsByProduct([self::COPIED_ONLY_PRODUCT, self::HULL]));
        self::assertSame([], $this->repository->maxProductionLimitsByProduct([]));
    }

    private function seedBlueprint(int $blueprintTypeId, int $maxProductionLimit, int $activityId, int $productTypeId): void
    {
        $this->em->persist((new IndustryBlueprint())->setTypeId($blueprintTypeId)->setMaxProductionLimit($maxProductionLimit));
        $this->em->persist((new IndustryActivityProduct())->setTypeId($blueprintTypeId)->setActivityId($activityId)->setProductTypeId($productTypeId)->setQuantity(1));
    }
}
