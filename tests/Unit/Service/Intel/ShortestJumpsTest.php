<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Service\Intel\ShortestJumps;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShortestJumps::class)]
#[Group('issue-1685')]
final class ShortestJumpsTest extends TestCase
{
    private const int ORIGIN = 30_168_501;
    private const int NORTH_GATE = 30_168_502;
    private const int NORTH_CROSSING = 30_168_503;
    private const int DESTINATION = 30_168_504;
    private const int SOUTH_GATE = 30_168_505;
    private const int SOUTH_CROSSING = 30_168_506;
    private const int SOUTH_EXIT = 30_168_507;
    private const int ISOLATED_SYSTEM = 30_168_509;

    public function testPathListsEverySystemOfTheShortestRouteEndsIncluded(): void
    {
        $path = ShortestJumps::pathBetween($this->adjacencyList(), self::ORIGIN, self::DESTINATION);

        $this->assertSame([self::ORIGIN, self::NORTH_GATE, self::NORTH_CROSSING, self::DESTINATION], $path);
    }

    public function testPathGoesAroundAnAvoidedSystem(): void
    {
        $path = ShortestJumps::pathBetween($this->adjacencyList(), self::ORIGIN, self::DESTINATION, [self::NORTH_GATE]);

        $this->assertSame([self::ORIGIN, self::SOUTH_GATE, self::SOUTH_CROSSING, self::SOUTH_EXIT, self::DESTINATION], $path);
    }

    public function testOriginAndDestinationAreNeverAvoided(): void
    {
        $path = ShortestJumps::pathBetween($this->adjacencyList(), self::ORIGIN, self::DESTINATION, [self::ORIGIN, self::DESTINATION]);

        $this->assertSame([self::ORIGIN, self::NORTH_GATE, self::NORTH_CROSSING, self::DESTINATION], $path);
    }

    public function testNoPathWhenTheDestinationIsUnreachableOrEveryRouteIsAvoided(): void
    {
        $this->assertNotNull(ShortestJumps::pathBetween($this->adjacencyList(), self::ORIGIN, self::DESTINATION));
        $this->assertNull(ShortestJumps::pathBetween($this->adjacencyList(), self::ORIGIN, self::ISOLATED_SYSTEM));
        $this->assertNull(ShortestJumps::pathBetween($this->adjacencyList(), self::ORIGIN, self::DESTINATION, [self::NORTH_GATE, self::SOUTH_CROSSING]));
    }

    public function testWithinKeepsTheSystemsAtMostTheRangeAwayWithTheirJumps(): void
    {
        $jumps = ShortestJumps::within($this->adjacencyList(), self::ORIGIN, 2);

        $this->assertEquals([
            self::ORIGIN => 0,
            self::NORTH_GATE => 1,
            self::SOUTH_GATE => 1,
            self::NORTH_CROSSING => 2,
            self::SOUTH_CROSSING => 2,
        ], $jumps);
    }

    /**
     * @return array<int, list<int>>
     */
    private function adjacencyList(): array
    {
        return [
            self::ORIGIN => [self::NORTH_GATE, self::SOUTH_GATE],
            self::NORTH_GATE => [self::ORIGIN, self::NORTH_CROSSING],
            self::NORTH_CROSSING => [self::NORTH_GATE, self::DESTINATION],
            self::DESTINATION => [self::NORTH_CROSSING, self::SOUTH_EXIT],
            self::SOUTH_GATE => [self::ORIGIN, self::SOUTH_CROSSING],
            self::SOUTH_CROSSING => [self::SOUTH_GATE, self::SOUTH_EXIT],
            self::SOUTH_EXIT => [self::SOUTH_CROSSING, self::DESTINATION],
            self::ISOLATED_SYSTEM => [],
        ];
    }
}
