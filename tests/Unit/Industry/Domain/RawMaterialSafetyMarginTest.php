<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain;

use App\Industry\Domain\RawMaterialSafetyMargin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(RawMaterialSafetyMargin::class)]
#[Group('issue-2245')]
final class RawMaterialSafetyMarginTest extends TestCase
{
    #[DataProvider('margins')]
    public function testTheExtraQuantityIsTheMarginRoundedUpToTheUnit(int $percent, int $requiredQuantity, int $expectedExtraQuantity): void
    {
        self::assertSame($expectedExtraQuantity, (new RawMaterialSafetyMargin($percent))->extraQuantityOn($requiredQuantity));
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function margins(): iterable
    {
        yield 'power core, 27 at 10 %' => [10, 27, 3];
        yield 'tritanium, 1 250 at 10 %' => [10, 1_250, 125];
        yield 'microprocessor, 12 at 10 %' => [10, 12, 2];
        yield 'one unit at 1 %' => [1, 1, 1];
        yield 'exact hundredth at 5 %' => [5, 200, 10];
        yield 'maximum margin' => [50, 27, 14];
        yield 'no margin' => [0, 27, 0];
        yield 'nothing required' => [10, 0, 0];
        yield 'negative requirement' => [10, -1_000, 0];
    }

    public function testNoMarginAddsNothing(): void
    {
        self::assertSame(0, RawMaterialSafetyMargin::none()->extraQuantityOn(1_250));
    }

    #[DataProvider('refusedPercents')]
    public function testANegativeMarginIsRefused(int $percent): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RawMaterialSafetyMargin($percent);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedPercents(): iterable
    {
        yield 'minus one' => [-1];
        yield 'minus fifty' => [-50];
    }
}
