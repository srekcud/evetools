<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\UserSettingsResource;
use App\Repository\IndustryUserSettingsRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<UserSettingsResource>
 */
class UserSettingsProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryUserSettingsRepository $settingsRepository,
        private readonly MapSolarSystemRepository $solarSystemRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): UserSettingsResource
    {
        $user = $this->authenticatedUser->require();

        $settings = $this->settingsRepository->findOneBy(['user' => $user]);

        $resource = new UserSettingsResource();

        if ($settings !== null) {
            $resource->favoriteManufacturingSystemId = $settings->getFavoriteManufacturingSystemId();
            $resource->favoriteReactionSystemId = $settings->getFavoriteReactionSystemId();
            $resource->exportCostPerM3 = $settings->getExportCostPerM3();
            $resource->courierHubSolarSystemId = $settings->getCourierHubSolarSystemId();
            $resource->jumpBridgeCostPerM3 = $settings->getJumpBridgeCostPerM3();
            $resource->maxJobDurationDays = $settings->getMaxJobDurationDays();
            $resource->rawMaterialSafetyMarginPercent = $settings->getRawMaterialSafetyMargin()->percent;

            if ($resource->favoriteManufacturingSystemId !== null) {
                $system = $this->solarSystemRepository->find($resource->favoriteManufacturingSystemId);
                $resource->favoriteManufacturingSystemName = $system?->getSolarSystemName();
            }

            if ($resource->favoriteReactionSystemId !== null) {
                $system = $this->solarSystemRepository->find($resource->favoriteReactionSystemId);
                $resource->favoriteReactionSystemName = $system?->getSolarSystemName();
            }
        }

        $resource->courierHubSolarSystemName = $this->solarSystemRepository->find($resource->courierHubSolarSystemId)?->getSolarSystemName();

        return $resource;
    }
}
