<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Stock;

use App\Entity\Character;
use App\Entity\User;
use App\Service\Industry\Stock\AssetsReadState;
use App\Service\Industry\Stock\PersonalStockContainerContents;
use App\Service\Industry\Stock\PersonalStockContainerReading;
use App\Service\Industry\Stock\PersonalStockReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(PersonalStockReader::class)]
#[Group('issue-1324')]
final class PersonalStockReaderTest extends TestCase
{
    use StagesCorporationAssets;

    private const int STATION_JITA = 100;
    private const int STATION_AMARR = 200;
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int ZYDRINE = 39;
    private const string PERSO_A = 'Perso A';
    private const string PERSO_B = 'Perso B';
    private const int STALE_HOURS = 49;
    private const int FRESH_HOURS = 47;
    private const int HANGAR_TRITANIUM = 10;

    private User $user;
    private int $officeAtJita;
    private int $officeAtAmarr;

    protected function setUp(): void
    {
        $this->stageCorporationAssets();
        $this->connectDirector();
        $this->user = $this->userInTheCorporation();
        $this->officeAtJita = $this->cacheOffice(self::STATION_JITA, 'Jita IV', 'Jita');
        $this->officeAtAmarr = $this->cacheOffice(self::STATION_AMARR, 'Amarr VIII', 'Amarr');
        $this->hangarQuantities = [self::TRITANIUM => self::HANGAR_TRITANIUM];
        $this->hangarLocations = [self::TRITANIUM => self::jitaHangarLocation(self::HANGAR_TRITANIUM)];
    }

    #[Group('issue-2005')]
    public function testACharacterNeverSyncedGivesTheNeverSyncedState(): void
    {
        $stock = $this->personalStockReader->of($this->user);

        self::assertSame(AssetsReadState::NeverSynced, $stock->assetsReadState);
    }

    #[Group('issue-2005')]
    public function testACharacterSyncedWithinTheThresholdGivesTheOkState(): void
    {
        $this->user->getMainCharacter()->setLastSyncAt(new \DateTimeImmutable('-'.self::FRESH_HOURS.' hours'));

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame(AssetsReadState::Ok, $stock->assetsReadState);
    }

    #[Group('issue-2005')]
    public function testACharacterSyncedBeyondTheThresholdGivesTheStaleState(): void
    {
        $this->user->getMainCharacter()->setLastSyncAt(new \DateTimeImmutable('-'.self::STALE_HOURS.' hours'));

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame(AssetsReadState::Stale, $stock->assetsReadState);
    }

    #[Group('issue-2005')]
    public function testWithSeveralCharactersAFreshAndAStaleOneGiveTheStaleStateWorstWins(): void
    {
        $this->user->getMainCharacter()->setLastSyncAt(new \DateTimeImmutable('-'.self::FRESH_HOURS.' hours'));
        $this->addCharacterSyncedAt(new \DateTimeImmutable('-'.self::STALE_HOURS.' hours'));

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame(AssetsReadState::Stale, $stock->assetsReadState);
    }

    #[Group('issue-2005')]
    public function testWithSeveralCharactersAStaleAndANeverSyncedOneGiveTheNeverSyncedStateWorstWins(): void
    {
        $this->user->getMainCharacter()->setLastSyncAt(new \DateTimeImmutable('-'.self::STALE_HOURS.' hours'));
        $this->addCharacterSyncedAt(null);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame(AssetsReadState::NeverSynced, $stock->assetsReadState);
    }

    #[Group('issue-2005')]
    public function testWithSeveralFreshCharactersTheStateIsOk(): void
    {
        $this->user->getMainCharacter()->setLastSyncAt(new \DateTimeImmutable('-'.self::FRESH_HOURS.' hours'));
        $this->addCharacterSyncedAt(new \DateTimeImmutable('-'.self::FRESH_HOURS.' hours'));

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame(AssetsReadState::Ok, $stock->assetsReadState);
    }

    #[Group('issue-2005')]
    public function testTheStateDoesNotChangeAnyQuantity(): void
    {
        $this->user->getMainCharacter()->setLastSyncAt(new \DateTimeImmutable('-'.self::STALE_HOURS.' hours'));

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([self::TRITANIUM => self::HANGAR_TRITANIUM], $stock->quantitiesByTypeId);
    }

    #[Group('issue-2067')]
    public function testThePersonalAssetsAreScannedOnceInsteadOfTwice(): void
    {
        $this->personalStockReader->of($this->user);

        self::assertSame(['aggregated' => [], 'locations' => 1], ['aggregated' => $this->requestedAssetSafetyExclusions, 'locations' => $this->locationReads]);
    }

    #[Group('issue-2067')]
    public function testTheTotalOfATypeIsTheSumOfItsLocations(): void
    {
        $this->hangarQuantities = [];
        $this->hangarLocations = [self::TRITANIUM => [
            'total' => 7,
            'locations' => [
                ['locationId' => self::STATION_AMARR, 'locationName' => 'Amarr VIII', 'systemName' => 'Amarr', 'quantity' => 4],
                ['locationId' => self::STATION_JITA, 'locationName' => 'Jita IV', 'systemName' => 'Jita', 'quantity' => 3],
            ],
        ]];

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([self::TRITANIUM => 7], $stock->quantitiesByTypeId);
    }

    public function testWithoutDeclaredContainerTheStockIsTheHangarsAlone(): void
    {
        $this->cacheContainer(self::PERSO_A, $this->officeAtJita);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([self::TRITANIUM => 10], $stock->quantitiesByTypeId);
        self::assertSame([self::TRITANIUM => self::jitaHangarLocation(10)], $stock->locationsByTypeId);
        self::assertSame([], $stock->containers);
        self::assertNull($stock->unknownReason());
    }

    public function testKnownDeclaredContainerAddsItsContentsToTheHangarQuantities(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->cacheItem(self::TRITANIUM, 5, $persoA, 'Tritanium');
        $this->cacheItem(self::PYERITE, 2, $persoA, 'Pyerite');
        $declaration = $this->declareContainer($this->user, self::PERSO_A, $persoA);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([self::TRITANIUM => 15, self::PYERITE => 2], $this->sortedByTypeId($stock->quantitiesByTypeId));
        $reading = $this->soleReading($stock->containers);
        self::assertSame(
            [$declaration->getId()->toRfc4122(), $persoA, self::PERSO_A, 'Division 2', self::STATION_JITA, 'Jita IV', PersonalStockContainerReading::STATUS_KNOWN, null, 2],
            [$reading->id, $reading->itemId, $reading->name, $reading->divisionName, $reading->stationId, $reading->stationName, $reading->status, $reading->unknownReason, $reading->itemCount],
        );
        self::assertNull($stock->unknownReason());
    }

    #[Group('issue-2041')]
    public function testDeclaredContainersAreReadWithoutLoadingTheWholeCorporationHangar(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->cacheItem(self::TRITANIUM, 5, $persoA, 'Tritanium');
        $box = $this->cacheContainer('Corp box', $this->officeAtAmarr);
        $persoB = $this->cacheItem(self::PYERITE, 1, $box, 'Station Container', self::PERSO_B);
        $this->cacheItem(self::ZYDRINE, 3, $persoB, 'Zydrine');
        $this->declareContainer($this->user, self::PERSO_A, $persoA);
        $this->declareContainer($this->user, self::PERSO_B, $persoB);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame(0, $this->hangarReads);
        self::assertSame([self::TRITANIUM => 15, self::ZYDRINE => 3], $this->sortedByTypeId($stock->quantitiesByTypeId));
        self::assertSame([self::STATION_JITA, self::STATION_AMARR], array_map(static fn (PersonalStockContainerReading $reading): ?int => $reading->stationId, $stock->containers));
    }

    public function testCorporationStockOutsideTheDeclaredContainerIsNotMyStock(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->cacheItem(self::TRITANIUM, 5, $persoA, 'Tritanium');
        $this->cacheItem(self::PYERITE, 2, $persoA, 'Pyerite');
        $this->cacheItem(self::ZYDRINE, 50, $this->officeAtJita, 'Zydrine', null, 'CorpSAG2');
        $this->declareContainer($this->user, self::PERSO_A, $persoA);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([self::TRITANIUM => 15, self::PYERITE => 2], $this->sortedByTypeId($stock->quantitiesByTypeId));
        self::assertArrayNotHasKey(self::ZYDRINE, $stock->quantitiesByTypeId);
        self::assertArrayNotHasKey(self::ZYDRINE, $stock->locationsByTypeId);
    }

    public function testSubContainerContentsCountButTheSubContainerIsNotAnArticle(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $bulk = $this->cacheContainer('Vrac', $persoA, 'Unlocked');
        $this->cacheItem(self::PYERITE, 3, $bulk, 'Pyerite');
        $this->declareContainer($this->user, self::PERSO_A, $persoA);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([self::TRITANIUM => 10, self::PYERITE => 3], $this->sortedByTypeId($stock->quantitiesByTypeId));
        self::assertArrayNotHasKey(self::STAGED_CONTAINER_TYPE_ID, $stock->quantitiesByTypeId);
        self::assertSame(1, $this->soleReading($stock->containers)->itemCount);
    }

    public function testHangarAndContainerQuantitiesAtTheSameStationAreOneLocation(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->cacheItem(self::TRITANIUM, 5, $persoA, 'Tritanium');
        $this->declareContainer($this->user, self::PERSO_A, $persoA);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([self::TRITANIUM => self::jitaHangarLocation(15)], $stock->locationsByTypeId);
    }

    public function testLocationsStaySortedByDescendingQuantityOnceTheContainerIsMerged(): void
    {
        $this->hangarLocations = [self::TRITANIUM => [
            'total' => 7,
            'locations' => [
                ['locationId' => self::STATION_AMARR, 'locationName' => 'Amarr VIII', 'systemName' => 'Amarr', 'quantity' => 4],
                ['locationId' => self::STATION_JITA, 'locationName' => 'Jita IV', 'systemName' => 'Jita', 'quantity' => 3],
            ],
        ]];
        $this->hangarQuantities = [self::TRITANIUM => 7];
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->cacheItem(self::TRITANIUM, 5, $persoA, 'Tritanium');
        $this->declareContainer($this->user, self::PERSO_A, $persoA);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame(12, $stock->locationsByTypeId[self::TRITANIUM]['total']);
        self::assertSame(
            [[self::STATION_JITA, 'Jita IV', 'Jita', 8], [self::STATION_AMARR, 'Amarr VIII', 'Amarr', 4]],
            array_map(
                static fn (array $location): array => [$location['locationId'], $location['locationName'], $location['systemName'], $location['quantity']],
                $stock->locationsByTypeId[self::TRITANIUM]['locations'],
            ),
        );
    }

    public function testContainerContentsOfATypeAbsentFromTheHangarsGetTheirOwnLocation(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtAmarr);
        $this->cacheItem(self::PYERITE, 2, $persoA, 'Pyerite');
        $this->declareContainer($this->user, self::PERSO_A, $persoA, 'Division 2', self::STATION_AMARR, 'Amarr VIII');

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame(
            [self::PYERITE => ['total' => 2, 'locations' => [['locationId' => self::STATION_AMARR, 'locationName' => 'Amarr VIII', 'systemName' => 'Amarr', 'quantity' => 2]]]],
            array_intersect_key($stock->locationsByTypeId, [self::PYERITE => true]),
        );
    }

    public function testEmptyDeclaredContainerIsKnownWithNoContent(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->declareContainer($this->user, self::PERSO_A, $persoA);

        $stock = $this->personalStockReader->of($this->user);

        $reading = $this->soleReading($stock->containers);
        self::assertSame([PersonalStockContainerReading::STATUS_KNOWN, null, 0], [$reading->status, $reading->unknownReason, $reading->itemCount]);
        self::assertSame([self::TRITANIUM => 10], $stock->quantitiesByTypeId);
        self::assertNull($stock->unknownReason());
    }

    public function testRenamedContainerIsReadByItemIdAndShownUnderItsCurrentName(): void
    {
        $persoA = $this->cacheContainer('Perso A renamed', $this->officeAtJita);
        $this->cacheItem(self::PYERITE, 2, $persoA, 'Pyerite');
        $this->declareContainer($this->user, self::PERSO_A, $persoA);

        $stock = $this->personalStockReader->of($this->user);

        $reading = $this->soleReading($stock->containers);
        self::assertSame([PersonalStockContainerReading::STATUS_KNOWN, 'Perso A renamed'], [$reading->status, $reading->name]);
        self::assertSame(2, $stock->quantitiesByTypeId[self::PYERITE]);
    }

    public function testContainerRemovedFromTheAssetsIsNotFoundAndNeverCountsAsZero(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->cacheItem(self::PYERITE, 2, $persoA, 'Pyerite');
        $declaration = $this->declareContainer($this->user, self::PERSO_A, $persoA);
        $this->removeFromAssets($persoA);

        $stock = $this->personalStockReader->of($this->user);

        $reading = $this->soleReading($stock->containers);
        self::assertSame(
            [$declaration->getId()->toRfc4122(), $persoA, self::PERSO_A, 'Division 2', self::STATION_JITA, 'Jita IV', PersonalStockContainerReading::STATUS_UNKNOWN, 'container_not_found', null],
            [$reading->id, $reading->itemId, $reading->name, $reading->divisionName, $reading->stationId, $reading->stationName, $reading->status, $reading->unknownReason, $reading->itemCount],
        );
        self::assertSame([self::TRITANIUM => 10], $stock->quantitiesByTypeId);
        self::assertSame([self::TRITANIUM => self::jitaHangarLocation(10)], $stock->locationsByTypeId);
        self::assertSame('container_not_found', $stock->unknownReason());
    }

    public function testContainerInADivisionTheUserCannotSeeIsReportedHidden(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita, 'CorpSAG5');
        $this->cacheItem(self::PYERITE, 2, $persoA, 'Pyerite');
        $this->declareContainer($this->user, self::PERSO_A, $persoA);

        $stock = $this->personalStockReader->of($this->user);

        $reading = $this->soleReading($stock->containers);
        self::assertSame([PersonalStockContainerReading::STATUS_UNKNOWN, 'container_in_hidden_division', null], [$reading->status, $reading->unknownReason, $reading->itemCount]);
        self::assertSame([self::TRITANIUM => 10], $stock->quantitiesByTypeId);
    }

    public function testCorporationAssetsOlderThan48HoursMakeTheContainerStaleEvenWhenFound(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->cacheItem(self::PYERITE, 2, $persoA, 'Pyerite');
        $this->declareContainer($this->user, self::PERSO_A, $persoA);
        $this->assetsSyncedAt = new \DateTimeImmutable('-'.self::STALE_HOURS.' hours');

        $stock = $this->personalStockReader->of($this->user);

        $reading = $this->soleReading($stock->containers);
        self::assertSame([PersonalStockContainerReading::STATUS_UNKNOWN, 'corporation_assets_stale', null], [$reading->status, $reading->unknownReason, $reading->itemCount]);
        self::assertSame([self::TRITANIUM => 10], $stock->quantitiesByTypeId);
    }

    public function testStalenessWinsOverAContainerInAHiddenDivision(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita, 'CorpSAG5');
        $this->declareContainer($this->user, self::PERSO_A, $persoA);
        $this->assetsSyncedAt = new \DateTimeImmutable('-'.self::STALE_HOURS.' hours');

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame('corporation_assets_stale', $this->soleReading($stock->containers)->unknownReason);
    }

    public function testContainerWhoseOfficeIsNotCachedHasAnUnresolvedStation(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, 1_132_499_999_999);
        $this->cacheItem(self::PYERITE, 2, $persoA, 'Pyerite');
        $this->declareContainer($this->user, self::PERSO_A, $persoA);

        $stock = $this->personalStockReader->of($this->user);

        $reading = $this->soleReading($stock->containers);
        self::assertSame([PersonalStockContainerReading::STATUS_UNKNOWN, 'station_unresolved', null], [$reading->status, $reading->unknownReason, $reading->itemCount]);
        self::assertSame([self::TRITANIUM => 10], $stock->quantitiesByTypeId);
    }

    public function testUserWithoutCorporationMakesTheContainerUnknown(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->declareContainer($this->user, self::PERSO_A, $persoA);

        $stock = $this->personalStockReader->of(new User());

        self::assertSame('owner_without_corporation', $stock->unknownReason());
    }

    public function testUserWithoutCorporationKeepsTheHangarQuantities(): void
    {
        $user = new User();
        $this->declareContainer($user, self::PERSO_A, $this->cacheContainer(self::PERSO_A, $this->officeAtJita));

        $stock = $this->personalStockReader->of($user);

        $reading = $this->soleReading($stock->containers);
        self::assertSame([PersonalStockContainerReading::STATUS_UNKNOWN, 'owner_without_corporation', null], [$reading->status, $reading->unknownReason, $reading->itemCount]);
        self::assertSame([self::TRITANIUM => 10], $stock->quantitiesByTypeId);
    }

    public function testCorporationWithoutConnectedDirectorMakesTheContainerUnknown(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->declareContainer($this->user, self::PERSO_A, $persoA);
        $this->membersByCorporationId = [];

        $stock = $this->personalStockReader->of($this->user);

        $reading = $this->soleReading($stock->containers);
        self::assertSame([PersonalStockContainerReading::STATUS_UNKNOWN, 'no_director', null], [$reading->status, $reading->unknownReason, $reading->itemCount]);
        self::assertSame([self::TRITANIUM => 10], $stock->quantitiesByTypeId);
    }

    public function testMissingDirectorWinsOverStaleCorporationAssets(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->declareContainer($this->user, self::PERSO_A, $persoA);
        $this->membersByCorporationId = [];
        $this->assetsSyncedAt = new \DateTimeImmutable('-'.self::STALE_HOURS.' hours');

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame('no_director', $stock->unknownReason());
    }

    public function testCorporationAssetsNeverSynchronizedMakeTheContainerUnknown(): void
    {
        $this->declareContainer($this->user, self::PERSO_A, 1_132_400_555_555);
        $this->cachedAssets = [];

        $stock = $this->personalStockReader->of($this->user);

        $reading = $this->soleReading($stock->containers);
        self::assertSame([PersonalStockContainerReading::STATUS_UNKNOWN, 'corporation_assets_not_synced', null], [$reading->status, $reading->unknownReason, $reading->itemCount]);
        self::assertSame([self::TRITANIUM => 10], $stock->quantitiesByTypeId);
    }

    public function testUserSeeingNoDivisionMakesTheContainerUnknown(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->declareContainer($this->user, self::PERSO_A, $persoA);
        $this->visibleDivisions = [];

        $stock = $this->personalStockReader->of($this->user);

        $reading = $this->soleReading($stock->containers);
        self::assertSame([PersonalStockContainerReading::STATUS_UNKNOWN, 'no_visible_division', null], [$reading->status, $reading->unknownReason, $reading->itemCount]);
        self::assertSame([self::TRITANIUM => 10], $stock->quantitiesByTypeId);
    }

    public function testContainerDeclaredInsideAnotherDeclaredContainerIsNotCountedTwice(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $persoB = $this->cacheContainer(self::PERSO_B, $persoA, 'Unlocked');
        $this->cacheItem(self::TRITANIUM, 5, $persoB, 'Tritanium');
        $this->cacheItem(self::PYERITE, 2, $persoA, 'Pyerite');
        $this->declareContainer($this->user, self::PERSO_A, $persoA);
        $this->declareContainer($this->user, self::PERSO_B, $persoB);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([self::TRITANIUM => 15, self::PYERITE => 2], $this->sortedByTypeId($stock->quantitiesByTypeId));
        self::assertSame(15, $stock->locationsByTypeId[self::TRITANIUM]['total']);
    }

    public function testUnknownReasonIsTheOneOfTheUnknownContainerWhileTheKnownOneCounts(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->cacheItem(self::PYERITE, 2, $persoA, 'Pyerite');
        $persoB = $this->cacheContainer(self::PERSO_B, $this->officeAtJita);
        $this->declareContainer($this->user, self::PERSO_A, $persoA);
        $this->declareContainer($this->user, self::PERSO_B, $persoB);
        $this->removeFromAssets($persoB);

        $stock = $this->personalStockReader->of($this->user);

        self::assertCount(2, $stock->containers);
        self::assertSame(
            [[self::PERSO_A, PersonalStockContainerReading::STATUS_KNOWN], [self::PERSO_B, PersonalStockContainerReading::STATUS_UNKNOWN]],
            array_map(static fn (PersonalStockContainerReading $reading): array => [$reading->name, $reading->status], $stock->containers),
        );
        self::assertSame('container_not_found', $stock->unknownReason());
        self::assertSame([self::TRITANIUM => 10, self::PYERITE => 2], $this->sortedByTypeId($stock->quantitiesByTypeId));
    }

    public function testContainerReadingsAreInNameOrderAndUnknownReasonFollowsThatOrder(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita, 'CorpSAG5');
        $persoB = $this->cacheContainer(self::PERSO_B, $this->officeAtJita);
        $this->declareContainer($this->user, self::PERSO_B, $persoB);
        $this->declareContainer($this->user, self::PERSO_A, $persoA);
        $this->removeFromAssets($persoB);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame(
            [[self::PERSO_A, 'container_in_hidden_division'], [self::PERSO_B, 'container_not_found']],
            array_map(static fn (PersonalStockContainerReading $reading): array => [$reading->name, $reading->unknownReason], $stock->containers),
        );
        self::assertSame('container_in_hidden_division', $stock->unknownReason());
    }

    #[Group('issue-1395')]
    public function testContainerContentsListEachKnownContainerWithItsArticlesByTypeAndItsStationWithoutTheHangars(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->cacheItem(self::TRITANIUM, 5, $persoA, 'Tritanium');
        $this->cacheItem(self::PYERITE, 2, $persoA, 'Pyerite');
        $bulk = $this->cacheContainer('Vrac', $persoA, 'Unlocked');
        $this->cacheItem(self::PYERITE, 3, $bulk, 'Pyerite');
        $persoB = $this->cacheContainer(self::PERSO_B, $this->officeAtAmarr);
        $this->cacheItem(self::ZYDRINE, 50, $persoB, 'Zydrine');
        $this->declareContainer($this->user, self::PERSO_B, $persoB, 'Division 2', self::STATION_AMARR, 'Amarr VIII');
        $this->declareContainer($this->user, self::PERSO_A, $persoA);

        $contents = $this->personalStockReader->containerContentsOf($this->user);

        self::assertCount(2, $contents);
        self::assertSame(
            [
                [self::PERSO_A, self::STATION_JITA, PersonalStockContainerReading::STATUS_KNOWN, null, 2, [self::TRITANIUM => 5, self::PYERITE => 5]],
                [self::PERSO_B, self::STATION_AMARR, PersonalStockContainerReading::STATUS_KNOWN, null, 1, [self::ZYDRINE => 50]],
            ],
            array_map(
                fn (PersonalStockContainerContents $container): array => [
                    $container->reading->name,
                    $container->reading->stationId,
                    $container->reading->status,
                    $container->reading->unknownReason,
                    $container->reading->itemCount,
                    $this->sortedByTypeId($container->articles),
                ],
                $contents,
            ),
        );
    }

    #[Group('issue-1395')]
    public function testContainerContentsOfAnUnknownContainerHaveNoArticlesAndKeepTheReason(): void
    {
        $persoA = $this->cacheContainer(self::PERSO_A, $this->officeAtJita);
        $this->cacheItem(self::PYERITE, 2, $persoA, 'Pyerite');
        $persoB = $this->cacheContainer(self::PERSO_B, $this->officeAtJita);
        $this->cacheItem(self::ZYDRINE, 9, $persoB, 'Zydrine');
        $this->declareContainer($this->user, self::PERSO_A, $persoA);
        $this->declareContainer($this->user, self::PERSO_B, $persoB);
        $this->removeFromAssets($persoB);

        $contents = $this->personalStockReader->containerContentsOf($this->user);

        self::assertCount(2, $contents);
        self::assertSame(
            [
                [self::PERSO_A, PersonalStockContainerReading::STATUS_KNOWN, null, [self::PYERITE => 2]],
                [self::PERSO_B, PersonalStockContainerReading::STATUS_UNKNOWN, 'container_not_found', []],
            ],
            array_map(
                static fn (PersonalStockContainerContents $container): array => [$container->reading->name, $container->reading->status, $container->reading->unknownReason, $container->articles],
                $contents,
            ),
        );
        self::assertEquals(
            $this->personalStockReader->containersOf($this->user),
            array_map(static fn (PersonalStockContainerContents $container): PersonalStockContainerReading => $container->reading, $contents),
        );
    }

    #[Group('issue-1395')]
    public function testContainerContentsOfAUserWithoutCorporationAreUnknownWithoutArticles(): void
    {
        $user = new User();
        $this->declareContainer($user, self::PERSO_A, $this->cacheContainer(self::PERSO_A, $this->officeAtJita));

        $contents = $this->personalStockReader->containerContentsOf($user);

        self::assertCount(1, $contents);
        self::assertSame(
            [PersonalStockContainerReading::STATUS_UNKNOWN, 'owner_without_corporation', []],
            [$contents[0]->reading->status, $contents[0]->reading->unknownReason, $contents[0]->articles],
        );
    }

    #[Group('issue-1395')]
    public function testContainerContentsWithoutAnyDeclarationAreEmpty(): void
    {
        $this->cacheContainer(self::PERSO_A, $this->officeAtJita);

        self::assertSame([], $this->personalStockReader->containerContentsOf($this->user));
        self::assertSame([], $this->personalStockReader->containersOf($this->user));
    }

    private static function jitaHangarLocation(int $quantity): array
    {
        return [
            'total' => $quantity,
            'locations' => [['locationId' => self::STATION_JITA, 'locationName' => 'Jita IV', 'systemName' => 'Jita', 'quantity' => $quantity]],
        ];
    }

    private function sortedByTypeId(array $quantitiesByTypeId): array
    {
        ksort($quantitiesByTypeId);

        return $quantitiesByTypeId;
    }

    private function soleReading(array $readings): PersonalStockContainerReading
    {
        self::assertCount(1, $readings);

        return $readings[0];
    }

    private function addCharacterSyncedAt(?\DateTimeImmutable $syncedAt): void
    {
        $this->user->addCharacter(
            (new Character())
                ->setEveCharacterId(2_132_400_002)
                ->setName('Alt')
                ->setCorporationId(self::STAGED_CORPORATION_ID)
                ->setLastSyncAt($syncedAt),
        );
    }
}
