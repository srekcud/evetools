<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Assets;

use App\Entity\CachedAsset;
use App\Entity\CorpAssetVisibility;
use App\Entity\EveToken;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectContainer;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Service\Assets\VisibleCorporationAssetsFinder;
use App\Service\ESI\EsiClient;
use App\Service\Industry\Project\ProjectContainerContent;
use App\Service\Industry\Project\ProjectContainerReadings;
use App\Service\Industry\Project\ProjectContainerService;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1569')]
final class VisibleNamedContainersAgainstFullHangarTest extends IntegrationTestCase
{
    use RecordsSqlQueries;

    private const int CORPORATION_ID = 98_000_001;
    private const int OTHER_CORPORATION_ID = 98_156_903;
    private const int STATION_A = 60_003_760;
    private const int STATION_B = 60_008_494;
    private const int OFFICE_A = 1_156_910_000_001;
    private const int OFFICE_B = 1_156_910_000_002;
    private const int OFFICE_TYPE_ID = 27;
    private const int STATION_CONTAINER_TYPE_ID = 17_366;
    private const int TRITANIUM_TYPE_ID = 34;
    private const int PYERITE_TYPE_ID = 35;
    private const int ZYDRINE_TYPE_ID = 39;
    private const int MEGACYTE_TYPE_ID = 40;
    private const int ISOGEN_TYPE_ID = 37;
    private const int MEXALLON_TYPE_ID = 36;
    private const int ROOT_ITEM_ID = 1_156_910_001_000;
    private const string PROJECT_CONTAINER_NAME = 'Proj';

    private static int $nextItemId = 1_156_910_100_000;

    private User $owner;
    private array $itemIdsByLabel = [];
    private VisibleCorporationAssetsFinder $finder;

    protected function setUp(): void
    {
        parent::setUp();
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturn(['roles' => ['Director']]);
        self::getContainer()->set(EsiClient::class, $esiClient);
        $this->owner = $this->createCorporationMember();
        $this->finder = self::getContainer()->get(VisibleCorporationAssetsFinder::class);
    }

    public function testNamedReadReturnsExactlyTheNamedContainersTheirParentChainAndTheirContentsOfTheFullHangarRead(): void
    {
        $this->storeHangarOfTwoStations();
        $this->allowDivisions([2, 3]);

        $full = $this->finder->findVisibleAssets(self::CORPORATION_ID, null, $this->owner);
        $named = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->owner);

        self::assertEqualsCanonicalizing($this->namedSubsetOf($full), $this->itemIdsOf($named));
        self::assertCount(count(array_unique($this->itemIdsOf($named))), $named);
    }

    public function testNamedReadReturnsTheKnownItemsAndNeitherHiddenDivisionNorOtherCorporationNorNoise(): void
    {
        $this->storeHangarOfTwoStations();
        $this->allowDivisions([2, 3]);

        $named = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->owner);

        self::assertEqualsCanonicalizing(
            [
                $this->itemIdOf('proj-a'), $this->itemIdOf('proj-a-tritanium'), $this->itemIdOf('proj-a-pyerite'), $this->itemIdOf('sub'), $this->itemIdOf('sub-tritanium'),
                $this->itemIdOf('proj-b'), $this->itemIdOf('proj-b-tritanium'),
                $this->itemIdOf('box'), $this->itemIdOf('proj-in-box'), $this->itemIdOf('proj-in-box-zydrine'),
            ],
            $this->itemIdsOf($named),
        );
    }

    #[Group('issue-2041')]
    public function testReadByItemIdsReturnsTheSameAssetsAsTheNamedReadAndNothingHiddenOrForeign(): void
    {
        $this->storeHangarOfTwoStations();
        $this->allowDivisions([2, 3]);
        $asked = array_map($this->itemIdOf(...), ['proj-a', 'proj-b', 'proj-in-box', 'proj-hidden', 'proj-foreign']);

        $byItemIds = $this->finder->findVisibleContainersByItemIds(self::CORPORATION_ID, $asked, $this->owner);
        $named = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->owner);

        self::assertEqualsCanonicalizing($this->itemIdsOf($named), $this->itemIdsOf($byItemIds));
        self::assertCount(count(array_unique($this->itemIdsOf($byItemIds))), $byItemIds);
    }

    #[Group('issue-2041')]
    public function testReadByItemIdsStopsAtTheSameNestingLimitAsTheFullHangarRead(): void
    {
        $this->office(self::OFFICE_A, self::STATION_A);
        $this->allowDivisions([2]);
        $fiveLevels = $this->chainFromHangar('five-levels', 4, self::PROJECT_CONTAINER_NAME, 'five');
        $this->chainFromHangar('six-levels', 5, 'Deep', 'six');
        $this->em->flush();

        $found = $this->finder->findVisibleContainersByItemIds(self::CORPORATION_ID, [$this->itemIdOf('five-levels-proj'), $this->itemIdOf('six-levels-proj')], $this->owner);

        self::assertEqualsCanonicalizing($fiveLevels, $this->itemIdsOf($found));
    }

    public function testContainerStockAddsTheContainersOfBothStationsAndTheOneInsideTheHangarBox(): void
    {
        $this->storeHangarOfTwoStations();
        $this->allowDivisions([2, 3]);
        $project = $this->projectUsingProjContainer();

        $stock = self::getContainer()->get(ProjectContainerService::class)->containerStockOf($project);

        self::assertNull($stock->unknownReason);
        $quantities = $stock->quantitiesByTypeId;
        ksort($quantities);
        self::assertSame([self::TRITANIUM_TYPE_ID => 150, self::PYERITE_TYPE_ID => 50, self::ZYDRINE_TYPE_ID => 7], $quantities);
        self::assertSame([], $stock->missingContainerNames);
    }

    public function testContainerReadingsByStationAddTheContainerOfStationAAndTheOneOfStationB(): void
    {
        $this->storeHangarOfTwoStations();
        $this->allowDivisions([2, 3]);
        $project = $this->projectUsingProjContainer();

        $readings = self::getContainer()->get(ProjectContainerReadings::class)->byStation($project);

        $quantitiesByStation = [];
        foreach ($readings as $reading) {
            $contents = [];
            foreach ($reading->contents ?? [] as $content) {
                \assert($content instanceof ProjectContainerContent);
                $contents[$content->typeId] = ($contents[$content->typeId] ?? 0) + $content->quantity;
            }
            ksort($contents);
            $quantitiesByStation[$reading->locationId] = $contents;
        }
        ksort($quantitiesByStation);

        self::assertSame(
            [
                self::STATION_A => [self::TRITANIUM_TYPE_ID => 120, self::PYERITE_TYPE_ID => 50, self::ZYDRINE_TYPE_ID => 7],
                self::STATION_B => [self::TRITANIUM_TYPE_ID => 30],
            ],
            $quantitiesByStation,
        );
    }

    public function testContainerFiveLevelsBelowTheHangarObjectIsFoundWithItsContentsAndSixLevelsIsNot(): void
    {
        $this->office(self::OFFICE_A, self::STATION_A);
        $this->allowDivisions([2]);
        $fiveLevels = $this->chainFromHangar('five-levels', 4, self::PROJECT_CONTAINER_NAME, 'five');
        $this->chainFromHangar('six-levels', 5, 'Deep', 'six');
        $this->em->flush();

        $found = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->owner);
        $notFound = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, ['Deep'], $this->owner);
        $full = $this->finder->findVisibleAssets(self::CORPORATION_ID, null, $this->owner);

        self::assertEqualsCanonicalizing($fiveLevels, $this->itemIdsOf($found));
        self::assertSame([], $notFound);
        self::assertNotContains($this->itemIdOf('five-content'), $this->itemIdsOf($full));
        self::assertContains($this->itemIdOf('five-levels-proj'), $this->itemIdsOf($full));
        self::assertNotContains($this->itemIdOf('six-levels-proj'), $this->itemIdsOf($full));
    }

    public function testParentLookupsAreBoundedByTheNestingLimitWhateverTheDepthOfTheContainer(): void
    {
        $this->office(self::OFFICE_A, self::STATION_A);
        $this->allowDivisions([2]);
        $this->chainFromHangar('six-levels', 7, self::PROJECT_CONTAINER_NAME, 'six');
        $this->em->flush();

        $found = null;
        $queries = $this->sqlExecutedDuring(function () use (&$found): void {
            $found = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->owner);
        });

        self::assertSame([], $found);
        self::assertCount(CachedAssetRepository::MAX_CONTAINER_DEPTH, $this->queriesMatching($queries, '/cached_assets.*item_id IN/is'));
        self::assertCount(1, $this->queriesMatching($queries, '/cached_assets.*btrim/is'));
    }

    private function projectUsingProjContainer(): IndustryProject
    {
        $project = (new IndustryProject($this->em->getReference(User::class, $this->owner->getId())))
            ->rename('Hull run')
            ->declareContainers([self::PROJECT_CONTAINER_NAME]);
        $this->em->persist($project);
        $this->flushAndClear();

        $reloaded = $this->em->find(IndustryProject::class, $project->getId());
        \assert($reloaded instanceof IndustryProject);

        return $reloaded;
    }

    private function namedSubsetOf(array $full): array
    {
        $byItemId = [];
        $childrenByLocation = [];
        foreach ($full as $asset) {
            $byItemId[$asset->getItemId()] = $asset;
            $childrenByLocation[$asset->getLocationId()][] = $asset;
        }

        $subset = [];
        foreach ($full as $asset) {
            if (null === $asset->getItemName() || 'proj' !== IndustryProjectContainer::keyOf($asset->getItemName())) {
                continue;
            }
            $subset[$asset->getItemId()] = true;
            for ($parent = $byItemId[$asset->getLocationId()] ?? null; null !== $parent; $parent = $byItemId[$parent->getLocationId()] ?? null) {
                $subset[$parent->getItemId()] = true;
            }
            $pending = [$asset->getItemId()];
            while ([] !== $pending) {
                foreach ($childrenByLocation[array_pop($pending)] ?? [] as $child) {
                    if (!isset($subset[$child->getItemId()])) {
                        $subset[$child->getItemId()] = true;
                        $pending[] = $child->getItemId();
                    }
                }
            }
        }

        return array_keys($subset);
    }

    private function storeHangarOfTwoStations(): void
    {
        $this->office(self::OFFICE_A, self::STATION_A);
        $this->office(self::OFFICE_B, self::STATION_B);

        $projA = $this->corporationAsset('proj-a', self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_A, 'CorpSAG2', 'Proj');
        $this->corporationAsset('proj-a-tritanium', self::TRITANIUM_TYPE_ID, 100, $projA, 'Unlocked');
        $this->corporationAsset('proj-a-pyerite', self::PYERITE_TYPE_ID, 50, $projA, 'Unlocked');
        $sub = $this->corporationAsset('sub', self::STATION_CONTAINER_TYPE_ID, 1, $projA, 'Unlocked', 'Sub');
        $this->corporationAsset('sub-tritanium', self::TRITANIUM_TYPE_ID, 20, $sub, 'Unlocked');

        $projB = $this->corporationAsset('proj-b', self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_B, 'CorpSAG3', ' PROJ ');
        $this->corporationAsset('proj-b-tritanium', self::TRITANIUM_TYPE_ID, 30, $projB, 'Unlocked');

        $box = $this->corporationAsset('box', self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_A, 'CorpSAG2', 'Box');
        $projInBox = $this->corporationAsset('proj-in-box', self::STATION_CONTAINER_TYPE_ID, 1, $box, 'Unlocked', 'proj');
        $this->corporationAsset('proj-in-box-zydrine', self::ZYDRINE_TYPE_ID, 7, $projInBox, 'Unlocked');

        $other = $this->corporationAsset('other', self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_A, 'CorpSAG2', 'Other');
        $this->corporationAsset('other-mexallon', self::MEXALLON_TYPE_ID, 999, $other, 'Unlocked');

        $hidden = $this->corporationAsset('proj-hidden', self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_A, 'CorpSAG5', 'Proj');
        $this->corporationAsset('proj-hidden-megacyte', self::MEGACYTE_TYPE_ID, 999, $hidden, 'Unlocked');

        $foreign = $this->corporationAsset('proj-foreign', self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_A, 'CorpSAG2', 'Proj', self::OTHER_CORPORATION_ID);
        $this->corporationAsset('proj-foreign-isogen', self::ISOGEN_TYPE_ID, 888, $foreign, 'Unlocked', null, self::OTHER_CORPORATION_ID);
        $this->em->flush();
    }

    private function chainFromHangar(string $prefix, int $containersBelowHangarObject, string $projectName, string $contentLabel): array
    {
        $itemIds = [];
        $parent = $this->corporationAsset($prefix.'-hangar-object', self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_A, 'CorpSAG2', 'Hangar object '.$prefix);
        $itemIds[] = $parent;
        for ($level = 1; $level <= $containersBelowHangarObject; ++$level) {
            $parent = $this->corporationAsset($prefix.'-level-'.$level, self::STATION_CONTAINER_TYPE_ID, 1, $parent, 'Unlocked', 'Level '.$level.' '.$prefix);
            $itemIds[] = $parent;
        }
        $project = $this->corporationAsset($prefix.'-proj', self::STATION_CONTAINER_TYPE_ID, 1, $parent, 'Unlocked', $projectName);
        $itemIds[] = $project;
        $this->corporationAsset($contentLabel.'-content', self::TRITANIUM_TYPE_ID, 1, $project, 'Unlocked');

        return $itemIds;
    }

    private function office(int $officeItemId, int $stationId): void
    {
        $this->em->persist($this->cachedAsset($officeItemId, self::OFFICE_TYPE_ID, 1, $stationId, 'station', 'OfficeFolder', null, self::CORPORATION_ID));
    }

    private function corporationAsset(string $label, int $typeId, int $quantity, int $locationId, string $flag, ?string $name = null, int $corporationId = self::CORPORATION_ID): int
    {
        $asset = $this->cachedAsset(self::$nextItemId++, $typeId, $quantity, $locationId, 'item', $flag, $name, $corporationId);
        $this->em->persist($asset);
        $this->itemIdsByLabel[$label] = $asset->getItemId();

        return $asset->getItemId();
    }

    private function itemIdOf(string $label): int
    {
        return $this->itemIdsByLabel[$label];
    }

    private function cachedAsset(int $itemId, int $typeId, int $quantity, int $locationId, string $locationType, string $flag, ?string $name, int $corporationId): CachedAsset
    {
        return (new CachedAsset())
            ->setItemId($itemId)
            ->setTypeId($typeId)
            ->setTypeName('Type '.$typeId)
            ->setQuantity($quantity)
            ->setLocationId($locationId)
            ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
            ->setLocationType($locationType)
            ->setLocationFlag($flag)
            ->setItemName($name)
            ->setSolarSystemId(30_000_142)
            ->setSolarSystemName('Jita')
            ->setCorporationId($corporationId)
            ->setIsCorporationAsset(true);
    }

    private function allowDivisions(array $divisionNumbers): void
    {
        $this->em->persist((new CorpAssetVisibility())
            ->setCorporationId(self::CORPORATION_ID)
            ->setVisibleDivisions($divisionNumbers)
            ->setConfiguredBy($this->owner));
        $this->em->flush();
    }

    private function createCorporationMember(): User
    {
        $character = $this->createCharacter(name: 'Project Owner');
        $user = $character->getUser();
        \assert($user instanceof User);
        $user->setMainCharacter($character);
        $token = (new EveToken())
            ->setAccessToken('access-token')
            ->setRefreshTokenEncrypted('encrypted-refresh-token')
            ->setAccessTokenExpiresAt(new \DateTimeImmutable('+20 minutes'))
            ->setScopes(['esi-assets.read_corporation_assets.v1', 'esi-characters.read_corporation_roles.v1']);
        $character->setEveToken($token);
        $this->em->persist($token);
        $this->em->flush();

        return $user;
    }

    private function itemIdsOf(array $assets): array
    {
        return array_map(static fn (CachedAsset $asset): int => $asset->getItemId(), $assets);
    }
}
