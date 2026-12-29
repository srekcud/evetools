<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Sde;

use App\Industry\Infrastructure\Sde\SdeInventedProducts;
use App\Repository\Sde\IndustryActivityProductRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(SdeInventedProducts::class)]
final class SdeInventedProductsTest extends TestCase
{
    private const int SABRE = 22456;
    private const int RIFTER = 587;
    private const int TRITANIUM = 34;

    public static function productsTheSdeDoesNotDeclareInvented(): iterable
    {
        yield 'T1 manufactured product' => [self::RIFTER];
        yield 'product without manufacturing blueprint' => [self::TRITANIUM];
    }

    #[Group('issue-293')]
    public function testAmongKeepsTheProductsTheSdeDeclaresInvented(): void
    {
        $inventedProducts = $this->inventedProductsOfTheSdeDeclaring(self::SABRE);

        $this->assertSame([self::SABRE => true], $inventedProducts->among([self::RIFTER, self::SABRE]));
    }

    #[Group('issue-293')]
    public function testAmongNothingIsInventedWhenNoneOfTheProductsIs(): void
    {
        $inventedProducts = $this->inventedProductsOfTheSdeDeclaring(self::SABRE);

        $this->assertSame([], $inventedProducts->among([self::RIFTER, self::TRITANIUM]));
    }

    #[Group('issue-293')]
    public function testContainsIsTrueForAProductTheSdeDeclaresInvented(): void
    {
        $this->assertTrue($this->inventedProductsOfTheSdeDeclaring(self::SABRE)->contains(self::SABRE));
    }

    #[DataProvider('productsTheSdeDoesNotDeclareInvented')]
    #[Group('issue-293')]
    public function testContainsIsFalseForAProductTheSdeDoesNotDeclareInvented(int $productTypeId): void
    {
        $this->assertFalse($this->inventedProductsOfTheSdeDeclaring(self::SABRE)->contains($productTypeId));
    }

    private function inventedProductsOfTheSdeDeclaring(int ...$inventedProductTypeIds): SdeInventedProducts
    {
        $repository = $this->createStub(IndustryActivityProductRepository::class);
        $repository->method('findT2ProductTypeIds')->willReturnCallback(
            static fn (array $productTypeIds): array => array_intersect_key(
                array_fill_keys($inventedProductTypeIds, true),
                array_flip($productTypeIds),
            ),
        );

        return new SdeInventedProducts($repository);
    }
}
