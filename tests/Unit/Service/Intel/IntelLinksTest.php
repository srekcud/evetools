<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Service\Intel\IntelLinks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IntelLinks::class)]
#[Group('issue-1685')]
final class IntelLinksTest extends TestCase
{
    private const int SYSTEM_A = 30_168_511;
    private const int SYSTEM_B = 30_168_512;
    private const int SYSTEM_C = 30_168_513;
    private const int SYSTEM_OUTSIDE_THE_MAP = 30_168_514;

    public function testStargateStoredFromBothEndsGivesOneLinkAndSystemsOutsideTheMapGiveNone(): void
    {
        $links = IntelLinks::between(
            [self::SYSTEM_C, self::SYSTEM_A, self::SYSTEM_B],
            [
                self::SYSTEM_A => [self::SYSTEM_B],
                self::SYSTEM_B => [self::SYSTEM_A, self::SYSTEM_C],
                self::SYSTEM_C => [self::SYSTEM_B, self::SYSTEM_OUTSIDE_THE_MAP],
                self::SYSTEM_OUTSIDE_THE_MAP => [self::SYSTEM_C],
            ],
            [],
        );

        $this->assertSame([
            ['from' => self::SYSTEM_A, 'to' => self::SYSTEM_B, 'viaAnsiblex' => false],
            ['from' => self::SYSTEM_B, 'to' => self::SYSTEM_C, 'viaAnsiblex' => false],
        ], $links);
    }

    public function testLinkIsViaAnsiblexOnlyWhenNoStargateJoinsThePair(): void
    {
        $links = IntelLinks::between(
            [self::SYSTEM_A, self::SYSTEM_B, self::SYSTEM_C],
            [
                self::SYSTEM_A => [self::SYSTEM_B],
                self::SYSTEM_B => [self::SYSTEM_A],
            ],
            [
                self::SYSTEM_A => [self::SYSTEM_B, self::SYSTEM_C],
                self::SYSTEM_B => [self::SYSTEM_A],
                self::SYSTEM_C => [self::SYSTEM_A],
            ],
        );

        $this->assertSame([
            ['from' => self::SYSTEM_A, 'to' => self::SYSTEM_B, 'viaAnsiblex' => false],
            ['from' => self::SYSTEM_A, 'to' => self::SYSTEM_C, 'viaAnsiblex' => true],
        ], $links);
    }
}
