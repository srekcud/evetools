<?php

declare(strict_types=1);

namespace App\Tests\Integration\Industry\Infrastructure\Sde;

use App\Industry\Application\InventedProducts;
use App\Industry\Infrastructure\Sde\SdeInventedProducts;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Tests\Fixtures\Sde\ManufacturableProductSde;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-293')]
final class SdeInventedProductsTest extends IntegrationTestCase
{
    public function testSdeInventedProductsIsTheInventedProductsOfTheApplication(): void
    {
        $this->assertInstanceOf(SdeInventedProducts::class, self::getContainer()->get(InventedProducts::class));
    }

    public function testAmongKeepsTheManufacturedProductsInventedFromABlueprintAndIgnoresReactionProducts(): void
    {
        ManufacturableProductSde::persist($this->em);
        ManufacturableProductSde::persistUnpublishedInventedProductAndInventedReactionFormula($this->em);
        $this->em->clear();
        $inventedProducts = $this->inventedProductsOverTheRealRepository();

        $this->assertSame([ManufacturableProductSde::HECATE => true], $inventedProducts->among([
            ManufacturableProductSde::FEROX,
            ManufacturableProductSde::FERNITE_CARBIDE,
            ManufacturableProductSde::HECATE,
            ManufacturableProductSde::PRODUCT_OF_AN_INVENTED_REACTION_FORMULA,
        ]));
    }

    public function testContainsIsTrueOnlyForAManufacturedProductWithAnInventedBlueprint(): void
    {
        ManufacturableProductSde::persist($this->em);
        ManufacturableProductSde::persistUnpublishedInventedProductAndInventedReactionFormula($this->em);
        $this->em->clear();
        $inventedProducts = $this->inventedProductsOverTheRealRepository();

        $this->assertTrue($inventedProducts->contains(ManufacturableProductSde::HECATE));
        $this->assertTrue($inventedProducts->contains(ManufacturableProductSde::UNPUBLISHED_INVENTED_PRODUCT));
        $this->assertFalse($inventedProducts->contains(ManufacturableProductSde::FEROX));
        $this->assertFalse($inventedProducts->contains(ManufacturableProductSde::PRODUCT_OF_AN_INVENTED_REACTION_FORMULA));
    }

    private function inventedProductsOverTheRealRepository(): SdeInventedProducts
    {
        return new SdeInventedProducts(self::getContainer()->get(IndustryActivityProductRepository::class));
    }
}
