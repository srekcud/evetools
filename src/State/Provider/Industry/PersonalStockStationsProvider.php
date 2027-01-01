<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\PersonalStockStationsResource;
use App\Repository\CachedAssetRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<PersonalStockStationsResource>
 */
class PersonalStockStationsProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryUserSettingsRepository $settingsRepository,
        private readonly CachedAssetRepository $assetRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PersonalStockStationsResource
    {
        $user = $this->authenticatedUser->require();
        $settings = $this->settingsRepository->findOneBy(['user' => $user]);

        return PersonalStockStationsResource::of(
            $settings?->getPersonalStockLocationIds() ?? [],
            $this->assetRepository->getPersonalLocationsOfUser($user),
        );
    }
}
