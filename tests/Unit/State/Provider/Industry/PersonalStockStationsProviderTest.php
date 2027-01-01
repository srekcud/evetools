<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry;

use ApiPlatform\Metadata\Get;
use App\ApiResource\Industry\PersonalStockStationsResource;
use App\Entity\IndustryUserSettings;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Account\AuthenticatedUser;
use App\State\Provider\Industry\PersonalStockStationsProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

#[CoversClass(PersonalStockStationsProvider::class)]
#[Group('issue-2198')]
final class PersonalStockStationsProviderTest extends TestCase
{
    private const int JITA_STATION_ID = 60_003_760;
    private const int AMARR_STATION_ID = 60_008_494;
    private const int EMPTIED_STATION_ID = 60_005_686;
    private const int STRUCTURE_ID = 1_030_000_000_123;

    public function testWithoutSettingsRowNoStationIsSavedAndTheChoicesAreThePersonalLocationsInTheirOrder(): void
    {
        $resource = $this->provide(null, $this->personalLocations());

        self::assertSame([], $resource->locationIds);
        self::assertSame($this->personalLocations(), $resource->choices);
    }

    public function testSavedStationsAreReturnedAsStored(): void
    {
        $settings = (new IndustryUserSettings())->setPersonalStockLocationIds([self::AMARR_STATION_ID, self::JITA_STATION_ID]);

        $resource = $this->provide($settings, $this->personalLocations());

        self::assertSame([self::AMARR_STATION_ID, self::JITA_STATION_ID], $resource->locationIds);
        self::assertSame($this->personalLocations(), $resource->choices);
    }

    public function testASavedStationWithoutAnyAssetIsAnExtraChoiceWithoutNameNorSystem(): void
    {
        $settings = (new IndustryUserSettings())->setPersonalStockLocationIds([self::JITA_STATION_ID, self::EMPTIED_STATION_ID, self::STRUCTURE_ID]);

        $resource = $this->provide($settings, $this->personalLocations());

        self::assertSame(
            [
                ...$this->personalLocations(),
                ['locationId' => self::EMPTIED_STATION_ID, 'locationName' => null, 'systemName' => null],
                ['locationId' => self::STRUCTURE_ID, 'locationName' => null, 'systemName' => null],
            ],
            $resource->choices,
        );
    }

    private function personalLocations(): array
    {
        return [
            ['locationId' => self::AMARR_STATION_ID, 'locationName' => 'Amarr VIII (Oris) - Emperor Family Academy', 'systemName' => 'Amarr'],
            ['locationId' => self::JITA_STATION_ID, 'locationName' => 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', 'systemName' => 'Jita'],
        ];
    }

    private function provide(?IndustryUserSettings $settings, array $personalLocations): PersonalStockStationsResource
    {
        $user = new User();
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $settingsRepository = $this->createStub(IndustryUserSettingsRepository::class);
        $settingsRepository->method('findOneBy')->willReturnCallback(static fn (array $criteria): ?IndustryUserSettings => ($criteria['user'] ?? null) === $user ? $settings : null);
        $assetRepository = $this->createStub(CachedAssetRepository::class);
        $assetRepository->method('getPersonalLocationsOfUser')->willReturn($personalLocations);

        return (new PersonalStockStationsProvider(new AuthenticatedUser($security), $settingsRepository, $assetRepository))->provide(new Get());
    }
}
