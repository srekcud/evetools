<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain;

use App\Industry\Domain\CostIndexRise;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(CostIndexRise::class)]
#[Group('issue-2218')]
final class CostIndexRiseTest extends TestCase
{
    #[DataProvider('risesAgainstTheThreshold')]
    public function testARiseIsAlertableOnlyAboveTheThreshold(float $previousCostIndex, float $currentCostIndex, bool $expected): void
    {
        $this->assertSame($expected, CostIndexRise::exceedsAlertThreshold($previousCostIndex, $currentCostIndex));
    }

    /**
     * @return iterable<string, array{float, float, bool}>
     */
    public static function risesAgainstTheThreshold(): iterable
    {
        yield 'two to five percent is a 150 percent rise' => [0.02, 0.05, true];
        yield 'an unchanged index' => [0.02, 0.02, false];
        yield 'a rise just below the threshold' => [0.04, 0.0599, false];
        yield 'a rise exactly at the threshold is not above it' => [0.04, 0.06, false];
        yield 'a rise just above the threshold' => [0.04, 0.0601, true];
        yield 'a drop is never alertable' => [0.05, 0.01, false];
        yield 'an index that starts at zero has no relative rise' => [0.0, 0.05, false];
    }
}
