<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Haul;

use ApiPlatform\Metadata\Get;
use App\Dto\Transfer\TransferEndpoint;
use App\Dto\Transfer\TransferLine;
use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectDeclaredBlueprintCopy;
use App\Entity\IndustryProjectProduct;
use App\Entity\IndustryProjectStationTransfer;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\User;
use App\Enum\StructureAccessStatus;
use App\Enum\TransferCarrierKind;
use App\Industry\Application\CourierHub;
use App\Industry\Application\FavoriteSystems;
use App\Industry\Application\InventionRecipe;
use App\Industry\Application\ItemVolumes;
use App\Industry\Application\PlannedProduction;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Decryptor;
use App\Industry\Domain\Job;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\Plan;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use App\Repository\CachedStructureRepository;
use App\Repository\CharacterRepository;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Repository\IndustryProjectStationTransferRepository;
use App\Repository\IndustryStructureConfigRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\Sde\StaStationRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ContainerStockState;
use App\Service\Industry\Project\Courier\PurchaseOriginResolver;
use App\Service\Industry\Project\Haul\HaulLegs;
use App\Service\Industry\Project\Haul\HaulLegsBuilder;
use App\Service\Industry\Project\Haul\HaulPlace;
use App\Service\Industry\Project\Haul\HaulReadings;
use App\Service\Industry\Project\Haul\ProjectHaulLegs;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectJobMaterialNeedsLoader;
use App\Service\Industry\Project\ProjectLineFulfillments;
use App\Service\Industry\Project\ProjectStationQuantities;
use App\Service\Industry\Project\PurchasesToDeliverBuilder;
use App\Service\Industry\Project\StationQuantity;
use App\Service\Industry\Project\StationQuantityCalculator;
use App\Service\Industry\Project\StructureAccess\CharacterStructureAccess;
use App\Service\Industry\Project\StructureAccess\CharacterStructureProofs;
use App\Service\Industry\Project\Transfer\ProjectStationTransfers;
use App\Service\Industry\Project\Transfer\StationTransferDeclarer;
use App\Service\Industry\Project\Transfer\StationTransferRequest;
use App\Service\Industry\Project\Transfer\TransferLegStateCalculator;
use App\Service\Memory\ReadScopeMemory;
use App\State\Provider\Industry\Project\ProjectAccessChecker;
use App\State\Provider\Industry\Project\ProjectStationTransferResourceMapper;
use App\State\Provider\Industry\Project\ProjectStationTransfersProvider;
use App\Tests\Unit\Industry\Application\Double\InMemoryItemVolumes;
use App\Tests\Unit\Service\Industry\Project\BuildsChainBomLines;
use App\Tests\Unit\Service\Industry\Project\BuildsProjectContainerAssetCache;
use App\Tests\Unit\Service\Industry\Project\BuildsStationQuantityCalculator;
use App\Tests\Unit\Support\StubsPersonalStockReader;
use Doctrine\ORM\EntityManagerInterface;
use App\Tests\Unit\Service\Industry\Project\BuildsLaunchedJobNeeds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Uuid;

#[CoversClass(StationQuantityCalculator::class)]
#[Group('issue-1713')]
final class UnlocatedContainerHaulLegsTest extends TestCase
{
    use BuildsLaunchedJobNeeds;
    use BuildsProjectContainerAssetCache;
    use BuildsChainBomLines;
    use BuildsStationQuantityCalculator;
    use StubsPersonalStockReader;

    private const int SOLAR_SYSTEM_ID = 30_000_001;
    private const int ISHTAR_BLUEPRINT_TYPE_ID = 1_721_611;
    private const int DECRYPTOR_TYPE_ID = 1_721_631;
    private const int DEFAULT_RELIC_TYPE_ID = 1_721_641;
    private const int CHOSEN_RELIC_TYPE_ID = 1_721_642;

    public function testStockAtAnotherStationOfTheUnlocatedContainerIsOutAndTheNeedOfTheJobStationIsToBring(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);

        $entries = $this->quantitiesOf($this->readings->byStation($this->projectWithUnlocatedStockP()));

        self::assertSame(
            [
                [self::STATION_A, 100, 0, 0, 30, 0, 70, 0, null],
                [self::STATION_B, 0, 0, 0, 0, 50, 0, 0, null],
            ],
            $this->rowsOfType($entries, self::TRITANIUM),
        );
    }

    public function testStationWithAnUnresolvedAssetIsReportedUnreadableByTheQuantitiesOfTheStationsWithoutReading(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $unresolved = $this->cacheContainer(self::STOCK_P, 1_129_399_999_999);
        $this->cacheItem(self::PYERITE, 50, $unresolved, 'Pyerite');

        $entries = $this->quantitiesOf($this->readings->byStation($this->projectWithUnlocatedStockP()), true);

        self::assertSame([[self::STATION_A, 100, 0, 0, 30, 0, 70, 0, null]], $this->rowsOfType($entries, self::TRITANIUM));
        self::assertSame([[self::STATION_C, 40, 0, 0, null, null, null, 0, 'container_location_unknown']], $this->rowsOfType($entries, self::ZYDRINE));
    }

    public function testStationWithoutAssetOfTheUnlocatedContainerReceivesItsWholeNeedFromTheStationHoldingTheStock(): void
    {
        $this->cacheStockP(self::STATION_A, [self::REACTION_PRODUCT => 40]);

        $entries = $this->quantitiesOf($this->readings->byStation($this->projectWithUnlocatedStockP()), false, true);

        self::assertSame(
            [
                [self::STATION_A, 0, 0, 0, 0, 40, 0, 0, null],
                [self::STATION_C, 40, 0, 0, 0, 0, 40, 0, null],
            ],
            $this->rowsOfType($entries, self::REACTION_PRODUCT),
        );
        self::assertSame([['100>300', [[self::REACTION_PRODUCT, 40, 'ready', 'project']]]], $this->legsSummaryOf($this->haulLegsOfQuantities($entries)));
    }

    public function testHaulLegsTakeTheStockOfAStationOutsideThePlanToTheStationThatNeedsIt(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);
        $entries = $this->quantitiesOf($this->readings->byStation($this->projectWithUnlocatedStockP()));
        $legs = $this->haulLegsOfQuantities($entries);

        self::assertSame([['200>100', [[self::TRITANIUM, 50, 'ready', 'project']]]], $this->legsSummaryOf($legs));
        self::assertSame([], $legs->unreadable);
    }

    public function testStationQuantitiesReadTheUnlocatedContainerByStation(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);
        $project = $this->projectWithJobAtStationA();

        $entries = $this->wiredStationQuantities()->of($project);

        self::assertSame(
            [
                [self::STATION_A, 100, 0, 0, 30, 0, 70, 0, null],
                [self::STATION_B, 0, 0, 0, 0, 50, 0, 0, null],
            ],
            $this->rowsOfType($entries, self::TRITANIUM),
        );
    }

    #[Group('issue-1721')]
    public function testStationQuantitiesPassTheDecryptorTheChosenRelicAndTheDeclaredT2BlueprintCopiesOfTheProject(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $project = $this->projectWithJobAtStationA();
        $project->addBomItem($this->materialLine(self::DECRYPTOR_TYPE_ID, 'Attainment Decryptor', 3, 0));
        $project->addBomItem($this->materialLine(self::CHOSEN_RELIC_TYPE_ID, 'Malfunctioning Hull Section', 3, 0));
        $project->addBomItem(
            $this->jobLine(self::ISHTAR_TYPE_ID, 'Ishtar', 'blueprint', null, 3, 'invention', 0, 0)
                ->setPlannedStructureId($this->planStructureA->getId()->toRfc4122()),
        );
        $project->addItem(
            (new IndustryProjectProduct())
                ->setTypeId(self::ISHTAR_TYPE_ID)
                ->setTypeName('Ishtar')
                ->setRuns(4)
                ->setInventionDecryptorTypeId(self::DECRYPTOR_TYPE_ID)
                ->setInventionSourceTypeId(self::CHOSEN_RELIC_TYPE_ID),
        );
        $project->replaceDeclaredBlueprintCopies([new IndustryProjectDeclaredBlueprintCopy(self::ISHTAR_TYPE_ID, 1)]);
        $calculator = $this->stationQuantityCalculator(
            relicsByT2Product: [self::ISHTAR_TYPE_ID => [
                new InventionRecipe(self::DEFAULT_RELIC_TYPE_ID, null, 0.34, new Runs(5), [new RecipeMaterial(self::DEFAULT_RELIC_TYPE_ID, new Quantity(1))]),
                new InventionRecipe(self::CHOSEN_RELIC_TYPE_ID, null, 0.26, new Runs(1), [new RecipeMaterial(self::CHOSEN_RELIC_TYPE_ID, new Quantity(1))]),
            ]],
            decryptors: [new Decryptor(self::DECRYPTOR_TYPE_ID, new Multiplier(1.8), 2, -1, 4)],
            blueprintTypeIdByProductTypeId: [self::ISHTAR_TYPE_ID => self::ISHTAR_BLUEPRINT_TYPE_ID],
            typeNameByTypeId: [self::ISHTAR_BLUEPRINT_TYPE_ID => 'Ishtar Blueprint'],
        );

        $entries = $this->wiredStationQuantities($calculator)->of($project);

        self::assertSame([[self::STATION_A, 3, 0, 0, 0, 0, 3, 0, null]], $this->rowsOfType($entries, self::DECRYPTOR_TYPE_ID));
        self::assertSame([[self::STATION_A, 3, 0, 0, 0, 0, 3, 0, null]], $this->rowsOfType($entries, self::CHOSEN_RELIC_TYPE_ID));
        self::assertSame([[self::STATION_A, 1, 0, 0, 0, 0, 1, 0, null]], $this->rowsOfType($entries, self::ISHTAR_BLUEPRINT_TYPE_ID));
    }

    public function testHaulLegsOfAProjectWithAnUnlocatedContainerTakeTheStockOfStationBToStationA(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);
        $project = $this->projectWithJobAtStationA();
        $viewer = new User();
        $character = (new Character())->setEveCharacterId(self::VIEWER_CHARACTER_ID);
        (new \ReflectionProperty(Character::class, 'id'))->setValue($character, Uuid::v7());
        $viewer->addCharacter($character);

        $legs = $this->wiredHaulLegs()->of($project, $viewer);

        self::assertSame(
            [['200>100', [[self::TRITANIUM, 50, 'ready', 'project']]]],
            $this->legsSummaryOf($legs),
        );
        self::assertSame([], $legs->unreadable);
    }

    private function haulLegsOfQuantities(array $entries): HaulLegs
    {
        $places = [
            self::STATION_A => new HaulPlace(self::STATION_A, 'Structure A', 30_000_001, 'Alpha'),
            self::STATION_B => new HaulPlace(self::STATION_B, 'Structure B', 30_000_002, 'Beta'),
            self::STATION_C => new HaulPlace(self::STATION_C, 'Structure C', 30_000_003, 'Gamma'),
        ];
        $access = [];
        foreach (array_keys($places) as $locationId) {
            $access[self::VIEWER_CHARACTER_ID][$locationId] = StructureAccessStatus::Granted;
        }

        return (new HaulLegsBuilder())->build(new HaulReadings(
            $entries,
            [],
            [],
            [],
            null,
            null,
            [],
            $places,
            $access,
            [self::VIEWER_CHARACTER_ID],
            [self::TRITANIUM => 0.01, self::REACTION_PRODUCT => 0.5],
            [self::STATION_A, self::STATION_C],
        ));
    }

    private function legsSummaryOf(HaulLegs $legs): array
    {
        return array_map(
            static fn ($leg): array => [$leg->key, array_map(static fn ($line): array => [$line->typeId, $line->quantity, $line->state->value, $line->source->value], $leg->lines)],
            $legs->legs,
        );
    }

    private function projectWithJobAtStationA(): IndustryProject
    {
        $project = $this->projectWithUnlocatedStockP();
        $job = $this->jobLine(self::ISHTAR_TYPE_ID, 'Ishtar', 'final', null, 4)
            ->setPlannedStructureId($this->planStructureA->getId()->toRfc4122())
            ->setMeLevel(0)
            ->setTeLevel(0);
        $project->addBomItem($this->materialLine(self::TRITANIUM, 'Tritanium', 100, 0));
        $project->addBomItem($job);

        return $project;
    }

    private function wiredStationQuantities(?StationQuantityCalculator $calculator = null): ProjectStationQuantities
    {
        $planStructures = [$this->planStructureA, $this->planStructureC];
        $structureRepository = $this->createStub(IndustryStructureConfigRepository::class);
        $structureRepository->method('findByUser')->willReturn($planStructures);
        $plannedIds = [$this->planStructureA->getId()->toRfc4122()];
        $containerStations = $this->stationsOf($planStructures, $plannedIds);

        $projectService = $this->createStub(IndustryProjectService::class);
        $projectService->method('planOf')->willReturn(new PlannedProduction(new Plan([
            new Job(self::ISHTAR_TYPE_ID, ActivityKind::Manufacturing, new Runs(4), new MaterialEfficiency(0), new TimeEfficiency(0), [self::TRITANIUM => new Quantity(100)]),
        ], [], []), []));

        $transferRepository = $this->createStub(IndustryProjectStationTransferRepository::class);
        $transferRepository->method('findByProject')->willReturn([]);

        return new ProjectStationQuantities(
            new ProjectJobMaterialNeedsLoader($projectService, new ReadScopeMemory(), $this->launchedJobNeeds()),
            $this->readingsOver($containerStations),
            $containerStations,
            $structureRepository,
            $calculator ?? $this->stationQuantityCalculator(),
            new ProjectStationTransfers($transferRepository, new TransferLegStateCalculator(), $this->createStub(ItemVolumes::class)),
            new ReadScopeMemory(),
        );
    }

    private function wiredHaulLegs(): ProjectHaulLegs
    {
        $planStructures = [$this->planStructureA, $this->planStructureC];
        $structureRepository = $this->createStub(IndustryStructureConfigRepository::class);
        $structureRepository->method('findByUser')->willReturn($planStructures);
        $structureRepository->method('findByLocationId')->willReturn(null);
        $containerStations = $this->stationsOf($planStructures, [$this->planStructureA->getId()->toRfc4122()]);

        $transferRepository = $this->createStub(IndustryProjectStationTransferRepository::class);
        $transferRepository->method('findByProject')->willReturn([]);
        $containerFulfillment = $this->createStub(ProjectContainerFulfillment::class);
        $containerFulfillment->method('of')->willReturn(new ProjectLineFulfillments(ContainerStockState::Known, []));
        $solarSystemRepository = $this->createStub(MapSolarSystemRepository::class);
        $solarSystemRepository->method('findBySolarSystemId')->willReturnCallback(
            static fn (int $solarSystemId): MapSolarSystem => (new MapSolarSystem())->setSolarSystemId($solarSystemId)->setSolarSystemName('System '.$solarSystemId),
        );
        $originResolver = new PurchaseOriginResolver($this->createStub(StaStationRepository::class), $this->createStub(CachedStructureRepository::class), $structureRepository);
        $structureAccess = $this->createStub(CharacterStructureAccess::class);
        $structureAccess->method('proofsOf')->willReturn(new CharacterStructureProofs([], []));
        $volumes = new InMemoryItemVolumes([self::TRITANIUM => 0.01]);

        return new ProjectHaulLegs(
            $this->wiredStationQuantities(),
            new PurchasesToDeliverBuilder($containerFulfillment, $originResolver, $solarSystemRepository),
            new ProjectStationTransfers($transferRepository, new TransferLegStateCalculator(), $volumes),
            $this->readingsOver($containerStations),
            $containerStations,
            $this->personalStockReaderOn($this->assetRepository),
            $this->assetRepository,
            $structureAccess,
            $volumes,
            $originResolver,
            $solarSystemRepository,
            $structureRepository,
            new HaulLegsBuilder(),
        );
    }

    private function quantitiesOf(array $readings, bool $withZydrineAtStationC = false, bool $reactionProductAtStationC = false): array
    {
        $structureByStation = [
            $this->planStructureA->getId()->toRfc4122() => self::STATION_A,
            $this->planStructureC->getId()->toRfc4122() => self::STATION_C,
        ];
        $stationNames = [self::STATION_A => 'Structure A', self::STATION_C => 'Structure C'];
        $materialLine = $this->materialLine(self::TRITANIUM, 'Tritanium', 100, 0);
        $jobAtA = $this->jobLine(self::ISHTAR_TYPE_ID, 'Ishtar', 'final', null, 10)
            ->setPlannedStructureId($this->planStructureA->getId()->toRfc4122());
        $lines = [$materialLine, $jobAtA];
        $needs = [self::lineId($jobAtA) => [self::TRITANIUM => 100]];
        if ($withZydrineAtStationC) {
            $jobAtC = $this->jobLine(self::COMPONENT_TYPE_ID, 'Composant', 'component', self::ISHTAR_TYPE_ID, 8)
                ->setPlannedStructureId($this->planStructureC->getId()->toRfc4122());
            $lines[] = $this->materialLine(self::ZYDRINE, 'Zydrine', 40, 0);
            $lines[] = $jobAtC;
            $needs[self::lineId($jobAtC)] = [self::ZYDRINE => 40];
        }
        if ($reactionProductAtStationC) {
            $jobAtC = $this->jobLine(self::COMPONENT_TYPE_ID, 'Composant', 'component', self::ISHTAR_TYPE_ID, 8)
                ->setPlannedStructureId($this->planStructureC->getId()->toRfc4122());
            $lines = [$this->materialLine(self::REACTION_PRODUCT, 'Reaction product', 40, 0), $jobAtC];
            $needs = [self::lineId($jobAtC) => [self::REACTION_PRODUCT => 40]];
        }

        return $this->stationQuantityCalculator()->compute($lines, $needs, $readings, $structureByStation, $stationNames, [], [], [], []);
    }

    private function rowsOfType(array $entries, int $typeId): array
    {
        foreach ($entries as $entry) {
            if ($entry->typeId === $typeId) {
                $rows = array_map(
                    static fn (StationQuantity $station): array => [$station->locationId, $station->needed, $station->consumed, $station->inProduction, $station->onSite, $station->out, $station->toBring, $station->inTransit, $station->unknownReason],
                    $entry->stations ?? [],
                );
                usort($rows, static fn (array $left, array $right): int => $left[0] <=> $right[0]);

                return $rows;
            }
        }

        self::fail(\sprintf('No entry for type %d.', $typeId));
    }

    public function testTransferDeclaredFromStationBToStationAFindsTheBaselinesOfBothStationsOfTheUnlocatedContainer(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);
        $project = $this->projectWithUnlocatedStockP();
        $project->addBomItem($this->materialLine(self::TRITANIUM, 'Tritanium', 100, 0));
        $projectService = $this->createStub(IndustryProjectService::class);
        $projectService->method('favoriteSystemsOf')->willReturn(new FavoriteSystems(null, null, new CourierHub(self::SOLAR_SYSTEM_ID, 800.0, 400.0)));
        $solarSystemRepository = $this->createStub(MapSolarSystemRepository::class);
        $solarSystemRepository->method('findBySolarSystemId')->willReturn((new MapSolarSystem())->setSolarSystemId(self::SOLAR_SYSTEM_ID)->setSolarSystemName('Alpha'));
        $declarer = new StationTransferDeclarer(
            $projectService,
            $solarSystemRepository,
            $this->createStub(CharacterRepository::class),
            $this->readingsOver($this->stationsOf([$this->planStructureA, $this->planStructureC], [$this->planStructureA->getId()->toRfc4122()])),
            $this->createStub(EntityManagerInterface::class),
        );

        $legs = $declarer->declare(
            $project,
            new User(),
            new StationTransferRequest(
                new TransferEndpoint(self::SOLAR_SYSTEM_ID, self::STATION_B),
                new TransferEndpoint(self::SOLAR_SYSTEM_ID, self::STATION_A),
                [['typeId' => self::TRITANIUM, 'quantity' => 50]],
                null,
                null,
            ),
            new \DateTimeImmutable('2026-12-25 10:00:00'),
        );

        self::assertCount(1, $legs);
        self::assertEquals([new TransferLine(self::TRITANIUM, 50, 50, 30)], $legs[0]->getLines());
    }

    public function testTransferFromStationBToStationAReadsArrivedOnTheStationShareOfTheUnlocatedContainer(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 80]);
        $project = $this->projectWithUnlocatedStockP();
        $project->addBomItem($this->materialLine(self::TRITANIUM, 'Tritanium', 100, 0));
        $owner = $project->getOwner();
        $transfer = new IndustryProjectStationTransfer(
            $project,
            $owner,
            Uuid::v7(),
            0,
            TransferCarrierKind::Pilot,
            new TransferEndpoint(self::SOLAR_SYSTEM_ID, self::STATION_B),
            new TransferEndpoint(self::SOLAR_SYSTEM_ID, self::STATION_A),
            [new TransferLine(self::TRITANIUM, 50, 50, 30)],
            new \DateTimeImmutable('2026-12-25 10:00:00'),
        );
        $transferRepository = $this->createStub(IndustryProjectStationTransferRepository::class);
        $transferRepository->method('findByProject')->willReturn([$transfer]);
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($owner);
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('find')->willReturn($project);
        $solarSystemRepository = $this->createStub(MapSolarSystemRepository::class);
        $solarSystemRepository->method('findBySolarSystemId')->willReturn((new MapSolarSystem())->setSolarSystemId(self::SOLAR_SYSTEM_ID)->setSolarSystemName('Alpha'));
        $containerStations = $this->stationsOf([$this->planStructureA, $this->planStructureC], [$this->planStructureA->getId()->toRfc4122()]);
        $provider = new ProjectStationTransfersProvider(
            new AuthenticatedUser($security),
            $projectRepository,
            new ProjectAccessChecker($this->createStub(IndustryProjectParticipantRepository::class)),
            $this->readingsOver($containerStations),
            new ProjectStationTransfers($transferRepository, new TransferLegStateCalculator(), new InMemoryItemVolumes([self::TRITANIUM => 0.01])),
            new ProjectStationTransferResourceMapper($solarSystemRepository, $containerStations));

        $resources = $provider->provide(new Get(), ['projectId' => Uuid::v7()->toRfc4122()]);

        self::assertCount(1, $resources);
        self::assertSame('arrived', $resources[0]->state);
        self::assertSame(
            [[self::TRITANIUM, 50, 50, 50, 0, 'declared', 'assets']],
            array_map(
                static fn (array $line): array => [$line['typeId'], $line['quantity'], $line['departed'], $line['arrived'], $line['inTransit'], $line['departureSource'], $line['arrivalSource']],
                $resources[0]->lines,
            ),
        );
    }
}
