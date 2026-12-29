<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Constant\EveConstants;
use App\Entity\CachedAsset;
use App\Entity\CorpAssetVisibility;
use App\Entity\EveToken;
use App\Entity\IndustryProject;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Service\ESI\CharacterLocationReader;
use App\Service\ESI\EsiClient;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1569')]
final class ProjectContainersReadQueryCountApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use RecordsSqlQueries;

    private const string NAMED_READ_PATTERN = '/cached_assets.*btrim/is';
    private const string HANGAR_READ_PATTERN = '/cached_assets.*location_flag IN/is';
    private const string OVERVIEW_URI = '/api/industry/projects/overview';
    private const int STATION = 60_003_760;
    private const int OFFICE_ITEM_ID = 1_156_900_000_001;
    private const int PROJECT_CONTAINER_ITEM_ID = 1_156_900_000_002;
    private const int STATION_CONTAINER_TYPE_ID = 17_366;
    private const int OFFICE_TYPE_ID = 27;
    private const int PYERITE_TYPE_ID = 35;
    private const int ZYDRINE_TYPE_ID = 39;
    private const int NOISE_CONTAINERS = 30;
    private const int NOISE_ITEMS_PER_CONTAINER = 10;
    private const int FIRST_NOISE_ITEM_ID = 1_156_900_100_000;

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $reader = $this->createStub(CharacterLocationReader::class);
        $reader->method('read')->willReturn(null);
        self::getContainer()->set(CharacterLocationReader::class, $reader);
        $this->connectDirectorOfTheOwnerCorporation();
        $this->em->persist((new CorpAssetVisibility())->setCorporationId(self::OWNER_CORPORATION_ID)->setVisibleDivisions([2])->setConfiguredBy($this->owner));
        $this->corporationAsset(self::OFFICE_ITEM_ID, self::OFFICE_TYPE_ID, 1, self::STATION, 'station', EveConstants::OFFICE_LOCATION_FLAG, null);
        $this->corporationAsset(self::PROJECT_CONTAINER_ITEM_ID, self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_ITEM_ID, 'item', 'CorpSAG2', self::CONTAINER_NAME);
        $this->corporationAsset(1_156_900_000_003, self::TRITANIUM_TYPE_ID, 50_000, self::PROJECT_CONTAINER_ITEM_ID, 'item', 'Unlocked', null, 'Tritanium');
        $this->corporationAsset(1_156_900_000_004, self::PYERITE_TYPE_ID, 10, self::PROJECT_CONTAINER_ITEM_ID, 'item', 'Unlocked', null, 'Pyerite');
        $this->addNoiseContainers();
        $this->em->flush();
    }

    public function testStationQuantitiesReadOnlyTheNamedContainersAndNoHangar(): void
    {
        $queries = $this->queriesOfRead($this->projectUri($this->ishtarBatch).'/station-quantities');

        self::assertCount(1, $this->queriesMatching($queries, self::NAMED_READ_PATTERN));
        self::assertCount(0, $this->queriesMatching($queries, self::HANGAR_READ_PATTERN));
    }

    public function testTransportLegsReadTheNamedContainersOnceAndNoHangar(): void
    {
        $queries = $this->queriesOfRead($this->projectUri($this->ishtarBatch).'/transport-legs');

        self::assertCount(1, $this->queriesMatching($queries, self::NAMED_READ_PATTERN));
        self::assertCount(0, $this->queriesMatching($queries, self::HANGAR_READ_PATTERN));
    }

    public function testWorkStationsNeverReadTheHangarNorMoreThanOneNamedRead(): void
    {
        $queries = $this->queriesOfRead($this->projectUri($this->ishtarBatch).'/work-stations');

        self::assertLessThanOrEqual(1, count($this->queriesMatching($queries, self::NAMED_READ_PATTERN)));
        self::assertCount(0, $this->queriesMatching($queries, self::HANGAR_READ_PATTERN));
    }

    public function testSourcingDecisionsNeverReadTheHangarNorMoreThanOneNamedRead(): void
    {
        $queries = $this->queriesOfRead($this->projectUri($this->ishtarBatch).'/sourcing-decisions');

        self::assertLessThanOrEqual(1, count($this->queriesMatching($queries, self::NAMED_READ_PATTERN)));
        self::assertCount(0, $this->queriesMatching($queries, self::HANGAR_READ_PATTERN));
    }

    public function testTwoSuccessiveRequestsEachReadTheNamedContainersAgain(): void
    {
        $uri = $this->projectUri($this->ishtarBatch).'/station-quantities';

        $firstQueries = $this->queriesOfRead($uri);
        $secondQueries = $this->queriesOfRead($uri);

        self::assertCount(1, $this->queriesMatching($firstQueries, self::NAMED_READ_PATTERN));
        self::assertCount(1, $this->queriesMatching($secondQueries, self::NAMED_READ_PATTERN));
    }

    public function testOverviewOfThreeProjectsOfTheSameOwnerReadsTheNamedContainersOnce(): void
    {
        $this->addProjectOwnedBy($this->owner, 'Second Ishtar batch');
        $this->addProjectOwnedBy($this->owner, 'Third Ishtar batch');
        $this->em->flush();

        $queries = $this->queriesOfRead(self::OVERVIEW_URI);

        self::assertCount(1, $this->queriesMatching($queries, self::NAMED_READ_PATTERN));
        self::assertCount(0, $this->queriesMatching($queries, self::HANGAR_READ_PATTERN));
    }

    public function testOverviewOfProjectsOfTwoOwnersOfTheCorporationReadsTheNamedContainersOncePerOwner(): void
    {
        $project = $this->addProjectOwnedBy($this->ownerCorpmate, 'Corpmate Ishtar batch');
        $this->em->flush();

        $queries = $this->queriesOfRead(self::OVERVIEW_URI);

        self::assertCount(2, $this->queriesMatching($queries, self::NAMED_READ_PATTERN));
        self::assertCount(0, $this->queriesMatching($queries, self::HANGAR_READ_PATTERN));
    }

    public function testContainerReadingsHydrateOnlyTheContainerItsContentsAndTheOffice(): void
    {
        $this->queriesOfRead($this->projectUri($this->ishtarBatch).'/container-readings');

        $hydrated = $this->em->getUnitOfWork()->getIdentityMap()[CachedAsset::class] ?? [];
        self::assertLessThanOrEqual(6, count($hydrated));
        self::assertSame(
            [
                [self::CONTAINER_NAME, null, 'known', null],
            ],
            array_map(static fn (array $reading): array => [$reading['containerName'], $reading['locationId'], $reading['status'], $reading['unknownReason']], $this->responseJson()),
        );
    }

    private function addProjectOwnedBy(User $projectOwner, string $name): IndustryProject
    {
        $project = (new IndustryProject())->setOwner($projectOwner)->setName($name)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $project->setContainerNames([self::CONTAINER_NAME]);
        $this->em->persist($project);
        $this->addMembership($project, $projectOwner, ParticipantRole::Owner, ParticipantStatus::Accepted);
        if ($projectOwner !== $this->owner) {
            $this->addMembership($project, $this->owner, ParticipantRole::Member, ParticipantStatus::Accepted);
        }
        $this->addMaterialLine($project, self::TRITANIUM_TYPE_ID, 'Tritanium', 1_000, 4.0);

        return $project;
    }

    private function queriesOfRead(string $uri): array
    {
        $this->em->clear();
        $this->actAs($this->owner);
        $queries = $this->sqlExecutedDuring(fn () => $this->request('GET', $uri));
        self::assertResponseStatusCodeSame(200);

        return $queries;
    }

    private function addNoiseContainers(): void
    {
        $itemId = self::FIRST_NOISE_ITEM_ID;
        for ($container = 0; $container < self::NOISE_CONTAINERS; ++$container) {
            $containerItemId = $itemId++;
            $this->corporationAsset($containerItemId, self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_ITEM_ID, 'item', 'CorpSAG2', 'Noise '.$container);
            for ($item = 0; $item < self::NOISE_ITEMS_PER_CONTAINER; ++$item) {
                $this->corporationAsset($itemId++, self::ZYDRINE_TYPE_ID, 900 + $item, $containerItemId, 'item', 'Unlocked', null, 'Zydrine');
            }
        }
    }

    private function connectDirectorOfTheOwnerCorporation(): void
    {
        $token = (new EveToken())
            ->setAccessToken('access-token')
            ->setRefreshTokenEncrypted('encrypted-refresh-token')
            ->setAccessTokenExpiresAt(new \DateTimeImmutable('+20 minutes'))
            ->setScopes([EveConstants::CORPORATION_ASSETS_SCOPE, EveConstants::CORPORATION_ROLES_SCOPE]);
        $this->owner->getMainCharacter()?->setEveToken($token);
        $this->em->persist($token);
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturn(['roles' => ['Director']]);
        self::getContainer()->set(EsiClient::class, $esiClient);
    }

    private function corporationAsset(int $itemId, int $typeId, int $quantity, int $locationId, string $locationType, ?string $locationFlag, ?string $itemName, ?string $typeName = null): void
    {
        $this->em->persist(
            (new CachedAsset())
                ->setItemId($itemId)
                ->setTypeId($typeId)
                ->setTypeName($typeName)
                ->setQuantity($quantity)
                ->setLocationId($locationId)
                ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
                ->setLocationType($locationType)
                ->setLocationFlag($locationFlag)
                ->setItemName($itemName)
                ->setCorporationId(self::OWNER_CORPORATION_ID)
                ->setIsCorporationAsset(true),
        );
    }
}
