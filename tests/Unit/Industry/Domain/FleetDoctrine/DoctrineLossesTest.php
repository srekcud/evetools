<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain\FleetDoctrine;

use App\Industry\Domain\FleetDoctrine\DoctrineLosses;
use App\Industry\Domain\FleetDoctrine\HullLoss;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(DoctrineLosses::class)]
#[CoversClass(HullLoss::class)]
#[Group('issue-2221')]
final class DoctrineLossesTest extends TestCase
{
    private const int RIFTER = 587;
    private const int CRUCIFIER = 2161;
    private const int SABRE = 22456;

    public function testTwoLossesOfTheSameDoctrineHullRaiseItsRestockQuantityByTwo(): void
    {
        $losses = DoctrineLosses::tally([self::RIFTER, self::RIFTER], [self::RIFTER => ['Rifter wing']]);

        self::assertSame([self::RIFTER => 2], $losses->restockQuantities());
        self::assertEquals([new HullLoss(self::RIFTER, 2, ['Rifter wing'])], $losses->hulls);
    }

    public function testALossOutsideEveryDoctrineIsListedWithoutDoctrineAndNeverRestocked(): void
    {
        $losses = DoctrineLosses::tally([self::RIFTER, self::SABRE], [self::RIFTER => ['Rifter wing']]);

        self::assertSame([self::RIFTER => 1], $losses->restockQuantities());
        self::assertEquals(
            [new HullLoss(self::RIFTER, 1, ['Rifter wing']), new HullLoss(self::SABRE, 1, [])],
            $losses->hulls,
        );
        self::assertTrue($losses->hulls[0]->isInDoctrine());
        self::assertFalse($losses->hulls[1]->isInDoctrine());
    }

    public function testAHullOfTwoDoctrinesIsRestockedOnceAndNamesBothDoctrines(): void
    {
        $losses = DoctrineLosses::tally([self::CRUCIFIER, self::CRUCIFIER, self::CRUCIFIER], [self::CRUCIFIER => ['Alpha', 'Bravo']]);

        self::assertSame([self::CRUCIFIER => 3], $losses->restockQuantities());
        self::assertSame(['Alpha', 'Bravo'], $losses->hulls[0]->doctrineNames);
    }

    public function testHullsAreOrderedByLossesDescendingThenTypeId(): void
    {
        $losses = DoctrineLosses::tally(
            [self::SABRE, self::CRUCIFIER, self::RIFTER, self::RIFTER, self::CRUCIFIER, self::RIFTER],
            [],
        );

        self::assertSame([self::RIFTER, self::CRUCIFIER, self::SABRE], array_map(static fn (HullLoss $hull): int => $hull->hullTypeId, $losses->hulls));
        self::assertSame([3, 2, 1], array_map(static fn (HullLoss $hull): int => $hull->losses, $losses->hulls));
    }

    public function testNoLossGivesNoHullAndNoRestock(): void
    {
        $losses = DoctrineLosses::tally([], [self::RIFTER => ['Rifter wing']]);

        self::assertSame([], $losses->hulls);
        self::assertSame([], $losses->restockQuantities());
    }
}
