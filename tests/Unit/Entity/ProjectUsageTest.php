<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\ProjectUsage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectUsage::class)]
#[Group('issue-1934')]
final class ProjectUsageTest extends TestCase
{
    public function testAPrivateProjectUsageIsPrivateAndNotForPersonalUse(): void
    {
        $usage = ProjectUsage::privateProject();

        self::assertTrue($usage->isPrivate());
        self::assertFalse($usage->isPersonalUse());
    }

    public function testSharingTurnsThePrivateFlagOffAndKeepsThePersonalUseFlag(): void
    {
        $shared = ProjectUsage::privateProject()->shared();

        self::assertFalse($shared->isPrivate());
        self::assertFalse($shared->isPersonalUse());
    }

    public function testIntendingPersonalUseTurnsThePersonalUseFlagOnAndKeepsThePrivateFlag(): void
    {
        $forPersonalUse = ProjectUsage::privateProject()->forPersonalUse();

        self::assertTrue($forPersonalUse->isPrivate());
        self::assertTrue($forPersonalUse->isPersonalUse());
    }

    public function testMakingPrivateKeepsThePersonalUseFlag(): void
    {
        $usage = ProjectUsage::privateProject()->shared()->forPersonalUse()->madePrivate();

        self::assertTrue($usage->isPrivate());
        self::assertTrue($usage->isPersonalUse());
    }

    public function testSharingAfterPersonalUseKeepsThePersonalUseFlag(): void
    {
        $usage = ProjectUsage::privateProject()->forPersonalUse()->shared();

        self::assertFalse($usage->isPrivate());
        self::assertTrue($usage->isPersonalUse());
    }

    public function testReachingRestoresASharedPersonalUseState(): void
    {
        $usage = ProjectUsage::reaching(false, true);

        self::assertFalse($usage->isPrivate());
        self::assertTrue($usage->isPersonalUse());
    }

    public function testReachingRestoresAPrivateStateNotForPersonalUse(): void
    {
        $usage = ProjectUsage::reaching(true, false);

        self::assertTrue($usage->isPrivate());
        self::assertFalse($usage->isPersonalUse());
    }

    public function testSharingReturnsANewUsageAndLeavesTheOriginalUntouched(): void
    {
        $original = ProjectUsage::privateProject();

        $shared = $original->shared();

        self::assertNotSame($original, $shared);
        self::assertTrue($original->isPrivate());
        self::assertFalse($shared->isPrivate());
    }

    public function testIntendingPersonalUseReturnsANewUsageAndLeavesTheOriginalUntouched(): void
    {
        $original = ProjectUsage::privateProject();

        $forPersonalUse = $original->forPersonalUse();

        self::assertNotSame($original, $forPersonalUse);
        self::assertFalse($original->isPersonalUse());
        self::assertTrue($forPersonalUse->isPersonalUse());
    }

    public function testMakingPrivateReturnsANewUsageAndLeavesTheOriginalUntouched(): void
    {
        $original = ProjectUsage::reaching(false, false);

        $madePrivate = $original->madePrivate();

        self::assertNotSame($original, $madePrivate);
        self::assertFalse($original->isPrivate());
        self::assertTrue($madePrivate->isPrivate());
    }
}
