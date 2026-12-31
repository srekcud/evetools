<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Service\Industry\Project\DepositDayMixPrice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(DepositDayMixPrice::class)]
#[Group('issue-2160')]
final class DepositDayMixPriceTest extends TestCase
{
    #[DataProvider('mixes')]
    public function testMixIsTheMeanOfBothSidesAndFallsBackToTheSellSideWhenTheBuySideIsMissing(?float $sell, ?float $buy, ?float $expected): void
    {
        $this->assertSame($expected, DepositDayMixPrice::of($sell, $buy));
    }

    /**
     * @return iterable<string, array{?float, ?float, ?float}>
     */
    public static function mixes(): iterable
    {
        yield 'both sides' => [100.0, 60.0, 80.0];
        yield 'buy side above the sell side' => [60.0, 100.0, 80.0];
        yield 'no buy order' => [100.0, null, 100.0];
        yield 'buy side at zero' => [100.0, 0.0, 100.0];
        yield 'no sell order' => [null, 60.0, null];
        yield 'sell side at zero' => [0.0, 60.0, null];
        yield 'empty book' => [null, null, null];
    }
}
