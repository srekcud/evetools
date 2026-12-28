<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ESI;

use App\Constant\EveConstants;
use App\Service\ESI\CorporationDirectorAccess;
use App\Service\Memory\ReadScopeMemory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(CorporationDirectorAccess::class)]
#[Group('issue-733')]
final class CorporationDirectorAccessTest extends TestCase
{
    use BuildsCorporationDirectorAccess;

    private const int CORPORATION_ID = 98_000_001;
    private const int OTHER_CORPORATION_ID = 98_000_002;

    public function testAMemberHoldingTheDirectorRoleConnectsTheCorporation(): void
    {
        $this->corporationMember(self::CORPORATION_ID, ['Director']);

        self::assertTrue($this->corporationDirectorAccess()->isConnected(self::CORPORATION_ID, [EveConstants::CORPORATION_ASSETS_SCOPE]));
    }

    public function testMembersWithTheScopeButWithoutTheDirectorRoleDoNotConnectTheCorporation(): void
    {
        $this->corporationMember(self::CORPORATION_ID, []);
        $this->corporationMember(self::CORPORATION_ID, ['Accountant']);

        self::assertFalse($this->corporationDirectorAccess()->isConnected(self::CORPORATION_ID, [EveConstants::CORPORATION_ASSETS_SCOPE]));
    }

    public function testACorporationWithoutAnyCharacterIsNotConnected(): void
    {
        $this->corporationMember(self::OTHER_CORPORATION_ID, ['Director']);

        self::assertFalse($this->corporationDirectorAccess()->isConnected(self::CORPORATION_ID, [EveConstants::CORPORATION_ASSETS_SCOPE]));
    }

    public function testADirectorWithoutTheRequestedScopeDoesNotConnectTheCorporation(): void
    {
        $this->corporationMember(self::CORPORATION_ID, ['Director'], [EveConstants::CORPORATION_ASSETS_SCOPE, EveConstants::CORPORATION_ROLES_SCOPE]);

        self::assertFalse($this->corporationDirectorAccess()->isConnected(self::CORPORATION_ID, [EveConstants::CORPORATION_BLUEPRINTS_SCOPE]));
    }

    public function testADirectorWithoutTheRolesScopeDoesNotConnectTheCorporation(): void
    {
        $this->corporationMember(self::CORPORATION_ID, ['Director'], [EveConstants::CORPORATION_ASSETS_SCOPE]);

        self::assertFalse($this->corporationDirectorAccess()->isConnected(self::CORPORATION_ID, [EveConstants::CORPORATION_ASSETS_SCOPE]));
    }

    public function testADirectorWhoseAuthIsInvalidDoesNotConnectTheCorporation(): void
    {
        $this->corporationMember(self::CORPORATION_ID, ['Director'], null, false);

        self::assertFalse($this->corporationDirectorAccess()->isConnected(self::CORPORATION_ID, [EveConstants::CORPORATION_ASSETS_SCOPE]));
    }

    public function testASecondLookupReadsNoRolesFromTheRememberedHolder(): void
    {
        $director = $this->corporationMember(self::CORPORATION_ID, ['Director']);
        $access = $this->corporationDirectorAccess();

        $access->isConnected(self::CORPORATION_ID, [EveConstants::CORPORATION_ASSETS_SCOPE]);
        $access->isConnected(self::CORPORATION_ID, [EveConstants::CORPORATION_ASSETS_SCOPE]);

        self::assertSame([$director->getEveCharacterId()], $this->rolesReadFor);
    }

    public function testEightChecksInOneReadScopeReadTheRolesOfEachCharacterOnce(): void
    {
        $this->corporationWithoutDirector(7);
        $readScopeMemory = new ReadScopeMemory();
        $access = $this->corporationDirectorAccess($readScopeMemory);

        $answers = $readScopeMemory->within(static fn (): array => array_map(
            static fn (): bool => $access->isConnected(self::CORPORATION_ID, [EveConstants::CORPORATION_ASSETS_SCOPE]),
            range(1, 8),
        ));

        self::assertSame(array_fill(0, 8, false), $answers);
        self::assertCount(7, $this->rolesReadFor);
    }

    public function testOtherScopesOrAnotherCorporationAreSearchedAgainInTheSameReadScope(): void
    {
        $this->corporationWithoutDirector(7);
        $this->corporationMember(self::OTHER_CORPORATION_ID, ['Director']);
        $readScopeMemory = new ReadScopeMemory();
        $access = $this->corporationDirectorAccess($readScopeMemory);

        $answers = $readScopeMemory->within(static fn (): array => [
            $access->isConnected(self::CORPORATION_ID, [EveConstants::CORPORATION_ASSETS_SCOPE]),
            $access->isConnected(self::CORPORATION_ID, [EveConstants::CORPORATION_BLUEPRINTS_SCOPE]),
            $access->isConnected(self::OTHER_CORPORATION_ID, [EveConstants::CORPORATION_ASSETS_SCOPE]),
            $access->isConnected(self::CORPORATION_ID, [EveConstants::CORPORATION_BLUEPRINTS_SCOPE]),
        ]);

        self::assertSame([false, false, true, false], $answers);
        self::assertCount(15, $this->rolesReadFor);
    }

    public function testOutsideAReadScopeEveryCheckSearchesAgain(): void
    {
        $this->corporationWithoutDirector(7);
        $access = $this->corporationDirectorAccess();

        $access->isConnected(self::CORPORATION_ID, [EveConstants::CORPORATION_ASSETS_SCOPE]);
        $access->isConnected(self::CORPORATION_ID, [EveConstants::CORPORATION_ASSETS_SCOPE]);

        self::assertCount(14, $this->rolesReadFor);
    }

    private function corporationWithoutDirector(int $memberCount): void
    {
        for ($member = 0; $member < $memberCount; ++$member) {
            $this->corporationMember(self::CORPORATION_ID, ['Accountant']);
        }
    }
}
