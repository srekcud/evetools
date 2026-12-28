<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Industry\Project;

use App\Entity\CachedAsset;
use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Entity\CorpAssetVisibility;
use App\Entity\EveToken;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\User;
use App\Service\Assets\VisibleCorporationAssetsFinder;
use App\Service\ESI\EsiClient;
use App\Service\Industry\Project\ProjectContainerService;
use App\Service\Industry\Project\ProjectJobLocationResolver;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1861')]
final class ProjectJobLocationTargetedReadTest extends IntegrationTestCase
{
    use RecordsSqlQueries;

    private const int CORPORATION_ID = 98_000_001;
    private const int OTHER_CORPORATION_ID = 98_186_103;
    private const int STATION_A = 60_003_760;
    private const int OFFICE_A = 1_186_100_000_001;
    private const int OFFICE_TYPE_ID = 27;
    private const int STATION_CONTAINER_TYPE_ID = 17_366;
    private const int TRITANIUM_TYPE_ID = 34;
    private const string FULL_HANGAR_QUERY = '/cached_assets.*location_flag IN/is';
    private const string PROJECT_CONTAINER_NAME = 'Proj';

    private static int $nextItemId = 1_186_100_100_000;
    private static int $nextJobId = 186_100_000;

    private User $owner;
    private Character $pilot;
    private array $itemIdsByLabel = [];

    protected function setUp(): void
    {
        parent::setUp();
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturn(['roles' => ['Director']]);
        self::getContainer()->set(EsiClient::class, $esiClient);
        $this->owner = $this->createCorporationMember();
    }

    public function testEveryJobLocationKeepsTheSideItHadWithTheFullHangarRead(): void
    {
        $this->storeHangar();
        $this->allowDivisions([2]);
        $project = $this->projectUsingContainer([self::PROJECT_CONTAINER_NAME]);
        $labels = ['proj', 'sub', 'spare', 'spare-inner', 'four-levels', 'five-levels', 'hidden', 'office', 'foreign'];

        $sides = $this->blueprintSidesOf($project, $labels);

        self::assertSame(
            [
                'proj' => ['container', 'Proj', 'inside', null],
                'sub' => ['container', 'Sub', 'inside', null],
                'spare' => ['container', 'Spare', 'outside', null],
                'spare-inner' => ['container', 'Spare inner', 'outside', null],
                'four-levels' => ['container', 'Level 4', 'outside', null],
                'five-levels' => ['container', 'Level 5', 'outside', null],
                'hidden' => ['container', 'Hidden', 'outside', null],
                'office' => ['hangar', 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', 'outside', null],
                'foreign' => [null, null, 'unknown', 'location_unresolved'],
            ],
            $sides,
        );
    }

    public function testJobLocationsAreNamedWithoutReadingTheWholeHangar(): void
    {
        $this->storeHangar();
        $this->allowDivisions([2]);
        $project = $this->projectUsingContainer([self::PROJECT_CONTAINER_NAME]);

        $queries = $this->sqlExecutedDuring(fn (): array => $this->blueprintSidesOf($project, ['proj', 'spare']));

        self::assertSame([], $this->queriesMatching($queries, self::FULL_HANGAR_QUERY));
    }

    public function testScopeWithoutContainerNameStillNamesAVisibleJobLocationWithoutReadingTheWholeHangar(): void
    {
        $this->storeHangar();
        $this->allowDivisions([2]);
        $project = $this->projectUsingContainer([]);

        $sides = [];
        $queries = $this->sqlExecutedDuring(function () use ($project, &$sides): void {
            $sides = $this->blueprintSidesOf($project, ['spare']);
        });

        self::assertSame(['spare' => ['container', 'Spare', 'unknown', 'no_container_name']], $sides);
        self::assertSame([], $this->queriesMatching($queries, self::FULL_HANGAR_QUERY));
    }

    public function testScopeHoldsForTheAskedItemsExactlyTheOnesTheFullHangarReadShows(): void
    {
        $this->storeHangar();
        $this->allowDivisions([2]);
        $project = $this->projectUsingContainer([self::PROJECT_CONTAINER_NAME]);
        $finder = self::getContainer()->get(VisibleCorporationAssetsFinder::class);
        $full = array_map(static fn (CachedAsset $asset): int => $asset->getItemId(), $finder->findVisibleAssets(self::CORPORATION_ID, null, $this->owner));

        $scope = self::getContainer()->get(ProjectContainerService::class)->containerScopeOf($project, array_values($this->itemIdsByLabel));

        self::assertEqualsCanonicalizing($full, array_keys($scope->visibleAssetsByItemId));
        self::assertEqualsCanonicalizing(
            [$this->itemIdOf('proj'), $this->itemIdOf('proj-tritanium'), $this->itemIdOf('sub')],
            $scope->containerItemIds,
        );
    }

    private function storeHangar(): void
    {
        $this->office(self::OFFICE_A, self::STATION_A);
        $this->itemIdsByLabel['office'] = self::OFFICE_A;

        $proj = $this->corporationAsset('proj', self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_A, 'CorpSAG2', 'Proj');
        $this->corporationAsset('proj-tritanium', self::TRITANIUM_TYPE_ID, 100, $proj, 'Unlocked');
        $this->corporationAsset('sub', self::STATION_CONTAINER_TYPE_ID, 1, $proj, 'Unlocked', 'Sub');

        $spare = $this->corporationAsset('spare', self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_A, 'CorpSAG2', 'Spare');
        $this->corporationAsset('spare-inner', self::STATION_CONTAINER_TYPE_ID, 1, $spare, 'Unlocked', 'Spare inner');

        $parent = $this->corporationAsset('level-0', self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_A, 'CorpSAG2', 'Level 0');
        foreach ([1, 2, 3, 4, 5, 6] as $level) {
            $label = [4 => 'four-levels', 5 => 'five-levels'][$level] ?? 'level-'.$level;
            $parent = $this->corporationAsset($label, self::STATION_CONTAINER_TYPE_ID, 1, $parent, 'Unlocked', 'Level '.$level);
        }

        $this->corporationAsset('hidden', self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_A, 'CorpSAG5', 'Hidden');
        $this->corporationAsset('foreign', self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_A, 'CorpSAG2', 'Proj', self::OTHER_CORPORATION_ID);
        $this->em->flush();
    }

    private function blueprintSidesOf(IndustryProject $project, array $labels): array
    {
        $matches = [];
        $jobIdsByLabel = [];
        foreach ($labels as $label) {
            $jobId = self::$nextJobId++;
            $this->em->persist((new CachedIndustryJob())
                ->setCharacter($this->em->getReference(Character::class, $this->pilot->getId()))
                ->setJobId($jobId)
                ->setActivityId(1)
                ->setBlueprintTypeId(1)
                ->setRuns(1)
                ->setStatus('active')
                ->setStartDate(new \DateTimeImmutable('-1 hour'))
                ->setEndDate(new \DateTimeImmutable('+1 hour'))
                ->setCachedAt(new \DateTimeImmutable())
                ->setBlueprintLocationId($this->itemIdOf($label)));
            $matches[] = (new IndustryProjectJobMatch())->setEsiJobId($jobId);
            $jobIdsByLabel[$label] = $jobId;
        }
        $this->em->flush();

        $locations = self::getContainer()->get(ProjectJobLocationResolver::class)->locationsOf($project, $matches);

        $sides = [];
        foreach ($jobIdsByLabel as $label => $jobId) {
            $side = $locations[$jobId]['blueprint'];
            $sides[$label] = [$side['kind'], $side['name'], $side['status'], $side['unknownReason']];
        }

        return $sides;
    }

    private function projectUsingContainer(array $containerNames): IndustryProject
    {
        $project = (new IndustryProject())
            ->setOwner($this->em->getReference(User::class, $this->owner->getId()))
            ->setName('Hull run')
            ->setContainerNames($containerNames);
        $this->em->persist($project);
        $this->flushAndClear();

        $reloaded = $this->em->find(IndustryProject::class, $project->getId());
        \assert($reloaded instanceof IndustryProject);

        return $reloaded;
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
        $this->pilot = $character;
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
}
