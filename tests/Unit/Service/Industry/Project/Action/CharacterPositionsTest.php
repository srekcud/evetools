<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Action;

use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\User;
use App\Service\ESI\CharacterLocation;
use App\Service\ESI\CharacterLocationReader;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use App\Service\Industry\Project\Action\CharacterPositions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(CharacterPositions::class)]
#[Group('issue-1300')]
final class CharacterPositionsTest extends TestCase
{
    private const int MAIN_EVE_CHARACTER_ID = 2_112_130_001;
    private const int ALT_EVE_CHARACTER_ID = 2_112_130_002;
    private const int OFFLINE_ALT_EVE_CHARACTER_ID = 2_112_130_003;
    private const int OTHER_PILOT_EVE_CHARACTER_ID = 2_112_130_099;

    public function testPositionsAreTheReadableLocationsOfEveryCharacterOfTheUser(): void
    {
        $user = $this->userWithCharacters(self::MAIN_EVE_CHARACTER_ID, self::ALT_EVE_CHARACTER_ID);
        $mainLocation = new CharacterLocation(30_000_144, null, 1_040_000_001_000, true, new \DateTimeImmutable('2026-11-22T10:15:00Z'));
        $altLocation = new CharacterLocation(30_000_142, 60_003_760, null, false, null);
        $reader = $this->readerLocating([self::MAIN_EVE_CHARACTER_ID => $mainLocation, self::ALT_EVE_CHARACTER_ID => $altLocation]);

        self::assertSame([$mainLocation, $altLocation], (new CharacterPositions($reader, $this->createStub(EsiClient::class)))->of($user));
    }

    public function testCharacterWhoseLocationCannotBeReadIsLeftOut(): void
    {
        $user = $this->userWithCharacters(self::MAIN_EVE_CHARACTER_ID, self::OFFLINE_ALT_EVE_CHARACTER_ID, self::ALT_EVE_CHARACTER_ID);
        $altLocation = new CharacterLocation(30_000_142, 60_003_760, null, true, null);
        $reader = $this->readerLocating([self::MAIN_EVE_CHARACTER_ID => null, self::OFFLINE_ALT_EVE_CHARACTER_ID => null, self::ALT_EVE_CHARACTER_ID => $altLocation]);

        self::assertSame([$altLocation], (new CharacterPositions($reader, $this->createStub(EsiClient::class)))->of($user));
    }

    public function testNoReadableLocationGivesNoPosition(): void
    {
        $user = $this->userWithCharacters(self::MAIN_EVE_CHARACTER_ID);
        $reader = $this->readerLocating([self::MAIN_EVE_CHARACTER_ID => null]);

        self::assertSame([], (new CharacterPositions($reader, $this->createStub(EsiClient::class)))->of($user));
    }

    public function testOnlyTheCharactersOfTheGivenUserAreRead(): void
    {
        $user = $this->userWithCharacters(self::MAIN_EVE_CHARACTER_ID, self::ALT_EVE_CHARACTER_ID);
        $this->userWithCharacters(self::OTHER_PILOT_EVE_CHARACTER_ID);
        $readEveCharacterIds = [];
        $reader = $this->createStub(CharacterLocationReader::class);
        $reader->method('read')->willReturnCallback(static function (Character $character) use (&$readEveCharacterIds): ?CharacterLocation {
            $readEveCharacterIds[] = $character->getEveCharacterId();

            return null;
        });

        (new CharacterPositions($reader, $this->createStub(EsiClient::class)))->of($user);

        self::assertSame([self::MAIN_EVE_CHARACTER_ID, self::ALT_EVE_CHARACTER_ID], $readEveCharacterIds);
    }

    #[Group('issue-1865')]
    public function testLocationAndOnlineStatusAreRequestedTogetherOnlyForTheCharactersHoldingBothScopes(): void
    {
        $user = $this->userWithCharacters(self::MAIN_EVE_CHARACTER_ID, self::OFFLINE_ALT_EVE_CHARACTER_ID, self::ALT_EVE_CHARACTER_ID);
        $scopesByEveCharacterId = [
            self::MAIN_EVE_CHARACTER_ID => ['esi-location.read_location.v1', 'esi-location.read_online.v1'],
            self::OFFLINE_ALT_EVE_CHARACTER_ID => ['esi-location.read_online.v1'],
            self::ALT_EVE_CHARACTER_ID => ['esi-location.read_location.v1', 'esi-location.read_online.v1'],
        ];
        foreach ($user->getCharacters() as $character) {
            $character->setEveToken((new EveToken())->setScopes($scopesByEveCharacterId[$character->getEveCharacterId()]));
        }
        $answersByPath = [
            '/characters/2112130001/location/' => ['solar_system_id' => 30_000_144],
            '/characters/2112130001/online/' => ['online' => true],
            '/characters/2112130002/location/' => ['solar_system_id' => 30_000_142],
            '/characters/2112130002/online/' => ['online' => false],
        ];
        $esiEvents = [];
        $httpClient = new MockHttpClient(static function (string $method, string $url) use (&$esiEvents, $answersByPath): MockResponse {
            $path = substr($url, strlen('https://esi.test/latest'));
            $esiEvents[] = 'request '.$path;
            if (!isset($answersByPath[$path])) {
                return new MockResponse('{"error":"forbidden"}', ['http_code' => 403]);
            }
            $chunks = (static function () use (&$esiEvents, $path, $answersByPath): \Generator {
                $esiEvents[] = 'read '.$path;
                yield json_encode($answersByPath[$path], JSON_THROW_ON_ERROR);
            })();

            return new MockResponse($chunks, ['response_headers' => ['Content-Type' => 'application/json']]);
        });
        $esiClient = new EsiClient($httpClient, new TagAwareAdapter(new ArrayAdapter()), $this->createStub(TokenManager::class), 'https://esi.test/latest', new NullLogger());

        $positions = (new CharacterPositions(new CharacterLocationReader($esiClient), $esiClient))->of($user);

        $prefetched = array_slice($esiEvents, 0, 4);
        sort($prefetched);
        self::assertSame(array_map(static fn (string $path): string => 'request '.$path, array_keys($answersByPath)), $prefetched);
        self::assertSame(
            [...array_keys($answersByPath), '/characters/2112130003/location/'],
            $this->requestedPaths($esiEvents),
        );
        self::assertSame(
            [[30_000_144, true], [30_000_142, false]],
            array_map(static fn (CharacterLocation $position): array => [$position->solarSystemId, $position->online], $positions),
        );
    }

    private function requestedPaths(array $esiEvents): array
    {
        $paths = [];
        foreach ($esiEvents as $event) {
            if (str_starts_with($event, 'request ')) {
                $paths[] = substr($event, strlen('request '));
            }
        }
        sort($paths);

        return $paths;
    }

    private function readerLocating(array $locationsByEveCharacterId): CharacterLocationReader
    {
        $reader = $this->createStub(CharacterLocationReader::class);
        $reader->method('read')->willReturnCallback(
            static fn (Character $character): ?CharacterLocation => $locationsByEveCharacterId[$character->getEveCharacterId()],
        );

        return $reader;
    }

    private function userWithCharacters(int ...$eveCharacterIds): User
    {
        $user = new User();
        foreach ($eveCharacterIds as $eveCharacterId) {
            $character = (new Character())->setEveCharacterId($eveCharacterId)->setName('Pilot '.$eveCharacterId);
            $user->addCharacter($character);
            if ($user->getMainCharacter() === null) {
                $user->setMainCharacter($character);
            }
        }

        return $user;
    }
}
