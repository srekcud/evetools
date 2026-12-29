<?php

declare(strict_types=1);

namespace App\State\Provider\Planetary;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Planetary\PlanetarySettingsResource;
use App\ApiResource\Planetary\PlanetaryStockResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Stock\AssetsReadState;
use App\Service\Industry\Stock\PersonalStockReader;
use App\Service\Planetary\Stock\PlanetaryStockReader;
use App\Service\Planetary\Stock\PlanetaryStockRow;
use App\Service\Planetary\Stock\PlanetaryStockSettings;

/**
 * @implements ProviderInterface<PlanetaryStockResource>
 */
final readonly class PlanetaryStockProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private PlanetaryStockReader $reader,
        private PersonalStockReader $personalStockReader,
        private int $defaultMarketStructureId,
        private string $defaultMarketStructureName,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PlanetaryStockResource
    {
        $user = $this->authenticatedUser->require();

        $settings = PlanetarySettingsResource::forUser($user, $this->defaultMarketStructureId, $this->defaultMarketStructureName);
        $stock = $this->reader->read($user, new PlanetaryStockSettings($settings->homeLocationId, $settings->hubStructureId, $settings->coverageWeeks, $settings->excludedTypeIds));

        $resource = new PlanetaryStockResource();
        $resource->homeLocationId = $settings->homeLocationId;
        $resource->homeLocationName = $settings->homeLocationName;
        $resource->hubStructureId = $settings->hubStructureId;
        $resource->hubStructureName = $settings->hubStructureName;
        $resource->coverageWeeks = $settings->coverageWeeks;
        $resource->corpUnknownReason = $stock->corpUnknownReason;
        $resource->complete = $stock->complete;
        $resource->assetsReadState = $this->personalStockReader->assetsReadStateOf($user)->value;
        $resource->assetsStaleAfterHours = AssetsReadState::STALE_AFTER_HOURS;
        $resource->excludedTypeIds = $settings->excludedTypeIds;
        $resource->rows = array_map(
            static fn (PlanetaryStockRow $row): array => [
                'typeId' => $row->typeId,
                'typeName' => $row->typeName,
                'volumePerUnit' => $row->volumePerUnit,
                'weeklyConsumption' => $row->weeklyConsumption,
                'home' => $row->home,
                'hub' => $row->hub,
                'corp' => $row->corp,
                'customsOffice' => $row->customsOffice,
                'elsewhere' => $row->elsewhere,
                'openOrders' => $row->openOrders,
                'coverageWeeks' => $row->coverageWeeks,
                'coverageWithOrdersWeeks' => $row->coverageWithOrdersWeeks,
                'toBuy' => $row->toBuy,
            ],
            $stock->rows,
        );

        return $resource;
    }
}
