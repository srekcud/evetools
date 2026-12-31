<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Enum\IndustryActivityType;
use App\Exception\ProducerMissingFromSdeException;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Service\Memory\ReadScopeMemory;
use App\Tests\Fixtures\Sde\ManufacturableProductSde;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

#[Group('issue-293')]
#[Group('issue-811')]
final class IndustryActivityProductRepositoryTest extends IntegrationTestCase
{
    private const int PRODUCT_WITH_TWO_BLUEPRINTS = 999_852_001;
    private const int LOW_OUTPUT_BLUEPRINT = 999_852_002;
    private const int HIGH_OUTPUT_BLUEPRINT = 999_852_003;

    private IndustryActivityProductRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        ManufacturableProductSde::persist($this->em);
        ManufacturableProductSde::persistUnpublishedInventedProductAndInventedReactionFormula($this->em);
        $this->em->clear();
        $this->repository = self::getContainer()->get(IndustryActivityProductRepository::class);
    }

    public function testProductWhoseManufacturingBlueprintIsInventedIsT2(): void
    {
        self::assertSame(
            [ManufacturableProductSde::HECATE => true],
            $this->t2ProductTypeIdsAmong(ManufacturableProductSde::HECATE),
        );
    }

    public function testProductWithAnInventedAndANonInventedManufacturingBlueprintIsT2(): void
    {
        self::assertSame(
            [ManufacturableProductSde::SVIPUL => true],
            $this->t2ProductTypeIdsAmong(ManufacturableProductSde::SVIPUL),
        );
    }

    public function testUnpublishedProductWhoseManufacturingBlueprintIsInventedIsT2(): void
    {
        self::assertSame(
            [ManufacturableProductSde::UNPUBLISHED_INVENTED_PRODUCT => true],
            $this->t2ProductTypeIdsAmong(ManufacturableProductSde::UNPUBLISHED_INVENTED_PRODUCT),
        );
    }

    #[DataProvider('productsThatAreNotT2')]
    public function testProductThatIsNotT2IsAbsentFromTheT2ProductTypeIds(int $productTypeId): void
    {
        self::assertSame([], $this->t2ProductTypeIdsAmong($productTypeId));
    }

    public static function productsThatAreNotT2(): iterable
    {
        yield 'manufactured product whose blueprint is not invented' => [ManufacturableProductSde::FEROX];
        yield 'unpublished manufactured product whose blueprint is not invented' => [ManufacturableProductSde::UNPUBLISHED_PRODUCT];
        yield 'reaction product' => [ManufacturableProductSde::FERNITE_CARBIDE];
        yield 'reaction product whose reaction formula is invented' => [ManufacturableProductSde::PRODUCT_OF_AN_INVENTED_REACTION_FORMULA];
        yield 'invented blueprint, product of an invention only' => [ManufacturableProductSde::HECATE_BLUEPRINT];
        yield 'invented reaction formula, product of an invention only' => [ManufacturableProductSde::INVENTED_REACTION_FORMULA];
        yield 'type absent from the SDE' => [ManufacturableProductSde::ABSENT_FROM_SDE];
    }

    public function testProductWhoseBlueprintIsProducedByANonInventionActivityIsNotT2(): void
    {
        ManufacturableProductSde::persistProductWhoseBlueprintIsProducedByManufacturingAndReaction($this->em);
        $this->em->clear();

        self::assertSame([], $this->t2ProductTypeIdsAmong(ManufacturableProductSde::PRODUCT_WHOSE_BLUEPRINT_IS_MANUFACTURED_AND_REACTED));
    }

    public function testNoProductTypeIdsHaveNoT2ProductTypeIds(): void
    {
        self::assertSame([], $this->repository->findT2ProductTypeIds([]));
    }

    public function testOneLookupOfMixedProductsKeepsExactlyTheT2OnesKeyedByTheirIntegerTypeIds(): void
    {
        self::assertSame(
            [
                ManufacturableProductSde::HECATE => true,
                ManufacturableProductSde::SVIPUL => true,
                ManufacturableProductSde::UNPUBLISHED_INVENTED_PRODUCT => true,
            ],
            $this->t2ProductTypeIdsAmong(
                ManufacturableProductSde::FEROX,
                ManufacturableProductSde::UNPUBLISHED_INVENTED_PRODUCT,
                ManufacturableProductSde::HECATE_BLUEPRINT,
                ManufacturableProductSde::FERNITE_CARBIDE,
                ManufacturableProductSde::SVIPUL,
                ManufacturableProductSde::ABSENT_FROM_SDE,
                ManufacturableProductSde::PRODUCT_OF_AN_INVENTED_REACTION_FORMULA,
                ManufacturableProductSde::HECATE,
                ManufacturableProductSde::INVENTED_REACTION_FORMULA,
            ),
        );
    }

    public function testProducerOfAManufacturedProductIsItsManufacturingBlueprint(): void
    {
        $producer = $this->repository->producerOf(ManufacturableProductSde::FEROX);

        self::assertSame([ManufacturableProductSde::FEROX_BLUEPRINT, IndustryActivityType::Manufacturing->value], [$producer->getTypeId(), $producer->getActivityId()]);
    }

    public function testProducerOfAReactedProductIsItsReactionFormula(): void
    {
        $producer = $this->repository->producerOf(ManufacturableProductSde::FERNITE_CARBIDE);

        self::assertSame([ManufacturableProductSde::FERNITE_CARBIDE_REACTION_FORMULA, IndustryActivityType::Reaction->value], [$producer->getTypeId(), $producer->getActivityId()]);
    }

    public function testProducerOfAProductMissingFromTheSdeIsRejectedWithTheProducerMissingException(): void
    {
        $this->expectException(ProducerMissingFromSdeException::class);
        $this->expectExceptionMessage('No blueprint or reaction found for product type ID '.ManufacturableProductSde::ABSENT_FROM_SDE);

        $this->repository->producerOf(ManufacturableProductSde::ABSENT_FROM_SDE);
    }

    #[Group('issue-1852')]
    public function testBlueprintTypeIdsAreKeyedByProductForTheRequestedActivityOnly(): void
    {
        $blueprintTypeIds = $this->repository->findBlueprintTypeIdsByProduct(
            [ManufacturableProductSde::FEROX, ManufacturableProductSde::FERNITE_CARBIDE, ManufacturableProductSde::ABSENT_FROM_SDE],
            IndustryActivityType::Manufacturing->value,
        );

        self::assertSame([ManufacturableProductSde::FEROX => ManufacturableProductSde::FEROX_BLUEPRINT], $blueprintTypeIds);
    }

    #[Group('issue-1852')]
    public function testNoProductHasNoBlueprintTypeId(): void
    {
        self::assertSame([], $this->repository->findBlueprintTypeIdsByProduct([], IndustryActivityType::Manufacturing->value));
    }

    #[Group('issue-1852')]
    public function testHighestOutputBlueprintWinsAndAWarningNamesTheAmbiguousProduct(): void
    {
        $connection = $this->em->getConnection();
        foreach ([self::LOW_OUTPUT_BLUEPRINT => 1, self::HIGH_OUTPUT_BLUEPRINT => 40] as $blueprintTypeId => $outputPerRun) {
            $connection->insert('sde_industry_activity_products', [
                'type_id' => $blueprintTypeId,
                'activity_id' => IndustryActivityType::Manufacturing->value,
                'product_type_id' => self::PRODUCT_WITH_TWO_BLUEPRINTS,
                'quantity' => $outputPerRun,
            ]);
        }
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            'Multiple blueprints found for same product, using highest output (likely test blueprints in SDE)',
            [
                'productTypeId' => self::PRODUCT_WITH_TWO_BLUEPRINTS,
                'activityId' => IndustryActivityType::Manufacturing->value,
                'count' => 2,
                'selectedQuantity' => 40,
            ],
        );
        $repository = new IndustryActivityProductRepository(self::getContainer()->get('doctrine'), $logger, new ReadScopeMemory());

        $blueprintTypeIds = $repository->findBlueprintTypeIdsByProduct(
            [ManufacturableProductSde::FEROX, self::PRODUCT_WITH_TWO_BLUEPRINTS],
            IndustryActivityType::Manufacturing->value,
        );
        ksort($blueprintTypeIds);

        self::assertSame(
            [ManufacturableProductSde::FEROX => ManufacturableProductSde::FEROX_BLUEPRINT, self::PRODUCT_WITH_TWO_BLUEPRINTS => self::HIGH_OUTPUT_BLUEPRINT],
            $blueprintTypeIds,
        );
    }

    private function t2ProductTypeIdsAmong(int ...$productTypeIds): array
    {
        $t2ProductTypeIds = $this->repository->findT2ProductTypeIds($productTypeIds);
        ksort($t2ProductTypeIds);

        return $t2ProductTypeIds;
    }
}
