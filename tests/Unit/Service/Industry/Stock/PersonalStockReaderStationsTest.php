<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Stock;

use App\Entity\IndustryUserSettings;
use App\Entity\User;
use App\Service\Industry\Stock\AssetsReadState;
use App\Service\Industry\Stock\PersonalStockReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(PersonalStockReader::class)]
#[Group('issue-2198')]
final class PersonalStockReaderStationsTest extends TestCase
{
    use StagesCorporationAssets;

    private const int STATION_A = 60_003_760;
    private const int STATION_B = 60_008_494;
    private const int STATION_C = 60_011_866;
    private const int STATION_WITHOUT_ASSET = 60_005_686;
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int HANGAR_TRITANIUM_AT_A = 100;
    private const int HANGAR_TRITANIUM_AT_B = 40;
    private const int HANGAR_PYERITE_AT_B = 25;
    private const int CONTAINER_TRITANIUM_AT_C = 10;
    private const int CONTAINER_PYERITE_AT_A = 7;

    private User $user;
    private int $officeAtC;

    protected function setUp(): void
    {
        $this->stageCorporationAssets();
        $this->connectDirector();
        $this->user = $this->userInTheCorporation();
        $this->user->getMainCharacter()->setLastSyncAt(new \DateTimeImmutable('-1 hour'));
        $this->cacheOffice(self::STATION_A, 'Jita IV', 'Jita');
        $this->cacheOffice(self::STATION_B, 'Amarr VIII', 'Amarr');
        $this->officeAtC = $this->cacheOffice(self::STATION_C, 'Dodixie IX', 'Dodixie');
        $this->hangarQuantities = [];
        $this->hangarLocations = [
            self::TRITANIUM => [
                'total' => self::HANGAR_TRITANIUM_AT_A + self::HANGAR_TRITANIUM_AT_B,
                'locations' => [
                    ['locationId' => self::STATION_A, 'locationName' => 'Jita IV', 'systemName' => 'Jita', 'quantity' => self::HANGAR_TRITANIUM_AT_A],
                    ['locationId' => self::STATION_B, 'locationName' => 'Amarr VIII', 'systemName' => 'Amarr', 'quantity' => self::HANGAR_TRITANIUM_AT_B],
                ],
            ],
            self::PYERITE => [
                'total' => self::HANGAR_PYERITE_AT_B,
                'locations' => [
                    ['locationId' => self::STATION_B, 'locationName' => 'Amarr VIII', 'systemName' => 'Amarr', 'quantity' => self::HANGAR_PYERITE_AT_B],
                ],
            ],
        ];
    }

    public function testAnEmptyStationListCountsEveryHangarAndTheDeclaredContainer(): void
    {
        $this->declareTritaniumContainerAtC();
        $this->restrictTo([]);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([self::TRITANIUM => 150, self::PYERITE => 25], $stock->quantitiesByTypeId);
        self::assertSame(
            [[self::STATION_A, 100], [self::STATION_B, 40], [self::STATION_C, 10]],
            $this->locationQuantitiesOf($stock->locationsByTypeId[self::TRITANIUM]['locations']),
        );
    }

    public function testAListedStationKeepsItsHangarsAndDropsTheOthersWhileTheDeclaredContainerStillCounts(): void
    {
        $this->declareTritaniumContainerAtC();
        $this->restrictTo([self::STATION_A]);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([self::TRITANIUM => 110], $stock->quantitiesByTypeId);
        self::assertSame(110, $stock->locationsByTypeId[self::TRITANIUM]['total']);
        self::assertSame(
            [[self::STATION_A, 100], [self::STATION_C, 10]],
            $this->locationQuantitiesOf($stock->locationsByTypeId[self::TRITANIUM]['locations']),
        );
        self::assertArrayNotHasKey(self::PYERITE, $stock->locationsByTypeId);
    }

    public function testTotalsAreRecomputedOnTheKeptStationAcrossEveryType(): void
    {
        $this->declareTritaniumContainerAtC();
        $this->restrictTo([self::STATION_B]);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([self::TRITANIUM => 50, self::PYERITE => 25], $stock->quantitiesByTypeId);
        self::assertSame(50, $stock->locationsByTypeId[self::TRITANIUM]['total']);
        self::assertSame(
            [[self::STATION_B, 40], [self::STATION_C, 10]],
            $this->locationQuantitiesOf($stock->locationsByTypeId[self::TRITANIUM]['locations']),
        );
    }

    public function testAListedStationWithoutAnyAssetContributesNothingAndOnlyTheContainerCounts(): void
    {
        $this->declareTritaniumContainerAtC();
        $this->restrictTo([self::STATION_WITHOUT_ASSET]);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([self::TRITANIUM => 10], $stock->quantitiesByTypeId);
        self::assertSame(
            [[self::STATION_C, 10]],
            $this->locationQuantitiesOf($stock->locationsByTypeId[self::TRITANIUM]['locations']),
        );
    }

    public function testADeclaredContainerOutsideTheListCountsWhileTheHangarOfItsStationDoesNot(): void
    {
        $officeAtA = $this->itemIdOfOfficeAt(self::STATION_A);
        $container = $this->cacheContainer('Perso A', $officeAtA);
        $this->cacheItem(self::PYERITE, self::CONTAINER_PYERITE_AT_A, $container, 'Pyerite');
        $this->declareContainer($this->user, 'Perso A', $container, 'Division 2', self::STATION_A, 'Jita IV');
        $this->restrictTo([self::STATION_B]);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([self::TRITANIUM => 40, self::PYERITE => 32], $stock->quantitiesByTypeId);
    }

    public function testEveryHangarOutsideTheListWithoutDeclaredContainerLeavesNoQuantityAndKeepsTheReadState(): void
    {
        $this->restrictTo([self::STATION_WITHOUT_ASSET]);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([[], [], AssetsReadState::Ok], [$stock->quantitiesByTypeId, $stock->locationsByTypeId, $stock->assetsReadState]);
    }

    public function testATypeWhollyOutsideTheListDoesNotHideTheTypesAfterIt(): void
    {
        $this->hangarLocations = [
            self::PYERITE => [
                'total' => self::HANGAR_PYERITE_AT_B,
                'locations' => [
                    ['locationId' => self::STATION_B, 'locationName' => 'Amarr VIII', 'systemName' => 'Amarr', 'quantity' => self::HANGAR_PYERITE_AT_B],
                ],
            ],
            self::TRITANIUM => [
                'total' => self::HANGAR_TRITANIUM_AT_A,
                'locations' => [
                    ['locationId' => self::STATION_A, 'locationName' => 'Jita IV', 'systemName' => 'Jita', 'quantity' => self::HANGAR_TRITANIUM_AT_A],
                ],
            ],
        ];
        $this->restrictTo([self::STATION_A]);

        $stock = $this->personalStockReader->of($this->user);

        self::assertSame([self::TRITANIUM => self::HANGAR_TRITANIUM_AT_A], $stock->quantitiesByTypeId);
    }

    public function testTheKeptLocationsOfATypeStayAListStartingAtTheFirstKeptOne(): void
    {
        $this->hangarLocations = [
            self::TRITANIUM => [
                'total' => self::HANGAR_TRITANIUM_AT_A + self::HANGAR_TRITANIUM_AT_B,
                'locations' => [
                    ['locationId' => self::STATION_B, 'locationName' => 'Amarr VIII', 'systemName' => 'Amarr', 'quantity' => self::HANGAR_TRITANIUM_AT_B],
                    ['locationId' => self::STATION_A, 'locationName' => 'Jita IV', 'systemName' => 'Jita', 'quantity' => self::HANGAR_TRITANIUM_AT_A],
                ],
            ],
        ];
        $this->restrictTo([self::STATION_A]);

        $locations = $this->personalStockReader->of($this->user)->locationsByTypeId[self::TRITANIUM]['locations'];

        self::assertSame([[self::STATION_A, self::HANGAR_TRITANIUM_AT_A]], $this->locationQuantitiesOf($locations));
        self::assertArrayHasKey(0, $locations);
    }

    private function declareTritaniumContainerAtC(): void
    {
        $container = $this->cacheContainer('Perso C', $this->officeAtC);
        $this->cacheItem(self::TRITANIUM, self::CONTAINER_TRITANIUM_AT_C, $container, 'Tritanium');
        $this->declareContainer($this->user, 'Perso C', $container, 'Division 2', self::STATION_C, 'Dodixie IX');
    }

    private function itemIdOfOfficeAt(int $stationId): int
    {
        foreach ($this->cachedAssets as $asset) {
            if ($asset->getLocationId() === $stationId) {
                return $asset->getItemId();
            }
        }

        throw new \LogicException('No staged office at this station.');
    }

    private function restrictTo(array $locationIds): void
    {
        $this->stagedUserSettings = (new IndustryUserSettings())->setUser($this->user)->setPersonalStockLocationIds($locationIds);
    }

    private function locationQuantitiesOf(array $locations): array
    {
        return array_map(static fn (array $location): array => [$location['locationId'], $location['quantity']], $locations);
    }
}
