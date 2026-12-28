<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Ansiblex;

use ApiPlatform\Metadata\Get;
use App\Entity\Character;
use App\Entity\User;
use App\Repository\AnsiblexJumpGateRepository;
use App\Service\Account\AuthenticatedUser;
use App\State\Provider\Ansiblex\AnsiblexGraphProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

#[CoversClass(AnsiblexGraphProvider::class)]
final class AnsiblexGraphProviderTest extends TestCase
{
    private const int MAIN_ALLIANCE_ID = 99001664;
    private const int ALLIANCE_GRAPH_SYSTEM_A = 30000001;
    private const int ALLIANCE_GRAPH_SYSTEM_B = 30000002;

    public function testGraphIsRequestedForTheAllianceOfTheMainCharacter(): void
    {
        $repository = $this->createMock(AnsiblexJumpGateRepository::class);
        $repository->expects($this->once())
            ->method('getAdjacencyList')
            ->with(self::MAIN_ALLIANCE_ID)
            ->willReturn([
                self::ALLIANCE_GRAPH_SYSTEM_A => [self::ALLIANCE_GRAPH_SYSTEM_B],
                self::ALLIANCE_GRAPH_SYSTEM_B => [self::ALLIANCE_GRAPH_SYSTEM_A],
            ]);

        $resource = $this->provider($this->userInAlliance(self::MAIN_ALLIANCE_ID), $repository)
            ->provide(new Get());

        $this->assertSame(2, $resource->totalSystems);
        $this->assertSame([self::ALLIANCE_GRAPH_SYSTEM_B], $resource->graph[self::ALLIANCE_GRAPH_SYSTEM_A]);
    }

    public function testGraphIsNotScopedWhenTheMainCharacterHasNoAllianceLikeTheList(): void
    {
        $repository = $this->createMock(AnsiblexJumpGateRepository::class);
        $repository->expects($this->once())
            ->method('getAdjacencyList')
            ->with(null)
            ->willReturn([]);

        $resource = $this->provider($this->userInAlliance(null), $repository)->provide(new Get());

        $this->assertSame(0, $resource->totalSystems);
    }

    public function testGraphIsNotScopedWhenTheUserHasNoMainCharacter(): void
    {
        $repository = $this->createMock(AnsiblexJumpGateRepository::class);
        $repository->expects($this->once())
            ->method('getAdjacencyList')
            ->with(null)
            ->willReturn([]);

        $this->provider(new User(), $repository)->provide(new Get());
    }

    public function testAnonymousUserIsRefusedBeforeAnyGateIsRead(): void
    {
        $repository = $this->createMock(AnsiblexJumpGateRepository::class);
        $repository->expects($this->never())->method('getAdjacencyList');

        $this->expectException(UnauthorizedHttpException::class);

        $this->provider(null, $repository)->provide(new Get());
    }

    private function provider(?User $user, AnsiblexJumpGateRepository $repository): AnsiblexGraphProvider
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        return new AnsiblexGraphProvider(new AuthenticatedUser($security), $repository);
    }

    private function userInAlliance(?int $allianceId): User
    {
        $character = (new Character())->setAllianceId($allianceId);
        $user = new User();
        $user->setMainCharacter($character);

        return $user;
    }
}
