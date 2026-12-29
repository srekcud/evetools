<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Planetary;

use ApiPlatform\Metadata\Get;
use App\Entity\Character;
use App\Entity\User;
use App\Repository\AssetBrowseRepository;
use App\Repository\CachedAssetRepository;
use App\Repository\CachedCharacterBuyOrderRepository;
use App\Repository\PlanetaryColonyRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Stock\PersonalStockReader;
use App\Service\Planetary\PlanetaryInputNeedsCalculator;
use App\Service\Planetary\Stock\PlanetaryStockCalculator;
use App\Service\Planetary\Stock\PlanetaryStockReader;
use App\State\Provider\Planetary\PlanetaryStockProvider;
use App\Tests\Unit\Support\StubsPersonalStockReader;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Uuid;

#[CoversClass(PlanetaryStockProvider::class)]
#[CoversClass(PersonalStockReader::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-2009')]
final class PlanetaryStockProviderAssetsReadStateTest extends TestCase
{
    use StubsPersonalStockReader;

    private const int STALE_AFTER_HOURS = 48;
    private const int STALE_HOURS = 49;
    private const int FRESH_HOURS = 47;
    private const string CHARACTER_UUID = '0193a000-0000-7000-8000-000000002009';
    private const int COVERAGE_WEEKS = User::DEFAULT_PLANETARY_COVERAGE_WEEKS;
    private const int DEFAULT_HUB_STRUCTURE_ID = 1_049_588_174_021;
    private const string DEFAULT_HUB_STRUCTURE_NAME = 'C-J6MT - 1st Taj Mahgoon (Keepstar)';

    private Security $security;
    private PlanetaryStockProvider $provider;

    protected function setUp(): void
    {
        $colonyRepository = $this->createStub(PlanetaryColonyRepository::class);
        $colonyRepository->method('findByUser')->willReturn([]);
        $inputNeedsCalculator = $this->createStub(PlanetaryInputNeedsCalculator::class);
        $inputNeedsCalculator->method('calculate')->willReturn(['weekly' => [], 'complete' => true]);
        $invTypeRepository = $this->createStub(InvTypeRepository::class);
        $invTypeRepository->method('findByTypeIds')->willReturn([]);
        $buyOrderRepository = $this->createStub(CachedCharacterBuyOrderRepository::class);
        $buyOrderRepository->method('findByCharactersAndTypes')->willReturn([]);
        $personalStockReader = $this->personalStockReaderOn($this->createStub(CachedAssetRepository::class));
        $this->security = $this->createStub(Security::class);

        $this->provider = new PlanetaryStockProvider(
            new AuthenticatedUser($this->security),
            new PlanetaryStockReader(
                $colonyRepository,
                $inputNeedsCalculator,
                $invTypeRepository,
                $this->createStub(AssetBrowseRepository::class),
                $personalStockReader,
                $buyOrderRepository,
                new PlanetaryStockCalculator(),
            ),
            $personalStockReader,
            self::DEFAULT_HUB_STRUCTURE_ID,
            self::DEFAULT_HUB_STRUCTURE_NAME,
        );
    }

    public function testExposesTheNeverSyncedAssetsReadStateOfAPilotWhoseAssetsWereNeverRead(): void
    {
        $this->security->method('getUser')->willReturn(self::pilotSyncedHoursAgo(null));

        $resource = $this->provider->provide(new Get());

        self::assertSame('never_synced', $resource->assetsReadState);
    }

    public function testExposesTheStaleAssetsReadStateWhenTheLastSyncIsOlderThanTheThreshold(): void
    {
        $this->security->method('getUser')->willReturn(self::pilotSyncedHoursAgo(self::STALE_HOURS));

        $resource = $this->provider->provide(new Get());

        self::assertSame('stale', $resource->assetsReadState);
    }

    public function testExposesTheOkAssetsReadStateWhenTheLastSyncIsWithinTheThreshold(): void
    {
        $this->security->method('getUser')->willReturn(self::pilotSyncedHoursAgo(self::FRESH_HOURS));

        $resource = $this->provider->provide(new Get());

        self::assertSame('ok', $resource->assetsReadState);
    }

    public function testExposesTheStaleThresholdInHoursNextToTheReadState(): void
    {
        $this->security->method('getUser')->willReturn(self::pilotSyncedHoursAgo(self::STALE_HOURS));

        $resource = $this->provider->provide(new Get());

        self::assertSame(self::STALE_AFTER_HOURS, $resource->assetsStaleAfterHours);
    }

    public function testTheReadStateDoesNotChangeTheCoverageFigures(): void
    {
        $this->security->method('getUser')->willReturn(self::pilotSyncedHoursAgo(self::STALE_HOURS));

        $resource = $this->provider->provide(new Get());

        self::assertSame([], $resource->rows);
        self::assertSame(self::COVERAGE_WEEKS, $resource->coverageWeeks);
        self::assertSame(self::DEFAULT_HUB_STRUCTURE_ID, $resource->hubStructureId);
    }

    private static function pilotSyncedHoursAgo(?int $hours): User
    {
        $character = (new Character())->setEveCharacterId(2_132_400_001)->setName('Perso A');
        (new \ReflectionProperty(Character::class, 'id'))->setValue($character, Uuid::fromString(self::CHARACTER_UUID));
        if (null !== $hours) {
            $character->setLastSyncAt(new \DateTimeImmutable('-'.$hours.' hours'));
        }

        $pilot = new User();
        $pilot->addCharacter($character);

        return $pilot;
    }
}
