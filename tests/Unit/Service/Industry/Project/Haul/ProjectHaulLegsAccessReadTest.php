<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Haul;

use App\Entity\Character;
use App\Entity\CharacterStructureAccess;
use App\Entity\IndustryProject;
use App\Entity\IndustryStructureConfig;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Enum\StructureAccessSource;
use App\Enum\StructureAccessStatus;
use App\Repository\CachedAssetRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\CachedStructureRepository;
use App\Repository\CharacterStructureAccessRepository;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryProjectStationTransferRepository;
use App\Repository\IndustryStructureConfigRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\Sde\StaStationRepository;
use App\Service\Assets\VisibleCorporationAssetsFinder;
use App\Service\Industry\Project\ContainerStockState;
use App\Service\Industry\Project\Courier\PurchaseOriginResolver;
use App\Service\Industry\Project\Haul\HaulLegs;
use App\Service\Industry\Project\Haul\HaulLegsBuilder;
use App\Service\Industry\Project\Haul\ProjectHaulLegs;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectContainerReadings;
use App\Service\Industry\Project\ProjectContainerService;
use App\Service\Industry\Project\ProjectContainerStations;
use App\Service\Industry\Project\ProjectLineFulfillments;
use App\Service\Industry\Project\PurchasesToDeliverBuilder;
use App\Service\Industry\Project\StationQuantitiesSource;
use App\Service\Industry\Project\StationQuantity;
use App\Service\Industry\Project\StructureAccess\CharacterStructureAccessReader;
use App\Service\Industry\Project\Transfer\ProjectStationTransfers;
use App\Service\Industry\Project\Transfer\TransferLegStateCalculator;
use App\Service\Industry\Project\TypeStationQuantities;
use App\Tests\Unit\Industry\Application\Double\InMemoryItemVolumes;
use App\Tests\Unit\Support\StubsPersonalStockReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(ProjectHaulLegs::class)]
#[Group('issue-1569')]
final class ProjectHaulLegsAccessReadTest extends TestCase
{
    use StubsPersonalStockReader;

    private const int STRUCTURE_A = 1_035_000_000_001;
    private const int STRUCTURE_B = 1_035_000_000_002;
    private const int STRUCTURE_C = 1_035_000_000_003;
    private const int STRUCTURE_D = 1_035_000_000_004;
    private const int NPC_STATION = 60_003_760;
    private const int COMPONENT_X = 21_001;

    public function testAccessOfThreeCharactersToFourStructuresAndAStationIsReadInOneGoAndTheStationNeedsNoProof(): void
    {
        $first = $this->characterOf(2_112_000_001);
        $second = $this->characterOf(2_112_000_002);
        $third = $this->characterOf(2_112_000_003);
        $rows = [
            $this->grantedRow($first, self::STRUCTURE_A),
            $this->grantedRow($first, self::STRUCTURE_B),
            $this->grantedRow($second, self::STRUCTURE_A),
            $this->grantedRow($second, self::STRUCTURE_C),
            $this->grantedRow($third, self::STRUCTURE_A),
        ];
        $accessRepository = $this->createMock(CharacterStructureAccessRepository::class);
        $accessRepository->expects(self::once())->method('findByCharacters')->willReturn($rows);
        $accessRepository->expects(self::never())->method('findOneByCharacterAndStructure');
        $jobRepository = $this->createMock(CachedIndustryJobRepository::class);
        $jobRepository->expects(self::once())->method('latestEndDatesByCharacterAndStructure')->willReturn([
            $third->getId()->toRfc4122() => [self::STRUCTURE_D => new \DateTimeImmutable('2026-11-20T08:00:00+00:00')],
        ]);
        $jobRepository->expects(self::never())->method('latestEndDateAtStructure');

        $result = $this->haulLegsOf($this->viewerWith($first, $second, $third), $accessRepository, $jobRepository);

        self::assertSame(
            [
                '1035000000001>1035000000002' => ['granted', [2_112_000_001]],
                '1035000000001>1035000000003' => ['granted', [2_112_000_002]],
                '1035000000001>1035000000004' => ['granted', [2_112_000_003]],
                '1035000000001>60003760' => ['granted', [2_112_000_001, 2_112_000_002, 2_112_000_003]],
            ],
            $this->accessByLeg($result),
        );
    }

    public function testViewerWithoutCharacterReadsNoAccessProofAndHasNoLeg(): void
    {
        $accessRepository = $this->createMock(CharacterStructureAccessRepository::class);
        $accessRepository->expects(self::never())->method('findByCharacters');
        $accessRepository->expects(self::never())->method('findOneByCharacterAndStructure');
        $jobRepository = $this->createMock(CachedIndustryJobRepository::class);
        $jobRepository->expects(self::never())->method('latestEndDatesByCharacterAndStructure');
        $jobRepository->expects(self::never())->method('latestEndDateAtStructure');

        $result = $this->haulLegsOf($this->viewerWith(), $accessRepository, $jobRepository);

        self::assertSame([], $result->legs);
    }

    private function characterOf(int $eveCharacterId): Character
    {
        $character = (new Character())->setEveCharacterId($eveCharacterId);
        (new \ReflectionProperty(Character::class, 'id'))->setValue($character, Uuid::v7());

        return $character;
    }

    private function viewerWith(Character ...$characters): User
    {
        $viewer = new User();
        foreach ($characters as $character) {
            $viewer->addCharacter($character);
        }

        return $viewer;
    }

    private function grantedRow(Character $character, int $structureId): CharacterStructureAccess
    {
        return new CharacterStructureAccess($character, $structureId, StructureAccessStatus::Granted, StructureAccessSource::Esi, new \DateTimeImmutable('2026-11-20T08:00:00+00:00'));
    }

    private function accessByLeg(HaulLegs $result): array
    {
        $access = [];
        foreach ($result->legs as $leg) {
            $access[$leg->key] = [$leg->access->value, $leg->carrierCharacterIds];
        }
        ksort($access);

        return $access;
    }

    private function haulLegsOf(User $viewer, CharacterStructureAccessRepository $accessRepository, CachedIndustryJobRepository $jobRepository): HaulLegs
    {
        $project = (new IndustryProject())->setOwner($viewer)->setName('Ishtar')->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $structureA = (new IndustryStructureConfig())->setName('Azbel A')->setLocationId(self::STRUCTURE_A)->setSolarSystemId(30_000_001);

        $structureRepository = $this->createStub(IndustryStructureConfigRepository::class);
        $structureRepository->method('findByUser')->willReturn([$structureA]);
        $structureRepository->method('findByLocationId')->willReturn(null);

        $bomLineRepository = $this->createStub(IndustryProjectBomLineRepository::class);
        $bomLineRepository->method('findPlannedStructureIdsByProject')->willReturn([$structureA->getId()->toRfc4122()]);

        $assetRepository = $this->createStub(CachedAssetRepository::class);
        $assetRepository->method('hasPersonalAssetsOf')->willReturn(true);
        $assetRepository->method('getAggregatedQuantitiesByUser')->willReturn([]);
        $assetRepository->method('getQuantitiesByUserWithLocations')->willReturn([]);

        $stationQuantities = $this->createStub(StationQuantitiesSource::class);
        $stationQuantities->method('of')->willReturn([
            new TypeStationQuantities(self::COMPONENT_X, 'Composant X', [], [
                new StationQuantity(self::STRUCTURE_A, 'Azbel A', 0, 0, 200, 0, 0, 0, 0, null),
                new StationQuantity(self::STRUCTURE_B, 'Sotiyo B', 40, 0, 0, 0, 0, 40, 0, null),
                new StationQuantity(self::STRUCTURE_C, 'Raitaru C', 30, 0, 0, 0, 0, 30, 0, null),
                new StationQuantity(self::STRUCTURE_D, 'Tatara D', 20, 0, 0, 0, 0, 20, 0, null),
                new StationQuantity(self::NPC_STATION, 'Jita IV', 10, 0, 0, 0, 0, 10, 0, null),
            ], null),
        ]);

        $containerFulfillment = $this->createStub(ProjectContainerFulfillment::class);
        $containerFulfillment->method('of')->willReturn(new ProjectLineFulfillments(ContainerStockState::Known, []));

        $solarSystemRepository = $this->createStub(MapSolarSystemRepository::class);
        $originResolver = new PurchaseOriginResolver(
            $this->createStub(StaStationRepository::class),
            $this->createStub(CachedStructureRepository::class),
            $structureRepository,
        );
        $transferRepository = $this->createStub(IndustryProjectStationTransferRepository::class);
        $transferRepository->method('findByProject')->willReturn([]);

        $reader = new ProjectHaulLegs(
            $stationQuantities,
            new PurchasesToDeliverBuilder($containerFulfillment, $originResolver, $solarSystemRepository),
            new ProjectStationTransfers($transferRepository, new TransferLegStateCalculator(), new InMemoryItemVolumes([self::COMPONENT_X => 10.0])),
            new ProjectContainerReadings($this->createStub(ProjectContainerService::class), $this->createStub(VisibleCorporationAssetsFinder::class), $assetRepository, new ProjectContainerStations($structureRepository, $bomLineRepository)),
            new ProjectContainerStations($structureRepository, $bomLineRepository),
            $this->personalStockReaderOn($assetRepository),
            $assetRepository,
            new CharacterStructureAccessReader($accessRepository, $jobRepository),
            new InMemoryItemVolumes([self::COMPONENT_X => 10.0]),
            $originResolver,
            $solarSystemRepository,
            $structureRepository,
            new HaulLegsBuilder(),
        );

        return $reader->of($project, $viewer);
    }
}
