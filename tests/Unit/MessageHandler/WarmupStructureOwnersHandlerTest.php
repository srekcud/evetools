<?php

declare(strict_types=1);

namespace App\Tests\Unit\MessageHandler;

use App\Entity\CachedAsset;
use App\Entity\CachedStructure;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\User;
use App\Exception\EsiApiException;
use App\Message\WarmupStructureOwnersMessage;
use App\MessageHandler\WarmupStructureOwnersHandler;
use App\Repository\CachedAssetRepository;
use App\Repository\CachedStructureRepository;
use App\Repository\CharacterRepository;
use App\Repository\UserRepository;
use App\Service\ESI\EsiClient;
use App\Service\ESI\Structure\StructureResolver;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(WarmupStructureOwnersHandler::class)]
final class WarmupStructureOwnersHandlerTest extends TestCase
{
    private const string USER_ID = '0192a5c4-0000-7000-8000-000000000001';
    private const int FIRST_STRUCTURE_ID = 1035466617947;
    private const int SECOND_STRUCTURE_ID = 1035466617948;
    private const int OWNER_CORPORATION_ID = 98000001;

    public function testAStructureTheEsiAnsweredIsStoredWithItsOwner(): void
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturn(['name' => 'Jita - Azbel One', 'solar_system_id' => 30000142, 'owner_id' => self::OWNER_CORPORATION_ID, 'type_id' => 35826]);
        $persisted = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $this->handler($esiClient, $entityManager, [self::FIRST_STRUCTURE_ID])(new WarmupStructureOwnersMessage(self::USER_ID));

        self::assertCount(1, $persisted);
        self::assertInstanceOf(CachedStructure::class, $persisted[0]);
        self::assertSame(self::FIRST_STRUCTURE_ID, $persisted[0]->getStructureId());
        self::assertSame(self::OWNER_CORPORATION_ID, $persisted[0]->getOwnerCorporationId());
    }

    public function testAStructureAnsweredWithoutANameStillGetsItsOwnerStored(): void
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturn(['solar_system_id' => 30000142, 'owner_id' => self::OWNER_CORPORATION_ID, 'type_id' => 35826]);
        $persisted = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $this->handler($esiClient, $entityManager, [self::FIRST_STRUCTURE_ID])(new WarmupStructureOwnersMessage(self::USER_ID));

        self::assertCount(1, $persisted);
        self::assertSame(self::OWNER_CORPORATION_ID, $persisted[0]->getOwnerCorporationId());
    }

    public function testAStructureWithoutAccessIsLeftOutAndTheWarmupGoesOn(): void
    {
        $esiClient = $this->createMock(EsiClient::class);
        $esiClient->expects(self::exactly(2))->method('get')->willReturnCallback(static function (string $endpoint): array {
            if (str_contains($endpoint, (string) self::FIRST_STRUCTURE_ID)) {
                throw EsiApiException::forbidden('Forbidden', $endpoint);
            }

            return ['name' => 'Perimeter - Tatara', 'solar_system_id' => 30000144, 'owner_id' => self::OWNER_CORPORATION_ID, 'type_id' => 35836];
        });
        $persisted = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $this->handler($esiClient, $entityManager, [self::FIRST_STRUCTURE_ID, self::SECOND_STRUCTURE_ID])(new WarmupStructureOwnersMessage(self::USER_ID));

        self::assertCount(1, $persisted);
        self::assertSame(self::SECOND_STRUCTURE_ID, $persisted[0]->getStructureId());
    }

    public function testTheWarmupStopsAtTheFirstEsiRateLimit(): void
    {
        $esiClient = $this->createMock(EsiClient::class);
        $esiClient->expects(self::once())->method('get')->willThrowException(EsiApiException::fromResponse(420, 'Error limited', '/universe/structures/' . self::FIRST_STRUCTURE_ID . '/'));
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('persist');

        $this->handler($esiClient, $entityManager, [self::FIRST_STRUCTURE_ID, self::SECOND_STRUCTURE_ID])(new WarmupStructureOwnersMessage(self::USER_ID));
    }

    /** @param list<int> $structureIds */
    private function handler(EsiClient $esiClient, EntityManagerInterface $entityManager, array $structureIds): WarmupStructureOwnersHandler
    {
        $character = $this->createStub(Character::class);
        $character->method('getEveToken')->willReturn($this->createStub(EveToken::class));
        $character->method('isAuthValid')->willReturn(true);

        $user = $this->createStub(User::class);
        $user->method('getCharacters')->willReturn(new ArrayCollection([$character]));
        $user->method('getCorporationId')->willReturn(null);

        $userRepository = $this->createStub(UserRepository::class);
        $userRepository->method('find')->willReturn($user);

        $assets = array_map(function (int $structureId): CachedAsset {
            $asset = $this->createStub(CachedAsset::class);
            $asset->method('getLocationId')->willReturn($structureId);

            return $asset;
        }, $structureIds);
        $assetRepository = $this->createStub(CachedAssetRepository::class);
        $assetRepository->method('findByCharacter')->willReturn($assets);

        $structureRepository = $this->createStub(CachedStructureRepository::class);
        $structureRepository->method('findByStructureIds')->willReturn([]);

        return new WarmupStructureOwnersHandler(
            $userRepository,
            $this->createStub(CharacterRepository::class),
            $assetRepository,
            $structureRepository,
            new StructureResolver($esiClient, $structureRepository, $entityManager, new NullLogger()),
            $entityManager,
            new NullLogger(),
        );
    }
}
