<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry;

use ApiPlatform\Metadata\Get;
use App\Entity\Character;
use App\Entity\IndustryStockpileTarget;
use App\Entity\User;
use App\Industry\Application\FacilityNames;
use App\Repository\CachedAssetRepository;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\CharacterRepository;
use App\Repository\IndustryProjectJobMatchRepository;
use App\Repository\IndustryStockpileTargetRepository;
use App\Scheduler\SyncScheduler;
use App\Service\Account\AuthenticatedUser;
use App\Service\Help\ScheduledSyncReader;
use App\Service\Industry\Project\OpenProjectStepsToLaunch;
use App\Service\Industry\SlotTrackerService;
use App\Service\TypeNameResolver;
use App\State\Provider\Industry\SlotTrackerProvider;
use App\Tests\Unit\Support\StubsPersonalStockReader;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(SlotTrackerProvider::class)]
#[CoversClass(SlotTrackerService::class)]
#[AllowMockObjectsWithoutExpectations]
final class SlotTrackerProviderAssetsReadStateTest extends TestCase
{
    use StubsPersonalStockReader;

    private const int STALE_AFTER_HOURS = 48;
    private const int STALE_HOURS = 49;
    private const int FRESH_HOURS = 47;
    private const int TRITANIUM_TYPE_ID = 34;
    private const int TRITANIUM_TARGET = 1000;

    private Security $security;
    private SlotTrackerProvider $provider;
    private array $targets = [];

    protected function setUp(): void
    {
        $this->targets = [(new IndustryStockpileTarget())
            ->setTypeId(self::TRITANIUM_TYPE_ID)
            ->setTypeName('Tritanium')
            ->setTargetQuantity(self::TRITANIUM_TARGET)
            ->setStage('raw_material')];
        $characterRepository = $this->createStub(CharacterRepository::class);
        $characterRepository->method('findByUser')->willReturn([]);
        $jobRepository = $this->createStub(CachedIndustryJobRepository::class);
        $jobRepository->method('findActiveJobsByCharacter')->willReturn([]);
        $typeNameResolver = $this->createStub(TypeNameResolver::class);
        $typeNameResolver->method('findNames')->willReturn([]);
        $targetRepository = $this->createStub(IndustryStockpileTargetRepository::class);
        $targetRepository->method('findByUser')->willReturnCallback(fn (): array => $this->targets);
        $assetRepository = $this->createStub(CachedAssetRepository::class);
        $assetRepository->method('getQuantitiesByUserWithLocations')->willReturn([]);
        $assetRepository->method('getAggregatedQuantitiesByUser')->willReturn([]);
        $openProjectSteps = $this->createStub(OpenProjectStepsToLaunch::class);
        $openProjectSteps->method('firstStepsOf')->willReturn([]);
        $this->security = $this->createStub(Security::class);

        $this->provider = new SlotTrackerProvider(new AuthenticatedUser($this->security), new SlotTrackerService(
            $characterRepository,
            $jobRepository,
            $this->createStub(CachedCharacterSkillRepository::class),
            $this->createStub(FacilityNames::class),
            $typeNameResolver,
            $targetRepository,
            $this->personalStockReaderOn($assetRepository),
            $this->createStub(IndustryProjectJobMatchRepository::class),
            $openProjectSteps,
        ), new ScheduledSyncReader([new SyncScheduler(new ArrayAdapter(), new LockFactory(new InMemoryStore()))]));
    }

    #[Group('issue-2008')]
    public function testExposesTheNeverSyncedAssetsReadStateOfAPilotWhoseAssetsWereNeverRead(): void
    {
        $this->security->method('getUser')->willReturn(new User());

        $resource = $this->provider->provide(new Get());

        self::assertSame('never_synced', $resource->assetsReadState);
    }

    #[Group('issue-2008')]
    public function testExposesTheStaleAssetsReadStateWhenTheLastSyncIsOlderThanTheThreshold(): void
    {
        $this->security->method('getUser')->willReturn(self::pilotSyncedHoursAgo(self::STALE_HOURS));

        $resource = $this->provider->provide(new Get());

        self::assertSame('stale', $resource->assetsReadState);
    }

    #[Group('issue-2008')]
    public function testExposesTheOkAssetsReadStateWhenTheLastSyncIsWithinTheThreshold(): void
    {
        $this->security->method('getUser')->willReturn(self::pilotSyncedHoursAgo(self::FRESH_HOURS));

        $resource = $this->provider->provide(new Get());

        self::assertSame('ok', $resource->assetsReadState);
    }

    #[Group('issue-2008')]
    public function testExposesTheStaleThresholdInHoursNextToTheReadState(): void
    {
        $this->security->method('getUser')->willReturn(self::pilotSyncedHoursAgo(self::STALE_HOURS));

        $resource = $this->provider->provide(new Get());

        self::assertSame(self::STALE_AFTER_HOURS, $resource->assetsStaleAfterHours);
    }

    #[Group('issue-2008')]
    public function testExposesNoAssetsReadStateForAPilotWithoutTargetBecauseNoStockFigureIsRead(): void
    {
        $this->targets = [];
        $this->security->method('getUser')->willReturn(new User());

        $resource = $this->provider->provide(new Get());

        self::assertNull($resource->assetsReadState);
    }

    private static function pilotSyncedHoursAgo(int $hours): User
    {
        $pilot = new User();
        $pilot->addCharacter(
            (new Character())
                ->setEveCharacterId(2_132_400_001)
                ->setName('Perso A')
                ->setLastSyncAt(new \DateTimeImmutable('-'.$hours.' hours')),
        );

        return $pilot;
    }
}
