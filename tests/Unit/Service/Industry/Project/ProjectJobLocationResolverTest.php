<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\CachedAsset;
use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Entity\CorpAssetVisibility;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\User;
use App\Enum\IndustryActivityType;
use App\Industry\Application\FacilityNames;
use App\Repository\CachedAssetRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\CorpAssetVisibilityRepository;
use App\Service\Industry\Project\ProjectContainerScope;
use App\Service\Industry\Project\ProjectContainerService;
use App\Service\Industry\Project\ProjectJobLocationResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(ProjectJobLocationResolver::class)]
#[Group('issue-319')]
final class ProjectJobLocationResolverTest extends TestCase
{
    private const int JOB_ID = 770_001;
    private const int PROJECT_CONTAINER = 1_049_000_000_001;
    private const int PROJECT_SUB_CONTAINER = 1_049_000_000_002;
    private const int PERSONAL_CONTAINER = 1_049_000_000_003;
    private const int CORPORATION_CONTAINER = 1_049_000_000_004;
    private const int HANGAR_STATION = 60_003_760;
    private const int UNKNOWN_LOCATION = 1_049_000_000_999;
    private const int CORPORATION_ID = 98_319_001;
    private const int OTHER_CORPORATION_ID = 98_319_002;
    private const int OFFICE_IN_STATION = 1_049_000_100_001;
    private const int OFFICE_IN_STRUCTURE = 1_049_000_100_002;
    private const int OFFICE_IN_UNNAMED_STATION = 1_049_000_100_003;
    private const int OFFICE_OF_OTHER_CORPORATION = 1_049_000_100_004;
    private const int STRUCTURE = 1_049_000_200_001;
    private const int UNNAMED_STATION = 60_009_999;
    private const int CORPORATION_CONTAINER_OUT_OF_SCOPE = 1_049_000_000_005;
    private const int CONTAINER_OF_COLLEAGUE = 1_049_000_000_006;
    private const int PERSONAL_HANGAR_STRUCTURE = 1_049_000_200_002;
    private const int SECOND_JOB_ID = 770_002;
    private const int THIRD_JOB_ID = 770_003;
    private const string PILOT_UUID = '00000000-0000-4000-8000-000000000001';
    private const string COLLEAGUE_UUID = '00000000-0000-4000-8000-000000000002';
    private const string PILOT_OF_OTHER_CORPORATION_UUID = '00000000-0000-4000-8000-000000000003';
    private const string PILOT_STRUCTURE_NAME = 'Generic Structure Hangar';
    private const string COLLEAGUE_STRUCTURE_NAME = 'Colleague Structure Hangar';

    private array $cachedJobs = [];
    private array $personalAssets = [];
    private array $personalLocationNames = [];
    private array $corporationAssets = [];
    private int $officeLookups = 0;
    private int $personalAssetLookups = 0;
    private int $personalLocationNameLookups = 0;
    private array $charactersOfPersonalAssetLookups = [];
    private int $ownerCorporationId = self::CORPORATION_ID;
    private ?CorpAssetVisibility $visibility = null;
    private Character $pilot;
    private Character $colleague;
    private Character $pilotOfOtherCorporation;
    private bool $characterHasAssets = true;
    private bool $corporationHasAssets = true;
    private ProjectContainerScope $scope;
    private ProjectJobLocationResolver $resolver;

    protected function setUp(): void
    {
        $this->pilot = $this->character(self::PILOT_UUID, self::CORPORATION_ID);
        $this->colleague = $this->character(self::COLLEAGUE_UUID, self::CORPORATION_ID);
        $this->pilotOfOtherCorporation = $this->character(self::PILOT_OF_OTHER_CORPORATION_UUID, self::OTHER_CORPORATION_ID);
        $this->scope = new ProjectContainerScope(
            null,
            [self::PROJECT_CONTAINER, self::PROJECT_SUB_CONTAINER],
            [
                self::PROJECT_CONTAINER => $this->asset(self::PROJECT_CONTAINER, 'ISHTAR-319', 'Corporation Hangar 2', true),
                self::PROJECT_SUB_CONTAINER => $this->asset(self::PROJECT_SUB_CONTAINER, 'Minerals', 'Corporation Hangar 2', true),
                self::CORPORATION_CONTAINER => $this->asset(self::CORPORATION_CONTAINER, 'Corp spare', 'Corporation Hangar 3', true),
            ],
        );
        $this->personalAssets = [
            self::PERSONAL_CONTAINER => $this->asset(self::PERSONAL_CONTAINER, 'Perso', null, false)->setCharacter($this->pilot),
        ];

        $jobRepository = $this->createStub(CachedIndustryJobRepository::class);
        $jobRepository->method('findByJobIds')->willReturnCallback(fn (): array => $this->cachedJobs);

        $assetRepository = $this->createStub(CachedAssetRepository::class);
        $assetRepository->method('findPersonalOfCharactersByItemIds')->willReturnCallback(
            function (array $characters, array $itemIds): array {
                ++$this->personalAssetLookups;
                $this->charactersOfPersonalAssetLookups = array_map(static fn (Character $character): string => $character->getId()->toRfc4122(), $characters);

                $byCharacter = [];
                foreach ($this->personalAssets as $itemId => $asset) {
                    if (\in_array($itemId, $itemIds, true)) {
                        $byCharacter[$asset->getCharacter()->getId()->toRfc4122()][$itemId] = $asset;
                    }
                }

                return $byCharacter;
            },
        );
        $assetRepository->method('findPersonalLocationNamesOfCharacters')->willReturnCallback(
            function (array $characters, array $locationIds): array {
                ++$this->personalLocationNameLookups;

                $byCharacter = [];
                foreach ($this->personalLocationNames as $characterUuid => $namesByLocation) {
                    foreach ($namesByLocation as $locationId => $name) {
                        if (\in_array($locationId, $locationIds, true)) {
                            $byCharacter[$characterUuid][$locationId] = $name;
                        }
                    }
                }

                return $byCharacter;
            },
        );
        $assetRepository->method('findCorporationByItemIds')->willReturnCallback(
            function (int $corporationId, array $itemIds): array {
                ++$this->officeLookups;

                return array_filter(
                    array_intersect_key($this->corporationAssets, array_flip($itemIds)),
                    static fn (CachedAsset $asset): bool => $asset->getCorporationId() === $corporationId,
                );
            },
        );
        $assetRepository->method('hasCharacterAssets')->willReturnCallback(fn (): bool => $this->characterHasAssets);
        $assetRepository->method('hasCorporationAssets')->willReturnCallback(fn (): bool => $this->corporationHasAssets);

        $containerService = $this->createStub(ProjectContainerService::class);
        $containerService->method('containerScopeOf')->willReturnCallback(fn (): ProjectContainerScope => $this->scope);

        $facilityNames = $this->createStub(FacilityNames::class);
        $facilityNames->method('nameOf')->willReturnCallback(
            static fn (int $locationId): ?string => match ($locationId) {
                self::HANGAR_STATION => 'Jita IV - Moon 4 - Caldari Navy Assembly Plant',
                self::STRUCTURE => 'Perimeter - Tranquility Trading Tower',
                default => null,
            },
        );

        $visibilityRepository = $this->createStub(CorpAssetVisibilityRepository::class);
        $visibilityRepository->method('findByCorporationId')->willReturnCallback(
            fn (int $corporationId): ?CorpAssetVisibility => $this->visibility?->getCorporationId() === $corporationId ? $this->visibility : null,
        );

        $this->resolver = new ProjectJobLocationResolver($jobRepository, $assetRepository, $containerService, $facilityNames, $visibilityRepository);
    }

    public function testBlueprintInTheProjectContainerAndOutputInASubContainerAreBothInside(): void
    {
        $this->givenJob(self::PROJECT_CONTAINER, self::PROJECT_SUB_CONTAINER);

        self::assertSame(
            [
                'blueprint' => [self::PROJECT_CONTAINER, 'container', 'ISHTAR-319', 'Corporation Hangar 2', 'inside', null],
                'output' => [self::PROJECT_SUB_CONTAINER, 'container', 'Minerals', 'Corporation Hangar 2', 'inside', null],
            ],
            $this->sidesOf(),
        );
    }

    public function testBlueprintTakenFromAPersonalContainerIsOutsideTheProjectContainer(): void
    {
        $this->givenJob(self::PERSONAL_CONTAINER, self::PROJECT_CONTAINER);

        self::assertSame(
            [
                'blueprint' => [self::PERSONAL_CONTAINER, 'container', 'Perso', null, 'outside', null],
                'output' => [self::PROJECT_CONTAINER, 'container', 'ISHTAR-319', 'Corporation Hangar 2', 'inside', null],
            ],
            $this->sidesOf(),
        );
    }

    public function testOutputDeliveredToAStationHangarIsOutsideTheProjectContainer(): void
    {
        $this->givenJob(self::PROJECT_CONTAINER, self::HANGAR_STATION);

        self::assertSame(
            [self::HANGAR_STATION, 'hangar', 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', null, 'outside', null],
            $this->sidesOf()['output'],
        );
    }

    public function testCorporationContainerOutsideTheProjectContainerIsOutside(): void
    {
        $this->givenJob(self::CORPORATION_CONTAINER, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::CORPORATION_CONTAINER, 'container', 'Corp spare', 'Corporation Hangar 3', 'outside', null],
            $this->sidesOf()['blueprint'],
        );
    }

    public function testMissingLocationIsUnknownBecauseTheJobWasSyncedBeforeTheLocationsWereKept(): void
    {
        $this->givenJob(self::PROJECT_CONTAINER, null);

        self::assertSame([null, null, null, null, 'unknown', 'location_missing'], $this->sidesOf()['output']);
    }

    public function testLocationNeitherAnAssetNorAFacilityIsUnknownWhileTheAssetsOfTheJobPilotAreNotSynced(): void
    {
        $this->characterHasAssets = false;
        $this->corporationHasAssets = false;
        $this->givenJob(self::UNKNOWN_LOCATION, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::UNKNOWN_LOCATION, null, null, null, 'unknown', 'assets_not_synced'],
            $this->sidesOf()['blueprint'],
        );
    }

    public function testLocationNeitherAnAssetNorAFacilityIsUnresolvedWhenTheAssetsAreSynced(): void
    {
        $this->givenJob(self::UNKNOWN_LOCATION, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::UNKNOWN_LOCATION, null, null, null, 'unknown', 'location_unresolved'],
            $this->sidesOf()['blueprint'],
        );
    }

    public function testContainerIsUnknownWithTheReasonOfTheScopeWhenTheProjectContainerCannotBeLocated(): void
    {
        $this->scope = new ProjectContainerScope('no_director');
        $this->givenJob(self::PERSONAL_CONTAINER, self::HANGAR_STATION);

        self::assertSame(
            [
                'blueprint' => [self::PERSONAL_CONTAINER, 'container', 'Perso', null, 'unknown', 'no_director'],
                'output' => [self::HANGAR_STATION, 'hangar', 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', null, 'outside', null],
            ],
            $this->sidesOf(),
        );
    }

    #[Group('issue-1786')]
    public function testCorporationContainerHiddenFromTheOwnerIsNotNamedWhenTheCorporationDoesNotShareItsHiddenDivisions(): void
    {
        $this->givenVisibility(false);
        $this->givenCorporationContainerOutOfTheVisibleScope();
        $this->givenJob(self::CORPORATION_CONTAINER_OUT_OF_SCOPE, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::CORPORATION_CONTAINER_OUT_OF_SCOPE, null, null, null, 'unknown', 'corporation_division_hidden'],
            $this->sidesOf()['blueprint'],
        );
    }

    #[Group('issue-1786')]
    public function testCorporationContainerOfAnotherCorporationThanTheOwnerIsReportedAsSuch(): void
    {
        $this->givenVisibility(false, self::OTHER_CORPORATION_ID);
        $this->ownerCorporationId = self::OTHER_CORPORATION_ID;
        $this->givenCorporationContainerOutOfTheVisibleScope();
        $this->givenJob(self::CORPORATION_CONTAINER_OUT_OF_SCOPE, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::CORPORATION_CONTAINER_OUT_OF_SCOPE, null, null, null, 'unknown', 'other_corporation_container'],
            $this->sidesOf()['blueprint'],
        );
    }

    #[Group('issue-1816')]
    public function testCorporationContainerOfAHiddenDivisionIsNamedWhenTheCorporationSharesItsHiddenDivisions(): void
    {
        $this->givenVisibility(true);
        $this->givenCorporationContainerOutOfTheVisibleScope();
        $this->givenJob(self::CORPORATION_CONTAINER_OUT_OF_SCOPE, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::CORPORATION_CONTAINER_OUT_OF_SCOPE, 'container', 'Hidden container', 'Corporation Hangar 3', 'outside', null],
            $this->sidesOf()['blueprint'],
        );
    }

    #[Group('issue-1816')]
    public function testOutputInAContainerOfAHiddenDivisionStaysUnnamedBecauseTheSharingCoversBlueprintsOnly(): void
    {
        $this->givenVisibility(true);
        $this->givenCorporationContainerOutOfTheVisibleScope();
        $this->givenJob(self::PROJECT_CONTAINER, self::CORPORATION_CONTAINER_OUT_OF_SCOPE);

        self::assertSame(
            [self::CORPORATION_CONTAINER_OUT_OF_SCOPE, null, null, null, 'unknown', 'corporation_division_hidden'],
            $this->sidesOf()['output'],
        );
    }

    #[Group('issue-1816')]
    public function testCorporationContainerOfAHiddenDivisionStaysUnnamedWhenTheCorporationHasNoVisibilitySettings(): void
    {
        $this->visibility = null;
        $this->givenCorporationContainerOutOfTheVisibleScope();
        $this->givenJob(self::CORPORATION_CONTAINER_OUT_OF_SCOPE, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::CORPORATION_CONTAINER_OUT_OF_SCOPE, null, null, null, 'unknown', 'corporation_division_hidden'],
            $this->sidesOf()['blueprint'],
        );
    }

    #[Group('issue-1816')]
    public function testContainerOfAnotherCorporationStaysUnnamedEvenWhenTheOwnerCorporationSharesItsHiddenDivisions(): void
    {
        $this->ownerCorporationId = self::OTHER_CORPORATION_ID;
        $this->givenVisibility(true, self::OTHER_CORPORATION_ID);
        $this->givenCorporationContainerOutOfTheVisibleScope();
        $this->givenJob(self::CORPORATION_CONTAINER_OUT_OF_SCOPE, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::CORPORATION_CONTAINER_OUT_OF_SCOPE, null, null, null, 'unknown', 'other_corporation_container'],
            $this->sidesOf()['blueprint'],
        );
    }

    #[Group('issue-1816')]
    public function testContainerOfAnotherCorporationStaysUnnamedWhenOnlyThePilotCorporationSharesItsHiddenDivisions(): void
    {
        $this->ownerCorporationId = self::OTHER_CORPORATION_ID;
        $this->givenVisibility(true, self::CORPORATION_ID);
        $this->givenCorporationContainerOutOfTheVisibleScope();
        $this->givenJob(self::CORPORATION_CONTAINER_OUT_OF_SCOPE, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::CORPORATION_CONTAINER_OUT_OF_SCOPE, null, null, null, 'unknown', 'other_corporation_container'],
            $this->sidesOf()['blueprint'],
        );
    }

    #[Group('issue-1816')]
    public function testHiddenContainerStaysUnnamedWithTheReasonOfTheScopeWhenTheOwnerCannotReadCorporationAssets(): void
    {
        $this->givenVisibility(true);
        $this->scope = new ProjectContainerScope('no_director');
        $this->corporationAssets[self::CORPORATION_CONTAINER_OUT_OF_SCOPE] = $this->corporationContainer(self::CORPORATION_CONTAINER_OUT_OF_SCOPE, 'CorpSAG3', self::CORPORATION_ID);
        $this->givenJob(self::CORPORATION_CONTAINER_OUT_OF_SCOPE, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::CORPORATION_CONTAINER_OUT_OF_SCOPE, null, null, null, 'unknown', 'no_director'],
            $this->sidesOf()['blueprint'],
        );
    }

    #[Group('issue-1816')]
    public function testOfficeIsStillNamedByItsStationWhenTheCorporationSharesItsHiddenDivisions(): void
    {
        $this->givenVisibility(true);
        $this->corporationAssets[self::OFFICE_IN_STATION] = $this->office(self::OFFICE_IN_STATION, self::HANGAR_STATION, 'station', 'Unused', self::CORPORATION_ID);
        $this->givenJob(self::OFFICE_IN_STATION, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::OFFICE_IN_STATION, 'hangar', 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', null, 'outside', null],
            $this->sidesOf()['blueprint'],
        );
    }

    #[Group('issue-1786')]
    public function testCorporationContainerOutOfScopeKeepsTheReasonOfTheScopeWhenTheOwnerCannotReadCorporationAssets(): void
    {
        $this->scope = new ProjectContainerScope('no_director');
        $this->corporationAssets[self::CORPORATION_CONTAINER_OUT_OF_SCOPE] = $this->corporationContainer(self::CORPORATION_CONTAINER_OUT_OF_SCOPE, 'CorpSAG3', self::CORPORATION_ID);
        $this->givenJob(self::CORPORATION_CONTAINER_OUT_OF_SCOPE, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::CORPORATION_CONTAINER_OUT_OF_SCOPE, null, null, null, 'unknown', 'no_director'],
            $this->sidesOf()['blueprint'],
        );
    }

    #[Group('issue-1786')]
    public function testPersonalContainerOfAnotherCharacterWithTheSameItemIdIsNeverNamed(): void
    {
        $this->personalAssets[self::CONTAINER_OF_COLLEAGUE] = $this->asset(self::CONTAINER_OF_COLLEAGUE, 'Colleague box', null, false)->setCharacter($this->colleague);
        $this->givenJob(self::CONTAINER_OF_COLLEAGUE, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::CONTAINER_OF_COLLEAGUE, null, null, null, 'unknown', 'location_unresolved'],
            $this->sidesOf()['blueprint'],
        );
    }

    #[Group('issue-1786')]
    public function testStructureUnknownToTheFacilitiesIsNamedByTheLocationNameOfAPersonalAssetOfThePilot(): void
    {
        $this->personalLocationNames[self::PILOT_UUID][self::PERSONAL_HANGAR_STRUCTURE] = self::PILOT_STRUCTURE_NAME;
        $this->givenJob(self::PROJECT_CONTAINER, self::PERSONAL_HANGAR_STRUCTURE);

        self::assertSame(
            [self::PERSONAL_HANGAR_STRUCTURE, 'hangar', self::PILOT_STRUCTURE_NAME, null, 'outside', null],
            $this->sidesOf()['output'],
        );
    }

    #[Group('issue-1786')]
    public function testLocationNameOfAnotherCharacterIsNeverUsedToNameAStructure(): void
    {
        $this->personalLocationNames[self::COLLEAGUE_UUID][self::PERSONAL_HANGAR_STRUCTURE] = self::COLLEAGUE_STRUCTURE_NAME;
        $this->givenJob(self::PROJECT_CONTAINER, self::PERSONAL_HANGAR_STRUCTURE);

        self::assertSame(
            [self::PERSONAL_HANGAR_STRUCTURE, null, null, null, 'unknown', 'location_unresolved'],
            $this->sidesOf()['output'],
        );
    }

    #[Group('issue-1786')]
    public function testFacilityNameWinsOverTheLocationNameOfAPersonalAsset(): void
    {
        $this->personalLocationNames[self::PILOT_UUID][self::STRUCTURE] = self::PILOT_STRUCTURE_NAME;
        $this->givenJob(self::PROJECT_CONTAINER, self::STRUCTURE);

        self::assertSame(
            [self::STRUCTURE, 'hangar', 'Perimeter - Tranquility Trading Tower', null, 'outside', null],
            $this->sidesOf()['output'],
        );
    }

    #[Group('issue-1786')]
    public function testPersonalAssetsAndLocationNamesOfSeveralJobsAndPilotsAreReadWithOneRepositoryCallEach(): void
    {
        $this->givenJob(self::PERSONAL_CONTAINER, self::PERSONAL_HANGAR_STRUCTURE);
        $this->cachedJobs[self::SECOND_JOB_ID] = $this->jobOf(self::SECOND_JOB_ID, $this->pilot, self::UNKNOWN_LOCATION, self::PERSONAL_CONTAINER);
        $this->cachedJobs[self::THIRD_JOB_ID] = $this->jobOf(self::THIRD_JOB_ID, $this->pilotOfOtherCorporation, self::PERSONAL_HANGAR_STRUCTURE, self::UNKNOWN_LOCATION);

        $this->resolver->locationsOf($this->projectOf($this->ownerCorporationId), [
            $this->matchOf(self::JOB_ID),
            $this->matchOf(self::SECOND_JOB_ID),
            $this->matchOf(self::THIRD_JOB_ID),
        ]);

        self::assertSame(1, $this->personalAssetLookups);
        self::assertSame(1, $this->personalLocationNameLookups);
        self::assertSame(2, $this->officeLookups);
        self::assertEqualsCanonicalizing([self::PILOT_UUID, self::PILOT_OF_OTHER_CORPORATION_UUID], $this->charactersOfPersonalAssetLookups);
    }

    #[Group('issue-1722')]
    public function testBlueprintLaidInACorporationHangarIsLocatedByTheOfficeStation(): void
    {
        $this->corporationAssets[self::OFFICE_IN_STATION] = $this->office(self::OFFICE_IN_STATION, self::HANGAR_STATION, 'station', 'Ignored office station name', self::CORPORATION_ID);
        $this->givenJob(self::OFFICE_IN_STATION, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::OFFICE_IN_STATION, 'hangar', 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', null, 'outside', null],
            $this->sidesOf()['blueprint'],
        );
    }

    #[Group('issue-1722')]
    public function testOfficeInAStructureIsNamedByTheStructure(): void
    {
        $this->corporationAssets[self::OFFICE_IN_STRUCTURE] = $this->office(self::OFFICE_IN_STRUCTURE, self::STRUCTURE, 'item', 'Ignored office structure name', self::CORPORATION_ID);
        $this->givenJob(self::PROJECT_CONTAINER, self::OFFICE_IN_STRUCTURE);

        self::assertSame(
            [self::OFFICE_IN_STRUCTURE, 'hangar', 'Perimeter - Tranquility Trading Tower', null, 'outside', null],
            $this->sidesOf()['output'],
        );
    }

    #[Group('issue-1722')]
    public function testOfficeWhoseStationIsNotResolvedIsNamedByItsCachedLocationName(): void
    {
        $this->corporationAssets[self::OFFICE_IN_UNNAMED_STATION] = $this->office(self::OFFICE_IN_UNNAMED_STATION, self::UNNAMED_STATION, 'station', 'Rens VI - Brutor Tribe Treasury', self::CORPORATION_ID);
        $this->givenJob(self::OFFICE_IN_UNNAMED_STATION, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::OFFICE_IN_UNNAMED_STATION, 'hangar', 'Rens VI - Brutor Tribe Treasury', null, 'outside', null],
            $this->sidesOf()['blueprint'],
        );
    }

    #[Group('issue-1722')]
    public function testOfficeOfAnotherCorporationThanTheJobPilotIsNotResolved(): void
    {
        $this->corporationAssets[self::OFFICE_OF_OTHER_CORPORATION] = $this->office(self::OFFICE_OF_OTHER_CORPORATION, self::HANGAR_STATION, 'station', 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', self::OTHER_CORPORATION_ID);
        $this->givenJob(self::OFFICE_OF_OTHER_CORPORATION, self::PROJECT_CONTAINER);

        self::assertSame(
            [self::OFFICE_OF_OTHER_CORPORATION, null, null, null, 'unknown', 'location_unresolved'],
            $this->sidesOf()['blueprint'],
        );
    }

    #[Group('issue-1722')]
    public function testOfficesOfBothSidesOfAJobAreReadWithASingleRepositoryCall(): void
    {
        $this->corporationAssets[self::OFFICE_IN_STATION] = $this->office(self::OFFICE_IN_STATION, self::HANGAR_STATION, 'station', 'Ignored office station name', self::CORPORATION_ID);
        $this->corporationAssets[self::OFFICE_IN_STRUCTURE] = $this->office(self::OFFICE_IN_STRUCTURE, self::STRUCTURE, 'item', 'Ignored office structure name', self::CORPORATION_ID);
        $this->givenJob(self::OFFICE_IN_STATION, self::OFFICE_IN_STRUCTURE);

        $this->sidesOf();

        self::assertSame(1, $this->officeLookups);
    }

    #[Group('issue-2144')]
    #[DataProvider('activitiesThatKeepTheirBlueprint')]
    public function testCopyAndResearchJobsDoNotConsumeTheirBlueprint(IndustryActivityType $activity): void
    {
        $this->givenJob(self::PERSONAL_CONTAINER, self::PROJECT_CONTAINER, $activity);

        self::assertFalse($this->blueprintConsumedOf());
        self::assertSame(
            [
                'blueprint' => [self::PERSONAL_CONTAINER, 'container', 'Perso', null, 'outside', null],
                'output' => [self::PROJECT_CONTAINER, 'container', 'ISHTAR-319', 'Corporation Hangar 2', 'inside', null],
            ],
            $this->sidesOf(),
        );
    }

    #[Group('issue-2144')]
    #[DataProvider('activitiesThatConsumeTheirBlueprint')]
    public function testManufacturingReactionAndInventionJobsConsumeTheirBlueprint(IndustryActivityType $activity): void
    {
        $this->givenJob(self::PERSONAL_CONTAINER, self::PROJECT_CONTAINER, $activity);

        self::assertTrue($this->blueprintConsumedOf());
    }

    public static function activitiesThatKeepTheirBlueprint(): iterable
    {
        yield 'copy' => [IndustryActivityType::Copying];
        yield 'material efficiency research' => [IndustryActivityType::ResearchMaterial];
        yield 'time efficiency research' => [IndustryActivityType::ResearchTime];
    }

    public static function activitiesThatConsumeTheirBlueprint(): iterable
    {
        yield 'manufacturing' => [IndustryActivityType::Manufacturing];
        yield 'reaction' => [IndustryActivityType::Reaction];
        yield 'invention' => [IndustryActivityType::Invention];
    }

    public function testLinkWhoseCachedJobIsGoneHasNoLocations(): void
    {
        $this->cachedJobs = [];

        self::assertSame([], $this->resolver->locationsOf($this->projectOf($this->ownerCorporationId), [$this->matchOf(self::JOB_ID)]));
    }

    private function givenVisibility(bool $sharesBlueprintsOfHiddenDivisions, int $corporationId = self::CORPORATION_ID): void
    {
        $this->visibility = (new CorpAssetVisibility())
            ->setCorporationId($corporationId)
            ->setShareBlueprintsOfHiddenDivisions($sharesBlueprintsOfHiddenDivisions);
    }

    private function givenJob(?int $blueprintLocationId, ?int $outputLocationId, IndustryActivityType $activity = IndustryActivityType::Manufacturing): void
    {
        $this->cachedJobs = [self::JOB_ID => $this->jobOf(self::JOB_ID, $this->pilot, $blueprintLocationId, $outputLocationId, $activity)];
    }

    private function givenCorporationContainerOutOfTheVisibleScope(): void
    {
        $this->scope = new ProjectContainerScope(null, [self::PROJECT_CONTAINER], [
            self::PROJECT_CONTAINER => $this->asset(self::PROJECT_CONTAINER, 'ISHTAR-319', 'Corporation Hangar 2', true),
        ]);
        $this->corporationAssets[self::CORPORATION_CONTAINER_OUT_OF_SCOPE] = $this->corporationContainer(self::CORPORATION_CONTAINER_OUT_OF_SCOPE, 'CorpSAG3', self::CORPORATION_ID);
    }

    private function jobOf(int $jobId, Character $pilot, ?int $blueprintLocationId, ?int $outputLocationId, IndustryActivityType $activity = IndustryActivityType::Manufacturing): CachedIndustryJob
    {
        return (new CachedIndustryJob())
            ->setCharacter($pilot)
            ->setActivityId($activity->value)
            ->setJobId($jobId)
            ->setBlueprintLocationId($blueprintLocationId)
            ->setOutputLocationId($outputLocationId);
    }

    private function character(string $uuid, int $corporationId): Character
    {
        $character = (new Character())->setCorporationId($corporationId);
        (new \ReflectionProperty(Character::class, 'id'))->setValue($character, Uuid::fromString($uuid));

        return $character;
    }

    private function projectOf(int $ownerCorporationId): IndustryProject
    {
        $ownerCharacter = (new Character())->setCorporationId($ownerCorporationId);

        return new IndustryProject((new User())->setMainCharacter($ownerCharacter));
    }

    private function sidesOf(): array
    {
        $locations = $this->resolver->locationsOf($this->projectOf($this->ownerCorporationId), [$this->matchOf(self::JOB_ID)]);

        return array_map(
            static fn (array $side): array => [$side['locationId'], $side['kind'], $side['name'], $side['divisionName'], $side['status'], $side['unknownReason']],
            array_intersect_key($locations[self::JOB_ID], ['blueprint' => true, 'output' => true]),
        );
    }

    private function blueprintConsumedOf(): bool
    {
        return $this->resolver->locationsOf($this->projectOf($this->ownerCorporationId), [$this->matchOf(self::JOB_ID)])[self::JOB_ID]['blueprintConsumed'];
    }

    private function matchOf(int $jobId): IndustryProjectJobMatch
    {
        return (new IndustryProjectJobMatch())->setEsiJobId($jobId);
    }

    private function office(int $itemId, int $locationId, string $locationType, string $locationName, int $corporationId): CachedAsset
    {
        return (new CachedAsset())
            ->setItemId($itemId)
            ->setTypeId(27)
            ->setTypeName('Office')
            ->setQuantity(1)
            ->setLocationId($locationId)
            ->setLocationName($locationName)
            ->setLocationType($locationType)
            ->setLocationFlag('OfficeFolder')
            ->setCorporationId($corporationId)
            ->setIsCorporationAsset(true);
    }

    private function corporationContainer(int $itemId, string $locationFlag, int $corporationId): CachedAsset
    {
        return $this->asset($itemId, 'Hidden container', 'Corporation Hangar 3', true)
            ->setLocationFlag($locationFlag)
            ->setCorporationId($corporationId);
    }

    private function asset(int $itemId, string $name, ?string $divisionName, bool $corporationAsset): CachedAsset
    {
        return (new CachedAsset())
            ->setItemId($itemId)
            ->setTypeId(17_366)
            ->setTypeName('Station Container')
            ->setQuantity(1)
            ->setLocationId(1_049_000_009_000)
            ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
            ->setLocationType('item')
            ->setItemName($name)
            ->setDivisionName($divisionName)
            ->setIsCorporationAsset($corporationAsset);
    }
}
