<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ESI\Structure;

use App\Entity\CachedStructure;
use App\Entity\EveToken;
use App\Enum\StructureResolutionStatus;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;
use App\Repository\CachedStructureRepository;
use App\Service\ESI\EsiClient;
use App\Service\ESI\Structure\StructureResolution;
use App\Service\ESI\Structure\StructureResolver;
use App\Tests\Unit\Support\RecordingLogger;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

#[CoversClass(StructureResolver::class)]
#[CoversClass(StructureResolution::class)]
final class StructureResolverTest extends TestCase
{
    private const int STRUCTURE_ID = 1035466617947;
    private const int SOLAR_SYSTEM_ID = 30000142;
    private const int OWNER_CORPORATION_ID = 98000001;
    private const int AZBEL_TYPE_ID = 35826;
    private const string STRUCTURE_ENDPOINT = '/universe/structures/1035466617947/';
    private const string STRUCTURE_NAME = 'Jita - Azbel One';

    private EsiClient&Stub $esiClient;
    private CachedStructureRepository&Stub $repository;
    private EntityManagerInterface&Stub $entityManager;
    private EveToken $token;

    protected function setUp(): void
    {
        $this->esiClient = $this->createStub(EsiClient::class);
        $this->repository = $this->createStub(CachedStructureRepository::class);
        $this->entityManager = $this->createStub(EntityManagerInterface::class);
        $this->token = $this->createStub(EveToken::class);
    }

    public function testFetchReturnsTheStructureTheEsiAnswered(): void
    {
        $this->esiClient->method('get')->willReturn($this->answer());

        $structure = $this->resolver()->fetch(self::STRUCTURE_ID, $this->token);

        self::assertSame(StructureResolutionStatus::Resolved, $structure->status);
        self::assertSame(self::STRUCTURE_NAME, $structure->name);
        self::assertSame(self::SOLAR_SYSTEM_ID, $structure->solarSystemId);
        self::assertSame(self::OWNER_CORPORATION_ID, $structure->ownerCorporationId);
        self::assertSame(self::AZBEL_TYPE_ID, $structure->typeId);
    }

    public function testFetchKeepsAnAbsentOwnerAndTypeUnknownInsteadOfDefaulting(): void
    {
        $this->esiClient->method('get')->willReturn(['name' => self::STRUCTURE_NAME, 'solar_system_id' => self::SOLAR_SYSTEM_ID]);

        $structure = $this->resolver()->fetch(self::STRUCTURE_ID, $this->token);

        self::assertTrue($structure->isResolved());
        self::assertNull($structure->ownerCorporationId);
        self::assertNull($structure->typeId);
    }

    public function testFetchReadsTheStructureEndpointWithTheGivenToken(): void
    {
        $esiClient = $this->createMock(EsiClient::class);
        $esiClient->expects(self::once())->method('get')->with(self::STRUCTURE_ENDPOINT, $this->token)->willReturn($this->answer());

        (new StructureResolver($esiClient, $this->repository, $this->entityManager, new NullLogger()))->fetch(self::STRUCTURE_ID, $this->token);
    }

    public function testFetchWithoutATokenIsUnavailableAndDoesNotCallTheEsi(): void
    {
        $esiClient = $this->createMock(EsiClient::class);
        $esiClient->expects(self::never())->method('get');

        $structure = (new StructureResolver($esiClient, $this->repository, $this->entityManager, new NullLogger()))->fetch(self::STRUCTURE_ID, null);

        self::assertSame(StructureResolutionStatus::Unavailable, $structure->status);
        self::assertNull($structure->name);
    }

    public function testFetchForbiddenOnTheStructureEndpointIsNoAccess(): void
    {
        $this->esiClient->method('get')->willThrowException(EsiApiException::forbidden('Forbidden', self::STRUCTURE_ENDPOINT));

        $structure = $this->resolver()->fetch(self::STRUCTURE_ID, $this->token);

        self::assertSame(StructureResolutionStatus::NoAccess, $structure->status);
        self::assertNull($structure->name);
    }

    public function testFetchNotFoundOnTheStructureEndpointIsNotFound(): void
    {
        $this->esiClient->method('get')->willThrowException(EsiApiException::notFound('Not found', self::STRUCTURE_ENDPOINT));

        self::assertSame(StructureResolutionStatus::NotFound, $this->resolver()->fetch(self::STRUCTURE_ID, $this->token)->status);
    }

    public function testFetchForbiddenOnAnotherEndpointIsNotAnAccessVerdict(): void
    {
        $this->esiClient->method('get')->willThrowException(EsiApiException::forbidden('SSO refused the refresh'));

        self::assertSame(StructureResolutionStatus::Unavailable, $this->resolver()->fetch(self::STRUCTURE_ID, $this->token)->status);
    }

    /** @return iterable<string, array{\Throwable}> */
    public static function rateLimitedFailures(): iterable
    {
        yield '420 error budget spent' => [EsiApiException::fromResponse(420, 'Error limited', self::STRUCTURE_ENDPOINT)];
        yield '429 rate limit' => [EsiApiException::fromResponse(429, 'Too many requests', self::STRUCTURE_ENDPOINT)];
        yield 'error limited message' => [EsiApiException::fromResponse(500, 'Error limited, retry later', self::STRUCTURE_ENDPOINT)];
    }

    #[DataProvider('rateLimitedFailures')]
    public function testFetchReportsAnEsiRateLimit(\Throwable $failure): void
    {
        $this->esiClient->method('get')->willThrowException($failure);

        self::assertSame(StructureResolutionStatus::RateLimited, $this->resolver()->fetch(self::STRUCTURE_ID, $this->token)->status);
    }

    /** @return iterable<string, array{\Throwable}> */
    public static function unavailableFailures(): iterable
    {
        yield 'server error' => [EsiApiException::fromResponse(502, 'Bad Gateway', self::STRUCTURE_ENDPOINT)];
        yield 'network error' => [EsiApiException::fromResponse(0, 'Network error', self::STRUCTURE_ENDPOINT)];
        yield 'revoked token' => [new EveAuthRequiredException('2112299001')];
        yield 'transport failure' => [new \RuntimeException('connection reset')];
        yield 'malformed json' => [new \JsonException('Syntax error')];
    }

    #[DataProvider('unavailableFailures')]
    public function testFetchReportsAnyOtherFailureAsUnavailable(\Throwable $failure): void
    {
        $this->esiClient->method('get')->willThrowException($failure);

        self::assertSame(StructureResolutionStatus::Unavailable, $this->resolver()->fetch(self::STRUCTURE_ID, $this->token)->status);
    }

    public function testFetchDoesNotSwallowAProgrammingError(): void
    {
        $this->esiClient->method('get')->willThrowException(new \LogicException('bug'));

        $this->expectException(\LogicException::class);

        $this->resolver()->fetch(self::STRUCTURE_ID, $this->token);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function answersWithoutAName(): iterable
    {
        yield 'name absent' => [['solar_system_id' => self::SOLAR_SYSTEM_ID, 'owner_id' => self::OWNER_CORPORATION_ID, 'type_id' => self::AZBEL_TYPE_ID]];
        yield 'name empty' => [['name' => '', 'solar_system_id' => self::SOLAR_SYSTEM_ID, 'owner_id' => self::OWNER_CORPORATION_ID, 'type_id' => self::AZBEL_TYPE_ID]];
        yield 'name blank' => [['name' => '  ', 'solar_system_id' => self::SOLAR_SYSTEM_ID, 'owner_id' => self::OWNER_CORPORATION_ID, 'type_id' => self::AZBEL_TYPE_ID]];
    }

    /** @param array<string, mixed> $answer */
    #[DataProvider('answersWithoutAName')]
    public function testFetchKeepsTheLocationOfAStructureWithoutAnExplicitName(array $answer): void
    {
        $this->esiClient->method('get')->willReturn($answer);

        $structure = $this->resolver()->fetch(self::STRUCTURE_ID, $this->token);

        self::assertSame(StructureResolutionStatus::Unnamed, $structure->status);
        self::assertNull($structure->name);
        self::assertSame(self::SOLAR_SYSTEM_ID, $structure->solarSystemId);
        self::assertTrue($structure->hasAnswered());
        self::assertFalse($structure->isResolved());
    }

    public function testResolveServesAStructureFromTheDatabaseWithoutCallingTheEsi(): void
    {
        $esiClient = $this->createMock(EsiClient::class);
        $esiClient->expects(self::never())->method('get');
        $this->repository->method('findByStructureId')->willReturn($this->row(self::STRUCTURE_NAME));

        $structure = (new StructureResolver($esiClient, $this->repository, $this->entityManager, new NullLogger()))->resolve(self::STRUCTURE_ID, $this->token);

        self::assertSame(StructureResolutionStatus::Resolved, $structure->status);
        self::assertSame(self::STRUCTURE_NAME, $structure->name);
        self::assertSame(self::OWNER_CORPORATION_ID, $structure->ownerCorporationId);
    }

    public function testResolveReadsTheDatabaseOnceThenServesTheMemory(): void
    {
        $repository = $this->createMock(CachedStructureRepository::class);
        $repository->expects(self::once())->method('findByStructureId')->willReturn($this->row(self::STRUCTURE_NAME));
        $esiClient = $this->createMock(EsiClient::class);
        $esiClient->expects(self::never())->method('get');
        $resolver = new StructureResolver($esiClient, $repository, $this->entityManager, new NullLogger());

        $resolver->resolve(self::STRUCTURE_ID, $this->token);
        $second = $resolver->resolve(self::STRUCTURE_ID, $this->token);

        self::assertSame(self::STRUCTURE_NAME, $second->name);
    }

    public function testWarmLoadsKnownStructuresInOneQueryAndSkipsUnresolvedOnes(): void
    {
        $repository = $this->createMock(CachedStructureRepository::class);
        $repository->expects(self::once())->method('findByStructureIds')->with([self::STRUCTURE_ID, 1035466617948])->willReturn([
            self::STRUCTURE_ID => $this->row(self::STRUCTURE_NAME),
            1035466617948 => $this->row('Structure #1035466617948'),
        ]);
        $repository->expects(self::once())->method('findByStructureId')->with(1035466617948)->willReturn(null);
        $esiClient = $this->createMock(EsiClient::class);
        $esiClient->expects(self::once())->method('get')->willReturn($this->answer());
        $resolver = new StructureResolver($esiClient, $repository, $this->entityManager, new NullLogger());

        $resolver->warm([self::STRUCTURE_ID, 1035466617948]);

        self::assertSame(self::STRUCTURE_NAME, $resolver->resolve(self::STRUCTURE_ID, $this->token)->name);
        self::assertTrue($resolver->resolve(1035466617948, $this->token)->isResolved());
    }

    public function testResolveFetchesAndPersistsAnUnknownStructure(): void
    {
        $this->esiClient->method('get')->willReturn($this->answer());
        $persisted = [];
        $this->entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $structure = $this->resolver()->resolve(self::STRUCTURE_ID, $this->token);

        self::assertSame(self::STRUCTURE_NAME, $structure->name);
        self::assertCount(1, $persisted);
        self::assertInstanceOf(CachedStructure::class, $persisted[0]);
        self::assertSame(self::STRUCTURE_ID, $persisted[0]->getStructureId());
        self::assertSame(self::STRUCTURE_NAME, $persisted[0]->getName());
        self::assertSame(self::SOLAR_SYSTEM_ID, $persisted[0]->getSolarSystemId());
        self::assertSame(self::OWNER_CORPORATION_ID, $persisted[0]->getOwnerCorporationId());
        self::assertSame(self::AZBEL_TYPE_ID, $persisted[0]->getTypeId());
    }

    public function testResolveWithoutAccessIsReportedAndKeptAsAPlaceholderRowToRetryLater(): void
    {
        $this->esiClient->method('get')->willThrowException(EsiApiException::forbidden('Forbidden', self::STRUCTURE_ENDPOINT));
        $persisted = [];
        $this->entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $structure = $this->resolver()->resolve(self::STRUCTURE_ID, $this->token);

        self::assertSame(StructureResolutionStatus::NoAccess, $structure->status);
        self::assertNull($structure->name);
        self::assertCount(1, $persisted);
        self::assertSame('Structure #' . self::STRUCTURE_ID, $persisted[0]->getName());
        self::assertNotNull($persisted[0]->getLastResolutionAttemptAt());
    }

    public function testResolveWithoutATokenDoesNotStartTheRetryDelay(): void
    {
        $persisted = [];
        $this->entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $structure = $this->resolver()->resolve(self::STRUCTURE_ID, null);

        self::assertSame(StructureResolutionStatus::Unavailable, $structure->status);
        self::assertNull($persisted[0]->getLastResolutionAttemptAt());
    }

    public function testResolveDoesNotCallTheEsiAgainBeforeTheRetryDelayOfAnUnresolvedStructure(): void
    {
        $esiClient = $this->createMock(EsiClient::class);
        $esiClient->expects(self::never())->method('get');
        $unresolved = $this->row('Structure #' . self::STRUCTURE_ID)->setLastResolutionAttemptAt(new \DateTimeImmutable('-1 hour'));
        $this->repository->method('findByStructureId')->willReturn($unresolved);

        $structure = (new StructureResolver($esiClient, $this->repository, $this->entityManager, new NullLogger()))->resolve(self::STRUCTURE_ID, $this->token);

        self::assertSame(StructureResolutionStatus::Unavailable, $structure->status);
    }

    public function testResolveRetriesAnUnresolvedStructureOnceTheRetryDelayHasPassed(): void
    {
        $this->esiClient->method('get')->willReturn($this->answer());
        $unresolved = $this->row('Structure #' . self::STRUCTURE_ID)->setLastResolutionAttemptAt(new \DateTimeImmutable('-7 hours'));
        $this->repository->method('findByStructureId')->willReturn($unresolved);

        $structure = $this->resolver()->resolve(self::STRUCTURE_ID, $this->token);

        self::assertSame(self::STRUCTURE_NAME, $structure->name);
        self::assertSame(self::STRUCTURE_NAME, $unresolved->getName());
    }

    public function testResolveRetriesAnUnresolvedStructureThatWasNeverAttempted(): void
    {
        $this->esiClient->method('get')->willReturn($this->answer());
        $this->repository->method('findByStructureId')->willReturn($this->row('Structure #' . self::STRUCTURE_ID));

        self::assertTrue($this->resolver()->resolve(self::STRUCTURE_ID, $this->token)->isResolved());
    }

    public function testResolveDoesNotPersistTwoRowsForTheSameUnresolvedStructureInOneRun(): void
    {
        $this->esiClient->method('get')->willThrowException(EsiApiException::forbidden('Forbidden', self::STRUCTURE_ENDPOINT));
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('persist');
        $resolver = new StructureResolver($this->esiClient, $this->repository, $entityManager, new NullLogger());

        $resolver->resolve(self::STRUCTURE_ID, $this->token);
        $resolver->resolve(self::STRUCTURE_ID, $this->token);
    }

    public function testResolveOfAStructureWithoutAnExplicitNameIsRememberedAsUnnamedAndNotRetried(): void
    {
        $esiClient = $this->createMock(EsiClient::class);
        $esiClient->expects(self::once())->method('get')->willReturn(['solar_system_id' => self::SOLAR_SYSTEM_ID, 'type_id' => self::AZBEL_TYPE_ID]);
        $resolver = new StructureResolver($esiClient, $this->repository, $this->entityManager, new NullLogger());

        $first = $resolver->resolve(self::STRUCTURE_ID, $this->token);
        $second = $resolver->resolve(self::STRUCTURE_ID, $this->token);

        self::assertSame(StructureResolutionStatus::Unnamed, $first->status);
        self::assertSame(self::SOLAR_SYSTEM_ID, $first->solarSystemId);
        self::assertSame(StructureResolutionStatus::Unnamed, $second->status);
    }

    public function testRememberUpdatesTheExistingRowInsteadOfCreatingAnother(): void
    {
        $existing = $this->row('Structure #' . self::STRUCTURE_ID);
        $this->repository->method('findByStructureId')->willReturn($existing);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('persist');

        (new StructureResolver($this->esiClient, $this->repository, $entityManager, new NullLogger()))->remember(self::STRUCTURE_ID, StructureResolution::resolved(self::STRUCTURE_NAME, self::SOLAR_SYSTEM_ID, 98000002, self::AZBEL_TYPE_ID));

        self::assertSame(self::STRUCTURE_NAME, $existing->getName());
        self::assertSame(98000002, $existing->getOwnerCorporationId());
    }

    public function testRememberRefusesAStructureThatDidNotAnswer(): void
    {
        $this->expectException(\LogicException::class);

        $this->resolver()->remember(self::STRUCTURE_ID, StructureResolution::unresolved(StructureResolutionStatus::NoAccess));
    }

    public function testFetchReadsNumericStringsOfTheEsiAsIntegers(): void
    {
        $this->esiClient->method('get')->willReturn([
            'name' => self::STRUCTURE_NAME,
            'solar_system_id' => (string) self::SOLAR_SYSTEM_ID,
            'owner_id' => (string) self::OWNER_CORPORATION_ID,
            'type_id' => (string) self::AZBEL_TYPE_ID,
        ]);

        $structure = $this->resolver()->fetch(self::STRUCTURE_ID, $this->token);

        self::assertSame(self::SOLAR_SYSTEM_ID, $structure->solarSystemId);
        self::assertSame(self::OWNER_CORPORATION_ID, $structure->ownerCorporationId);
        self::assertSame(self::AZBEL_TYPE_ID, $structure->typeId);
    }

    public function testARefusalOfTheEsiIsTracedWithItsVerdict(): void
    {
        $this->esiClient->method('get')->willThrowException(EsiApiException::forbidden('Forbidden', self::STRUCTURE_ENDPOINT));
        $logger = new RecordingLogger();

        $this->resolver($logger)->fetch(self::STRUCTURE_ID, $this->token);

        self::assertSame([['debug', 'Structure not resolved', ['structureId' => self::STRUCTURE_ID, 'status' => StructureResolutionStatus::NoAccess->value, 'error' => 'Forbidden']]], $logger->records);
    }

    public function testATransportFailureIsTracedAsUnavailable(): void
    {
        $this->esiClient->method('get')->willThrowException(new \RuntimeException('connection reset'));
        $logger = new RecordingLogger();

        $this->resolver($logger)->fetch(self::STRUCTURE_ID, $this->token);

        self::assertSame([['debug', 'Structure not resolved', ['structureId' => self::STRUCTURE_ID, 'status' => StructureResolutionStatus::Unavailable->value, 'error' => 'connection reset']]], $logger->records);
    }

    public function testAStructureThatCannotBeResolvedIsReportedAsAWarning(): void
    {
        $logger = new RecordingLogger();

        $this->resolver($logger)->resolve(self::STRUCTURE_ID, null);

        self::assertSame([['warning', 'Could not resolve structure', ['structureId' => self::STRUCTURE_ID]]], $logger->records);
    }

    public function testAFailedRetryMarksTheExistingPlaceholderRowWithoutCreatingAnother(): void
    {
        $this->esiClient->method('get')->willThrowException(EsiApiException::forbidden('Forbidden', self::STRUCTURE_ENDPOINT));
        $unresolved = $this->row('Structure #' . self::STRUCTURE_ID)->setLastResolutionAttemptAt(new \DateTimeImmutable('-7 hours'));
        $this->repository->method('findByStructureId')->willReturn($unresolved);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('persist');
        $before = new \DateTimeImmutable();

        (new StructureResolver($this->esiClient, $this->repository, $entityManager, new NullLogger()))->resolve(self::STRUCTURE_ID, $this->token);

        self::assertGreaterThanOrEqual($before, $unresolved->getLastResolutionAttemptAt());
    }

    public function testAStoredBlankNameIsServedAsUnnamed(): void
    {
        $this->repository->method('findByStructureId')->willReturn($this->row('  '));

        $structure = $this->resolver()->resolve(self::STRUCTURE_ID, $this->token);

        self::assertSame(StructureResolutionStatus::Unnamed, $structure->status);
        self::assertNull($structure->name);
    }

    public function testResetForgetsWhatWasServedFromMemory(): void
    {
        $repository = $this->createMock(CachedStructureRepository::class);
        $repository->expects(self::exactly(2))->method('findByStructureId')->willReturn($this->row(self::STRUCTURE_NAME));
        $resolver = new StructureResolver($this->esiClient, $repository, $this->entityManager, new NullLogger());

        $resolver->resolve(self::STRUCTURE_ID, $this->token);
        $resolver->reset();
        $resolver->resolve(self::STRUCTURE_ID, $this->token);
    }

    public function testAnsweredStructureCannotBeBuiltAsUnresolved(): void
    {
        $this->expectException(\LogicException::class);

        StructureResolution::unresolved(StructureResolutionStatus::Resolved);
    }

    private function resolver(LoggerInterface $logger = new NullLogger()): StructureResolver
    {
        return new StructureResolver($this->esiClient, $this->repository, $this->entityManager, $logger);
    }

    /** @return array<string, mixed> */
    private function answer(): array
    {
        return [
            'name' => self::STRUCTURE_NAME,
            'solar_system_id' => self::SOLAR_SYSTEM_ID,
            'owner_id' => self::OWNER_CORPORATION_ID,
            'type_id' => self::AZBEL_TYPE_ID,
        ];
    }

    private function row(string $name): CachedStructure
    {
        return (new CachedStructure())
            ->setStructureId(self::STRUCTURE_ID)
            ->setName($name)
            ->setSolarSystemId(self::SOLAR_SYSTEM_ID)
            ->setOwnerCorporationId(self::OWNER_CORPORATION_ID)
            ->setTypeId(self::AZBEL_TYPE_ID);
    }
}
