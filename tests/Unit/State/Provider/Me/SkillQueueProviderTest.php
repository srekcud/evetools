<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Me;

use ApiPlatform\Metadata\Get;
use App\ApiResource\Me\SkillQueueEntryResource;
use App\ApiResource\Me\SkillQueueResource;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\User;
use App\Service\Account\AuthenticatedUser;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use App\Service\TypeNameResolver;
use App\State\Provider\Me\SkillQueueProvider;
use App\Tests\Unit\Service\Industry\ResolvesTypeNamesFromSde;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Uuid;

#[CoversClass(SkillQueueProvider::class)]
final class SkillQueueProviderTest extends TestCase
{
    use ResolvesTypeNamesFromSde;

    private const int EVE_CHARACTER_ID = 2112000101;
    private const int FAILING_EVE_CHARACTER_ID = 2112000102;
    private const string READABLE_CHARACTER_UUID = '00000000-0000-4000-8000-000000196101';
    private const string FAILING_CHARACTER_UUID = '00000000-0000-4000-8000-000000196102';
    private const int INDUSTRY_SKILL_TYPE_ID = 3380;
    private const string INDUSTRY_SKILL_NAME = 'Industry';
    private const string COMPLETED_FINISH_DATE = '2020-06-01T10:00:00Z';
    private const string CURRENT_FINISH_DATE = '2099-03-14T08:30:00Z';
    private const string NEXT_FINISH_DATE = '2099-04-02T17:45:00Z';

    public function testCurrentlyTrainingSkillKnownToTheSdeKeepsItsSdeName(): void
    {
        $entry = $this->provideSingleSkillQueueEntry([
            ['skill_id' => self::INDUSTRY_SKILL_TYPE_ID, 'finished_level' => 4, 'finish_date' => self::COMPLETED_FINISH_DATE],
            ['skill_id' => self::INDUSTRY_SKILL_TYPE_ID, 'finished_level' => 5, 'finish_date' => self::CURRENT_FINISH_DATE],
        ]);

        $this->assertSame(self::INDUSTRY_SKILL_TYPE_ID, $entry->skillId);
        $this->assertSame(self::INDUSTRY_SKILL_NAME, $entry->skillName);
        $this->assertSame(5, $entry->finishedLevel);
        $this->assertSame(self::CURRENT_FINISH_DATE, $entry->finishDate);
        $this->assertSame(1, $entry->queueSize);
    }

    public function testCurrentlyTrainingSkillAbsentFromTheSdeHasAnUnknownTypeName(): void
    {
        $entry = $this->provideSingleSkillQueueEntry([
            ['skill_id' => self::INDUSTRY_SKILL_TYPE_ID, 'finished_level' => 4, 'finish_date' => self::COMPLETED_FINISH_DATE],
            ['skill_id' => self::ROBOTICS_TYPE_ID, 'finished_level' => 3, 'finish_date' => self::CURRENT_FINISH_DATE],
            ['skill_id' => self::INDUSTRY_SKILL_TYPE_ID, 'finished_level' => 5, 'finish_date' => self::NEXT_FINISH_DATE],
        ]);

        $this->assertSame(self::ROBOTICS_TYPE_ID, $entry->skillId);
        $this->assertNull($entry->skillName);
        $this->assertSame(3, $entry->finishedLevel);
        $this->assertSame(self::CURRENT_FINISH_DATE, $entry->finishDate);
        $this->assertSame(2, $entry->queueSize);
    }

    public function testCharacterWhoseEsiReadFailsStaysInTheListAsUnknownBesideTheReadableOne(): void
    {
        $skillQueue = $this->provideForReadableAndFailingCharacters(
            static fn (string $endpoint): array => $endpoint === '/characters/'.self::EVE_CHARACTER_ID.'/skillqueue/'
                ? [['skill_id' => self::INDUSTRY_SKILL_TYPE_ID, 'finished_level' => 5, 'finish_date' => self::CURRENT_FINISH_DATE]]
                : throw new \RuntimeException('ESI unavailable'),
        );

        $this->assertCount(2, $skillQueue->skillQueues);
        $entriesByCharacter = [];
        foreach ($skillQueue->skillQueues as $entry) {
            $entriesByCharacter[$entry->characterId] = $entry;
        }

        $readable = $entriesByCharacter[self::READABLE_CHARACTER_UUID];
        $this->assertFalse($readable->unknown);
        $this->assertSame(self::INDUSTRY_SKILL_TYPE_ID, $readable->skillId);
        $this->assertSame(self::CURRENT_FINISH_DATE, $readable->finishDate);

        $failing = $entriesByCharacter[self::FAILING_CHARACTER_UUID];
        $this->assertTrue($failing->unknown);
        $this->assertNull($failing->skillId);
        $this->assertNull($failing->skillName);
        $this->assertNull($failing->finishedLevel);
        $this->assertNull($failing->finishDate);
        $this->assertNull($failing->queueSize);
    }

    public function testReadableCharacterWithAnEmptyQueueProducesNoEntryWhileTheFailingOneStaysUnknown(): void
    {
        $skillQueue = $this->provideForReadableAndFailingCharacters(
            static fn (string $endpoint): array => $endpoint === '/characters/'.self::EVE_CHARACTER_ID.'/skillqueue/'
                ? []
                : throw new \RuntimeException('ESI unavailable'),
        );

        $this->assertCount(1, $skillQueue->skillQueues);
        $this->assertSame(self::FAILING_CHARACTER_UUID, $skillQueue->skillQueues[0]->characterId);
        $this->assertTrue($skillQueue->skillQueues[0]->unknown);
    }

    public function testCharacterWhoseTokenRefreshFailsIsReportedAsUnknown(): void
    {
        $skillQueue = $this->provideForReadableAndFailingCharacters(
            static fn (string $endpoint): array => [['skill_id' => self::INDUSTRY_SKILL_TYPE_ID, 'finished_level' => 5, 'finish_date' => self::CURRENT_FINISH_DATE]],
            self::FAILING_EVE_CHARACTER_ID,
        );

        $this->assertCount(2, $skillQueue->skillQueues);
        $unknownCharacterIds = [];
        foreach ($skillQueue->skillQueues as $entry) {
            if ($entry->unknown) {
                $unknownCharacterIds[] = $entry->characterId;
            }
        }
        $this->assertSame([self::FAILING_CHARACTER_UUID], $unknownCharacterIds);
    }

    public function testUnsavedCharacterWhoseEsiReadFailsIsReportedAsUnknownWithAnEmptyCharacterId(): void
    {
        $character = new Character();
        $character->setEveCharacterId(self::FAILING_EVE_CHARACTER_ID);
        $token = new EveToken();
        $token->setAccessTokenExpiresAt(new \DateTimeImmutable('+1 hour'));
        $character->setEveToken($token);
        $user = new User();
        $user->addCharacter($character);

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willThrowException(new \LogicException('Unexpected uncached ESI GET call'));
        $esiClient->method('getWithCache')->willThrowException(new \RuntimeException('ESI unavailable'));

        $provider = new SkillQueueProvider(
            new AuthenticatedUser($security),
            $esiClient,
            $this->createStub(TokenManager::class),
            new TypeNameResolver($this->sdeTypeRepositoryKnowing([])));

        $skillQueue = $provider->provide(new Get());

        $this->assertCount(1, $skillQueue->skillQueues);
        $this->assertSame('', $skillQueue->skillQueues[0]->characterId);
        $this->assertTrue($skillQueue->skillQueues[0]->unknown);
    }

    private function provideForReadableAndFailingCharacters(callable $esiGet, ?int $eveCharacterIdWithFailingToken = null): SkillQueueResource
    {
        $user = new User();
        $tokensByCharacter = [];
        foreach ([
            [self::EVE_CHARACTER_ID, self::READABLE_CHARACTER_UUID],
            [self::FAILING_EVE_CHARACTER_ID, self::FAILING_CHARACTER_UUID],
        ] as [$eveCharacterId, $uuid]) {
            $character = new Character();
            $character->setEveCharacterId($eveCharacterId);
            $idProperty = new \ReflectionProperty(Character::class, 'id');
            $idProperty->setValue($character, Uuid::fromString($uuid));
            $token = new EveToken();
            $token->setAccessTokenExpiresAt(new \DateTimeImmutable('+1 hour'));
            $character->setEveToken($token);
            $user->addCharacter($character);
            $tokensByCharacter[spl_object_id($token)] = $eveCharacterId;
        }

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willThrowException(new \LogicException('Unexpected uncached ESI GET call'));
        $esiClient->method('getWithCache')->willReturnCallback(static fn (string $endpoint): array => $esiGet($endpoint));

        $tokenManager = $this->createStub(TokenManager::class);
        $tokenManager->method('getValidAccessToken')->willReturnCallback(
            static fn (EveToken $token): string => ($tokensByCharacter[spl_object_id($token)] ?? null) === $eveCharacterIdWithFailingToken
                ? throw new \RuntimeException('Token refresh failed')
                : 'valid-access-token',
        );

        $provider = new SkillQueueProvider(
            new AuthenticatedUser($security),
            $esiClient,
            $tokenManager,
            new TypeNameResolver($this->sdeTypeRepositoryKnowing([self::INDUSTRY_SKILL_TYPE_ID => self::INDUSTRY_SKILL_NAME])));

        return $provider->provide(new Get());
    }

    private function provideSingleSkillQueueEntry(array $esiSkillQueue): SkillQueueEntryResource
    {
        $character = new Character();
        $character->setEveCharacterId(self::EVE_CHARACTER_ID);
        $token = new EveToken();
        $token->setAccessTokenExpiresAt(new \DateTimeImmutable('+1 hour'));
        $character->setEveToken($token);
        $user = new User();
        $user->addCharacter($character);

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willThrowException(new \LogicException('Unexpected uncached ESI GET call'));
        $esiClient->method('getWithCache')->willReturnCallback(
            static fn (string $endpoint): array => $endpoint === '/characters/'.self::EVE_CHARACTER_ID.'/skillqueue/'
                ? $esiSkillQueue
                : throw new \LogicException('Unexpected ESI GET '.$endpoint),
        );

        $tokenManager = $this->createStub(TokenManager::class);
        $tokenManager->method('getValidAccessToken')->willReturn('valid-access-token');

        $provider = new SkillQueueProvider(
            new AuthenticatedUser($security),
            $esiClient,
            $tokenManager,
            new TypeNameResolver($this->sdeTypeRepositoryKnowing([self::INDUSTRY_SKILL_TYPE_ID => self::INDUSTRY_SKILL_NAME])));

        $skillQueue = $provider->provide(new Get());

        $this->assertCount(1, $skillQueue->skillQueues);

        return $skillQueue->skillQueues[0];
    }
}
