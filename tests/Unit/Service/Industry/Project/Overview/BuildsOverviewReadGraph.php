<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Overview;

use App\Industry\Application\PlannedCopyDurations;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryProjectSaleRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\Action\ReservationHeldByOther;
use App\Service\Industry\Project\ProjectChainBuilder;
use App\Service\Industry\Project\ProjectChainLoader;
use App\Tests\Unit\Industry\Application\Double\InMemoryCharacterSkillLevels;
use App\Tests\Unit\Industry\Application\Double\InMemoryResearchBaseTimes;
use App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures;
use App\Tests\Unit\Service\Industry\Project\InMemoryChainRecipeIngredients;
use App\Service\ESI\EsiClient;
use App\Service\Industry\Project\ProjectStockNetting;
use ApiPlatform\Metadata\GetCollection;
use App\ApiResource\Industry\Project\ProjectOverviewResource;
use App\Entity\CachedAsset;
use App\Entity\Character;
use App\Entity\CorpAssetVisibility;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectLineReservation;
use App\Entity\IndustryStructureConfig;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Enum\SourcingMarket;
use App\Enum\StructureAccessSource;
use App\Enum\StructureAccessStatus;
use App\Industry\Application\ItemVolumes;
use App\Industry\Application\PlannedProduction;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Job;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Plan;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use App\Repository\CachedAssetRepository;
use App\Repository\CorpAssetVisibilityRepository;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryProjectLineReservationRepository;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectStationTransferRepository;
use App\Repository\IndustryStructureConfigRepository;
use App\Service\Assets\VisibleCorporationAssetsFinder;
use App\Service\ESI\CharacterLocationReader;
use App\Service\Industry\Project\Action\CharacterPositions;
use App\Service\Industry\Project\Action\LaunchJobActions;
use App\Service\Industry\Project\Action\LocatedAction;
use App\Service\Industry\Project\Action\PlacedActionSorter;
use App\Service\Industry\Project\Action\ProjectLineReservations;
use App\Service\Industry\Project\Action\SourceMaterialActions;
use App\Service\Industry\Project\Action\UserActionReader;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\Overview\ProjectFlowCounter;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectContainerReadings;
use App\Service\Industry\Project\ProjectContainerService;
use App\Service\Industry\Project\ProjectContainerStations;
use App\Service\Industry\Project\ProjectJobMaterialNeedsLoader;
use App\Service\Industry\Project\ProjectStationQuantities;
use App\Service\Industry\Project\StartedJobConsumptionReader;
use App\Service\Industry\Project\StructureAccess\MemberStructureAccess;
use App\Service\Industry\Project\Transfer\ProjectStationTransfers;
use App\Service\Industry\Project\Transfer\TransferLegStateCalculator;
use App\Service\Memory\ReadScopeMemory;
use App\State\Provider\Industry\Project\ProjectOverviewCollectionProvider;
use App\Tests\Unit\Service\Assets\ReadsNamedCorporationAssets;
use App\Tests\Unit\Service\ESI\BuildsCorporationDirectorAccess;
use App\Tests\Unit\Service\Industry\Project\Action\BuildsActionPlaces;
use App\Tests\Unit\Service\Industry\Project\Action\BuildsLineReservations;
use App\Tests\Unit\Service\Industry\Project\BuildsStationQuantityCalculator;
use App\Tests\Unit\Service\Industry\Project\StructureAccess\BuildsStructureAccess;
use App\Tests\Unit\State\Provider\Industry\Project\BuildsWorkshopProjects;
use App\Industry\Application\ProductionStructure;
use App\Industry\Application\StructureType;
use App\Industry\Application\UserProductionStructures;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\SecurityClass;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\OutputPerRun;
use App\Service\Industry\Project\LaunchedJobNeeds;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Uuid;

trait BuildsOverviewReadGraph
{
    use BuildsActionPlaces;
    use BuildsCorporationDirectorAccess;
    use BuildsLineReservations;
    use BuildsStationQuantityCalculator;
    use BuildsStructureAccess;
    use ReadsNamedCorporationAssets;
    use BuildsWorkshopProjects;

    private const int CORPORATION_ID = 98_154_201;
    private const int OTHER_CORPORATION_ID = 98_154_202;
    private const string CONTAINER_NAME = 'Build 1542';
    private const int OFFICE_ITEM_ID = 1_015_420_000_001;
    private const int STATION_CONTAINER = 17_366;
    private const int TRITANIUM_TYPE_ID = 34;
    private const int PYERITE_TYPE_ID = 35;
    private const int FIRST_EXTRA_MATERIAL_TYPE_ID = 36;
    private const int ISHTAR_TYPE_ID = 12_005;
    private const int ISHTAR_RUNS = 4;
    private const int ISHTAR_STARTED_RUNS = 2;
    private const int ISHTAR_TRITANIUM_NEED = 100;
    private const int CHARACTERS_PER_PILOT = 3;
    private const int OVERVIEW_RECIPE_COUNT = 30;

    private array $reads = [];
    private array $planReadsByProject = [];
    private bool $planFails = false;
    private array $corporationAssets = [];
    private array $heldReservations = [];
    private array $accessRows = [];
    private array $planConfigurationsByOwner = [];
    private array $placeConfigurationsByOwner = [];
    private int $nextWorldItemId = 1_015_420_001_000;
    private int $nextWorldPilotId = 2_115_420_001;
    private ReadScopeMemory $memory;
    private UserActionReader $actionReader;
    private VisibleCorporationAssetsFinder $assetsFinder;
    private ProjectJobMaterialNeedsLoader $needsLoader;
    private ProjectOverviewCollectionProvider $overviewProvider;
    private MemberStructureAccess $memberAccess;
    private array $worldProjects = [];
    private array $productionStructuresByOwnerId = [];

    private function resetWorld(): void
    {
        $this->worldProjects = [];
        $this->productionStructuresByOwnerId = [];
        $this->corporationAssets = [];
        $this->heldReservations = [];
        $this->accessRows = [];
        $this->planConfigurationsByOwner = [];
        $this->placeConfigurationsByOwner = [];
        $this->membersByCorporationId = [];
        $this->rolesByEveCharacterId = [];
        $this->planFails = false;
    }

    private function readCounts(): array
    {
        return [
            'assets' => $this->reads['assets'],
            'plans' => $this->reads['plans'],
            'reservations' => $this->reads['reservations'],
            'structureConfigsOfTheOwner' => $this->placeReads['structureConfigs'],
            'jitaStation' => $this->placeReads['jitaStation'],
            'accessQueries' => $this->accessQueryCount,
        ];
    }

    private function pilotWorldNamed(string $name, int $corporationId): User
    {
        $characters = [];
        for ($index = 0; $index < self::CHARACTERS_PER_PILOT; ++$index) {
            $character = (new Character())
                ->setEveCharacterId($this->nextWorldPilotId++)
                ->setName(0 === $index ? $name : $name.' alt '.$index)
                ->setCorporationId($corporationId);
            (new \ReflectionProperty(Character::class, 'id'))->setValue($character, Uuid::v7());
            $characters[] = $character;
        }
        $pilot = $this->pilotOf(...$characters);
        $pilot->setMainCharacter($characters[0]);

        return $pilot;
    }

    private function stockOfCorporation(int $corporationId, array $quantitiesByTypeId): void
    {
        $this->corporationMember($corporationId, ['Director']);
        $container = $this->worldAsset(self::STATION_CONTAINER, 1, self::OFFICE_ITEM_ID, 'CorpSAG2', self::CONTAINER_NAME, $corporationId);
        foreach ($quantitiesByTypeId as $typeId => $quantity) {
            $this->worldAsset($typeId, $quantity, $container, 'Unlocked', null, $corporationId);
        }
    }

    private function replaceStockOfCorporation(int $corporationId, array $quantitiesByTypeId): void
    {
        $this->corporationAssets[$corporationId] = [];
        $this->stockOfCorporation($corporationId, $quantitiesByTypeId);
    }

    private function worldAsset(int $typeId, int $quantity, int $locationId, string $locationFlag, ?string $itemName, int $corporationId): int
    {
        $itemId = $this->nextWorldItemId++;
        $this->corporationAssets[$corporationId][] = (new CachedAsset())
            ->setItemId($itemId)
            ->setTypeId($typeId)
            ->setTypeName('Type '.$typeId)
            ->setQuantity($quantity)
            ->setLocationId($locationId)
            ->setLocationName('Perimeter - Tranquility Trading Tower')
            ->setLocationType('item')
            ->setLocationFlag($locationFlag)
            ->setItemName($itemName)
            ->setCorporationId($corporationId)
            ->setIsCorporationAsset(true);

        return $itemId;
    }

    private function ownerStructure(User $owner): IndustryStructureConfig
    {
        $key = spl_object_id($owner);
        if (!isset($this->planConfigurationsByOwner[$key])) {
            $this->planConfigurationsByOwner[$key] = [$this->azbelConfig()];
            $this->placeConfigurationsByOwner[$key] = $this->planConfigurationsByOwner[$key];
        }

        return $this->planConfigurationsByOwner[$key][0];
    }

    private function worldProject(User $owner, string $name, array $members, ProjectStatus $status = ProjectStatus::InProgress, int $jobLineCount = 1, int $tritaniumRequired = 500, int $pyeriteRequired = 900, int $extraMaterialLineCount = 0): IndustryProject
    {
        $project = $this->workshopProject($name, $status, $owner);
        $this->membershipOf($project, $owner, ParticipantRole::Owner, ParticipantStatus::Accepted);
        foreach ($members as $member) {
            $this->membershipOf($project, $member, ParticipantRole::Member, ParticipantStatus::Accepted);
        }
        $project->declareContainers([self::CONTAINER_NAME]);
        $this->materialOf($project, self::TRITANIUM_TYPE_ID, 'Tritanium', $tritaniumRequired, 100)->setSourcingMarket(SourcingMarket::Jita);
        $this->materialOf($project, self::PYERITE_TYPE_ID, 'Pyerite', $pyeriteRequired, 0)->setSourcingMarket(SourcingMarket::Jita);
        for ($index = 0; $index < $extraMaterialLineCount; ++$index) {
            $this->materialOf($project, self::FIRST_EXTRA_MATERIAL_TYPE_ID + $index, 'Material '.$index, 30 + $index, 0)->setSourcingMarket(SourcingMarket::Jita);
        }
        $structure = $this->ownerStructure($owner);
        $this->productionStructureOf($owner, $structure);
        for ($index = 0; $index < $jobLineCount; ++$index) {
            $job = $this->jobOf($project, self::ISHTAR_TYPE_ID + $index, 'Ishtar '.$index, 'final', self::ISHTAR_RUNS, self::ISHTAR_RUNS, 0)
                ->setPlannedStructureId($structure->getId()->toRfc4122())
                ->setMeLevel(0)
                ->setTeLevel(0);
            $this->matchedRunsOn($job, self::ISHTAR_STARTED_RUNS);
        }
        $this->worldProjects[] = $project;

        return $project;
    }

    private function productionStructureOf(User $owner, IndustryStructureConfig $configuration): void
    {
        if (null === $owner->getId()) {
            (new \ReflectionProperty(User::class, 'id'))->setValue($owner, Uuid::v7());
        }
        $this->productionStructuresByOwnerId[$owner->getId()->toRfc4122()] = [new ProductionStructure(
            $configuration->getId()->toRfc4122(),
            StructureType::EngineeringComplex,
            SecurityClass::HighSec,
            null,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            Multiplier::one(),
            [],
            Multiplier::one(),
            null,
        )];
    }

    private function overviewLaunchedJobNeeds(): LaunchedJobNeeds
    {
        $structures = $this->createStub(UserProductionStructures::class);
        $structures->method('configuredBy')->willReturnCallback(fn (string $userId): array => $this->productionStructuresByOwnerId[$userId] ?? []);
        $recipes = array_map(
            static fn (int $index): Recipe => new Recipe(
                self::ISHTAR_TYPE_ID + $index,
                ActivityKind::Manufacturing,
                new OutputPerRun(1),
                [new RecipeMaterial(self::TRITANIUM_TYPE_ID, new Quantity(intdiv(self::ISHTAR_TRITANIUM_NEED, self::ISHTAR_RUNS)))],
                new Runs(100),
                60,
            ),
            range(0, self::OVERVIEW_RECIPE_COUNT),
        );

        return new LaunchedJobNeeds(new InMemoryBlueprintCatalog(...$recipes), $structures, new InMemoryRigCategories());
    }

    private function overviewChainLoader(ProjectContainerFulfillment $containerFulfillment): ProjectChainLoader
    {
        $structureConfigs = $this->createStub(IndustryStructureConfigRepository::class);
        $structureConfigs->method('findByUser')->willReturn([]);
        $contributions = $this->createStub(IndustryProjectContributionRepository::class);
        $contributions->method('findApprovedByProject')->willReturn([]);
        $sales = $this->createStub(IndustryProjectSaleRepository::class);
        $sales->method('findByProjectForListing')->willReturn([]);

        return new ProjectChainLoader(
            $structureConfigs,
            $contributions,
            $sales,
            new ProjectChainBuilder(
                new PlannedCopyDurations(new InMemoryResearchBaseTimes([]), new InMemoryCharacterSkillLevels([]), new InMemoryUserProductionStructures([])),
                new InMemoryChainRecipeIngredients([]),
            ),
            $this->needsLoader,
            $containerFulfillment,
        );
    }

    private function reserveInWorld(IndustryProjectBomLine $line, User $holder, int $quantity): void
    {
        $this->heldReservations[] = $this->reservationOf($line, $holder, $quantity);
    }

    private function accessRowInWorld(Character $character, StructureAccessStatus $status): void
    {
        $this->accessRows[] = $this->accessRowOf($character, self::AZBEL_LOCATION_ID, $status, StructureAccessSource::Esi, '2026-11-21T10:00:00+00:00');
    }

    private function buildReadGraph(?User $viewer): void
    {
        $this->reads = ['assets' => 0, 'plans' => 0, 'reservations' => 0, 'planStructureConfigs' => 0];
        $this->planReadsByProject = [];
        $this->placeReads = ['structureConfigs' => 0, 'jitaStation' => 0, 'solarSystems' => 0];
        $this->accessQueryCount = 0;
        $this->memory = new ReadScopeMemory();
        $projects = $this->worldProjects;

        $cachedAssets = $this->createStub(CachedAssetRepository::class);
        $cachedAssets->method('hasCorporationAssets')->willReturn(true);
        $cachedAssets->method('findByCorporationAndDivisions')->willReturnCallback(function (int $corporationId, array $divisionNumbers): array {
            ++$this->reads['assets'];
            $flags = array_map(static fn (int $divisionNumber): string => 'CorpSAG'.$divisionNumber, $divisionNumbers);

            return array_values(array_filter(
                $this->corporationAssets[$corporationId] ?? [],
                static fn (CachedAsset $asset): bool => \in_array($asset->getLocationFlag(), $flags, true),
            ));
        });
        $cachedAssets->method('findCorporationAssetsNamed')->willReturnCallback(function (int $corporationId, array $nameKeys): array {
            ++$this->reads['assets'];

            return self::namedAmong($this->corporationAssets[$corporationId] ?? [], $corporationId, $nameKeys);
        });
        $cachedAssets->method('findContentsOfContainers')->willReturnCallback(function (int $corporationId, array $containerItemIds): array {
            $contents = [];
            while ([] !== $containerItemIds) {
                $level = array_values(array_filter(
                    $this->corporationAssets[$corporationId] ?? [],
                    static fn (CachedAsset $asset): bool => \in_array($asset->getLocationId(), $containerItemIds, true),
                ));
                $contents = [...$contents, ...$level];
                $containerItemIds = array_map(static fn (CachedAsset $asset): int => $asset->getItemId(), $level);
            }

            return $contents;
        });

        $visibility = $this->createStub(CorpAssetVisibilityRepository::class);
        $visibility->method('findByCorporationId')->willReturnCallback(
            static fn (int $corporationId): CorpAssetVisibility => (new CorpAssetVisibility())->setCorporationId($corporationId)->setVisibleDivisions([2]),
        );

        $bomLines = $this->createStub(IndustryProjectBomLineRepository::class);
        $bomLines->method('findJobLinesWithMatchesByProject')->willReturnCallback(
            static fn (IndustryProject $project): array => array_values(array_filter(
                $project->getBomItems()->toArray(),
                static fn (IndustryProjectBomLine $line): bool => $line->isJob(),
            )),
        );
        $bomLines->method('findPlannedStructureIdsByProject')->willReturnCallback(
            static fn (IndustryProject $project): array => array_values(array_filter(array_map(
                static fn (IndustryProjectBomLine $line): ?string => $line->getPlannedStructureId(),
                $project->getBomItems()->toArray(),
            ))),
        );

        $projectService = $this->createStub(IndustryProjectService::class);
        $projectService->method('planOf')->willReturnCallback(function (IndustryProject $project): PlannedProduction {
            ++$this->reads['plans'];
            $projectKey = $project->getId()->toRfc4122();
            $this->planReadsByProject[$projectKey] = ($this->planReadsByProject[$projectKey] ?? 0) + 1;
            if ($this->planFails) {
                throw new \RuntimeException('No blueprint or reaction found for product type ID '.self::ISHTAR_TYPE_ID);
            }

            $jobs = [];
            foreach ($project->getBomItems() as $line) {
                if ($line->isJob()) {
                    $jobs[] = new Job(
                        $line->getTypeId(),
                        ActivityKind::Manufacturing,
                        new Runs(self::ISHTAR_RUNS),
                        new MaterialEfficiency(0),
                        new TimeEfficiency(0),
                        [self::TRITANIUM_TYPE_ID => new Quantity(self::ISHTAR_TRITANIUM_NEED)],
                    );
                }
            }

            return new PlannedProduction(new Plan($jobs, [], []), []);
        });

        $this->assetsFinder = new VisibleCorporationAssetsFinder($cachedAssets, $visibility, $this->memory);
        $this->needsLoader = new ProjectJobMaterialNeedsLoader($projectService, $this->memory, $this->overviewLaunchedJobNeeds());
        $consumptionReader = new StartedJobConsumptionReader($bomLines, $this->overviewLaunchedJobNeeds());
        $containerService = new ProjectContainerService($this->assetsFinder, $bomLines, $cachedAssets, $visibility, $this->corporationDirectorAccess(), $consumptionReader);
        $containerFulfillment = new ProjectContainerFulfillment($containerService, $consumptionReader, $this->memory, new ProjectStockNetting($projectService, $this->needsLoader));

        $planConfigurations = $this->createStub(IndustryStructureConfigRepository::class);
        $planConfigurations->method('findByUser')->willReturnCallback(function (User $owner): array {
            ++$this->reads['planStructureConfigs'];

            return $this->planConfigurationsByOwner[spl_object_id($owner)] ?? [];
        });
        $placeConfigurations = $this->createStub(IndustryStructureConfigRepository::class);
        $placeConfigurations->method('findByUser')->willReturnCallback(function (User $owner): array {
            ++$this->placeReads['structureConfigs'];

            return $this->placeConfigurationsByOwner[spl_object_id($owner)] ?? [];
        });
        $placeResolver = $this->placeResolver([], [], $this->memory, $placeConfigurations);

        $reservationRepository = $this->createStub(IndustryProjectLineReservationRepository::class);
        $reservationRepository->method('findByProject')->willReturnCallback(function (IndustryProject $project): array {
            ++$this->reads['reservations'];

            return array_values(array_filter(
                $this->heldReservations,
                static fn (IndustryProjectLineReservation $reservation): bool => $project->getBomItems()->contains($reservation->getBomLine()),
            ));
        });
        $reservations = new ProjectLineReservations($reservationRepository, $this->memory);

        $this->memberAccess = $this->memberAccessOver($this->accessRepositoryHolding(...$this->accessRows), $this->jobRepositoryHolding(), $this->memory);

        $memberRepository = $this->createStub(IndustryProjectParticipantRepository::class);
        $memberRepository->method('findAcceptedWithProjectsByUser')->willReturnCallback(
            static function (User $user) use ($projects): array {
                $memberships = [];
                foreach ($projects as $project) {
                    foreach ($project->getMembers() as $membership) {
                        if ($membership->getUser() === $user && ParticipantStatus::Accepted === $membership->getStatus()) {
                            $memberships[] = $membership;
                        }
                    }
                }

                return $memberships;
            },
        );
        $memberRepository->method('findAcceptedGroupedByProject')->willReturnCallback(
            static function (array $requested): array {
                $grouped = [];
                foreach ($requested as $project) {
                    foreach ($project->getMembers() as $membership) {
                        if (ParticipantStatus::Accepted === $membership->getStatus()) {
                            $grouped[$project->getId()->toRfc4122()][] = $membership;
                        }
                    }
                }

                return $grouped;
            },
        );

        $this->actionReader = new UserActionReader(
            $memberRepository,
            [
                new SourceMaterialActions($containerFulfillment, $placeResolver, $reservations),
                new LaunchJobActions($placeResolver, $this->memberAccess, $reservations, $containerFulfillment, new \App\Service\Industry\Project\Action\LaunchJobSplitter($this->createStub(\App\Repository\Sde\IndustryBlueprintRepository::class), new \App\Service\Industry\Project\Action\NoFreeJobSlots()), $this->overviewChainLoader($containerFulfillment), new \App\Service\Industry\Project\Action\LaunchSplitOverheads(new \App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog(), new \App\Service\Industry\Project\LaunchedJobNeeds(new \App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog(), new \App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures(), new \App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories()), $this->createStub(\App\Repository\Sde\InvTypeRepository::class))),
            ],
            new CharacterPositions($this->createStub(CharacterLocationReader::class), $this->createStub(EsiClient::class)),
            new PlacedActionSorter(),
            $this->memory,
        );

        $transfers = $this->createStub(IndustryProjectStationTransferRepository::class);
        $transfers->method('findByProject')->willReturn([]);
        $stationQuantities = new ProjectStationQuantities(
            $this->needsLoader,
            new ProjectContainerReadings($containerService, $this->assetsFinder, $cachedAssets, new ProjectContainerStations($planConfigurations, $bomLines)),
            new ProjectContainerStations($planConfigurations, $bomLines),
            $planConfigurations,
            $this->stationQuantityCalculator(),
            new ProjectStationTransfers($transfers, new TransferLegStateCalculator(), $this->createStub(ItemVolumes::class)),
            $this->memory,
        );

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($viewer);

        $this->overviewProvider = new ProjectOverviewCollectionProvider(
            new AuthenticatedUser($security),
            $memberRepository,
            $stationQuantities,
            new ProjectFlowCounter(),
            $this->actionReader,
            $this->memory);
    }

    private function overviewOf(): array
    {
        return $this->overviewProvider->provide(new GetCollection(uriTemplate: '/industry/projects/overview'));
    }

    private function overviewSummaryOf(array $overview): array
    {
        return array_map(
            static fn (ProjectOverviewResource $project): array => [$project->flow, $project->flowUnknown, $project->flowReason, $project->awaited],
            $overview,
        );
    }

    private function placedActionsSummaryOf(User $user): array
    {
        return array_map(
            static fn (LocatedAction $entry): string => sprintf(
                '%s | %s | %s | %s | %s | access %s | others %s',
                $entry->action->projectName,
                $entry->action->code->value,
                $entry->action->typeName,
                $entry->action->quantity ?? 'unknown quantity',
                $entry->action->place->name ?? $entry->action->place->kind,
                $entry->action->access?->value ?? 'none',
                [] === $entry->action->reservedByOthers
                    ? 'none'
                    : implode(', ', array_map(static fn (ReservationHeldByOther $held): string => ($held->characterName ?? 'unknown').' '.$held->quantity, $entry->action->reservedByOthers)),
            ),
            $this->actionReader->ofUser($user),
        );
    }
}
