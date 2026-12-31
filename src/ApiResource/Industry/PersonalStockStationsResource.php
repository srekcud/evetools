<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Patch;
use App\ApiResource\Input\Industry\UpdatePersonalStockStationsInput;
use App\State\Processor\Industry\UpdatePersonalStockStationsProcessor;
use App\State\Provider\Industry\PersonalStockStationsProvider;

#[ApiResource(
    shortName: 'IndustryPersonalStockStations',
    operations: [
        new Get(
            uriTemplate: '/industry/settings/personal-stock-stations',
            provider: PersonalStockStationsProvider::class,
        ),
        new Patch(
            uriTemplate: '/industry/settings/personal-stock-stations',
            provider: PersonalStockStationsProvider::class,
            processor: UpdatePersonalStockStationsProcessor::class,
            input: UpdatePersonalStockStationsInput::class,
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class PersonalStockStationsResource
{
    /**
     * @var list<int>
     */
    #[ApiProperty(required: true)]
    public array $locationIds = [];

    /**
     * @var list<array{locationId: int, locationName: string|null, systemName: string|null}>
     */
    #[ApiProperty(required: true)]
    public array $choices = [];

    /**
     * @param list<int> $locationIds
     * @param list<array{locationId: int, locationName: string, systemName: string|null}> $assetLocations
     */
    public static function of(array $locationIds, array $assetLocations): self
    {
        $resource = new self();
        $resource->locationIds = $locationIds;
        $resource->choices = $assetLocations;

        $namedIds = array_column($assetLocations, 'locationId');
        foreach ($locationIds as $locationId) {
            if (!\in_array($locationId, $namedIds, true)) {
                $resource->choices[] = ['locationId' => $locationId, 'locationName' => null, 'systemName' => null];
            }
        }

        return $resource;
    }
}
