<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Industry;

use ApiPlatform\Metadata\Patch;
use App\ApiResource\Industry\PersonalStockStationsResource;
use App\ApiResource\Input\Industry\UpdatePersonalStockStationsInput;
use App\Entity\IndustryUserSettings;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Account\AuthenticatedUser;
use App\State\Processor\Industry\UpdatePersonalStockStationsProcessor;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

#[CoversClass(UpdatePersonalStockStationsProcessor::class)]
#[Group('issue-2198')]
final class UpdatePersonalStockStationsProcessorTest extends TestCase
{
    private const int JITA_STATION_ID = 60_003_760;
    private const int AMARR_STATION_ID = 60_008_494;
    private const int RENS_STATION_ID = 60_004_588;
    private const int EMPTIED_STATION_ID = 60_005_686;

    private User $user;

    protected function setUp(): void
    {
        $this->user = new User();
    }

    public function testTheSentListReplacesTheStoredOneAndIsFlushedOnce(): void
    {
        $settings = (new IndustryUserSettings())->setUser($this->user)->setPersonalStockLocationIds([self::JITA_STATION_ID, self::RENS_STATION_ID]);

        $this->patch([self::AMARR_STATION_ID], $settings, expectingNewRow: false);

        self::assertSame([self::AMARR_STATION_ID], $settings->getPersonalStockLocationIds());
    }

    public function testAnEmptyListClearsTheStoredStations(): void
    {
        $settings = (new IndustryUserSettings())->setUser($this->user)->setPersonalStockLocationIds([self::JITA_STATION_ID]);

        $resource = $this->patch([], $settings, expectingNewRow: false);

        self::assertSame([[], []], [$settings->getPersonalStockLocationIds(), $resource->locationIds]);
    }

    public function testAUserWithoutSettingsRowGetsOneCreatedWithTheSentStations(): void
    {
        $createdRows = [];

        $this->patch([self::JITA_STATION_ID, self::AMARR_STATION_ID], null, expectingNewRow: true, createdRows: $createdRows);

        self::assertCount(1, $createdRows);
        self::assertSame([self::JITA_STATION_ID, self::AMARR_STATION_ID], $createdRows[0]->getPersonalStockLocationIds());
        self::assertSame($this->user, $createdRows[0]->getUser());
    }

    public function testTheResponseCarriesTheSavedStationsAndTheChoicesWithAnUnnamedOneForAStationWithoutAsset(): void
    {
        $settings = (new IndustryUserSettings())->setUser($this->user);

        $resource = $this->patch([self::AMARR_STATION_ID, self::EMPTIED_STATION_ID], $settings, expectingNewRow: false);

        self::assertSame([self::AMARR_STATION_ID, self::EMPTIED_STATION_ID], $resource->locationIds);
        self::assertSame(
            [
                ['locationId' => self::AMARR_STATION_ID, 'locationName' => 'Amarr VIII (Oris) - Emperor Family Academy', 'systemName' => 'Amarr'],
                ['locationId' => self::JITA_STATION_ID, 'locationName' => 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', 'systemName' => 'Jita'],
                ['locationId' => self::EMPTIED_STATION_ID, 'locationName' => null, 'systemName' => null],
            ],
            $resource->choices,
        );
    }

    /**
     * @param list<int> $locationIds
     * @param list<IndustryUserSettings> $createdRows
     */
    private function patch(array $locationIds, ?IndustryUserSettings $storedSettings, bool $expectingNewRow, array &$createdRows = []): PersonalStockStationsResource
    {
        $input = new UpdatePersonalStockStationsInput();
        $input->locationIds = $locationIds;
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->user);
        $settingsRepository = $this->createStub(IndustryUserSettingsRepository::class);
        $settingsRepository->method('findOneBy')->willReturnCallback(fn (array $criteria): ?IndustryUserSettings => ($criteria['user'] ?? null) === $this->user ? $storedSettings : null);
        $assetRepository = $this->createStub(CachedAssetRepository::class);
        $assetRepository->method('getPersonalLocationsOfUser')->willReturn([
            ['locationId' => self::AMARR_STATION_ID, 'locationName' => 'Amarr VIII (Oris) - Emperor Family Academy', 'systemName' => 'Amarr'],
            ['locationId' => self::JITA_STATION_ID, 'locationName' => 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', 'systemName' => 'Jita'],
        ]);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($expectingNewRow ? $this->once() : $this->never())
            ->method('persist')
            ->willReturnCallback(static function (object $row) use (&$createdRows): void {
                $createdRows[] = $row;
            });
        $entityManager->expects($this->once())->method('flush');

        return (new UpdatePersonalStockStationsProcessor(new AuthenticatedUser($security), $settingsRepository, $assetRepository, $entityManager))
            ->process($input, new Patch());
    }
}
