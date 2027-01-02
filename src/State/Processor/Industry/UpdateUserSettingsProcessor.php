<?php

declare(strict_types=1);

namespace App\State\Processor\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\ApiResource\Industry\UserSettingsResource;
use App\ApiResource\Input\Industry\UpdateUserSettingsInput;
use App\Entity\IndustryUserSettings;
use App\Industry\Domain\RawMaterialSafetyMargin;
use App\Repository\IndustryProjectRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Entity\User;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Account\AuthenticatedUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProcessorInterface<UpdateUserSettingsInput, UserSettingsResource>
 */
class UpdateUserSettingsProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryUserSettingsRepository $settingsRepository,
        private readonly MapSolarSystemRepository $solarSystemRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly IndustryProjectRepository $projectRepository,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): UserSettingsResource
    {
        $user = $this->authenticatedUser->require();

        assert($data instanceof UpdateUserSettingsInput);

        $this->rejectFavoriteSystemAbsentFromSde('favoriteManufacturingSystemId', $data->favoriteManufacturingSystemId);
        $this->rejectFavoriteSystemAbsentFromSde('favoriteReactionSystemId', $data->favoriteReactionSystemId);
        $this->rejectFavoriteSystemAbsentFromSde('courierHubSolarSystemId', $data->courierHubSolarSystemId);

        $settings = $this->settingsRepository->findOneBy(['user' => $user]);

        if ($settings === null) {
            $settings = new IndustryUserSettings();
            $settings->setUser($user);
            $this->entityManager->persist($settings);
        }

        if ($data->favoriteManufacturingSystemId !== null) {
            $settings->setFavoriteManufacturingSystemId(
                $data->favoriteManufacturingSystemId > 0 ? $data->favoriteManufacturingSystemId : null
            );
        }

        if ($data->favoriteReactionSystemId !== null) {
            $settings->setFavoriteReactionSystemId(
                $data->favoriteReactionSystemId > 0 ? $data->favoriteReactionSystemId : null
            );
        }

        if ($data->exportCostPerM3 !== null) {
            $settings->setExportCostPerM3($data->exportCostPerM3);
        }

        if ($data->courierHubSolarSystemId !== null) {
            $settings->setCourierHubSolarSystemId($data->courierHubSolarSystemId);
        }

        if ($data->jumpBridgeCostPerM3 !== null) {
            $settings->setJumpBridgeCostPerM3($data->jumpBridgeCostPerM3);
        }

        if ($data->maxJobDurationDays !== null) {
            $settings->setMaxJobDurationDays($data->maxJobDurationDays);
        }

        if ($data->rawMaterialSafetyMarginPercent !== null) {
            $settings->changeRawMaterialSafetyMargin(new RawMaterialSafetyMargin($data->rawMaterialSafetyMarginPercent));
            $this->applyTheAccountDefaultToTheOpenProjectsOf($user, $settings->getRawMaterialSafetyMargin());
        }

        $this->entityManager->flush();

        // Build response
        $resource = new UserSettingsResource();
        $resource->favoriteManufacturingSystemId = $settings->getFavoriteManufacturingSystemId();
        $resource->favoriteReactionSystemId = $settings->getFavoriteReactionSystemId();
        $resource->exportCostPerM3 = $settings->getExportCostPerM3();
        $resource->courierHubSolarSystemId = $settings->getCourierHubSolarSystemId();
        $resource->maxJobDurationDays = $settings->getMaxJobDurationDays();
        $resource->rawMaterialSafetyMarginPercent = $settings->getRawMaterialSafetyMargin()->percent;
        $resource->courierHubSolarSystemName = $this->solarSystemRepository->find($resource->courierHubSolarSystemId)?->getSolarSystemName();
        $resource->jumpBridgeCostPerM3 = $settings->getJumpBridgeCostPerM3();

        if ($resource->favoriteManufacturingSystemId !== null) {
            $system = $this->solarSystemRepository->find($resource->favoriteManufacturingSystemId);
            $resource->favoriteManufacturingSystemName = $system?->getSolarSystemName();
        }

        if ($resource->favoriteReactionSystemId !== null) {
            $system = $this->solarSystemRepository->find($resource->favoriteReactionSystemId);
            $resource->favoriteReactionSystemName = $system?->getSolarSystemName();
        }

        return $resource;
    }

    private function rejectFavoriteSystemAbsentFromSde(string $propertyPath, ?int $solarSystemId): void
    {
        if ($solarSystemId === null || $solarSystemId <= 0) {
            return;
        }

        if ($this->solarSystemRepository->find($solarSystemId) !== null) {
            return;
        }

        $message = 'This solar system does not exist.';

        throw new ValidationException(new ConstraintViolationList([
            new ConstraintViolation($message, $message, [], $solarSystemId, $propertyPath, $solarSystemId),
        ]));
    }

    private function applyTheAccountDefaultToTheOpenProjectsOf(User $owner, RawMaterialSafetyMargin $accountDefault): void
    {
        foreach ($this->projectRepository->findOpenOwnedBy($owner) as $project) {
            if (null === $project->getRawMaterialSafetyMargin()) {
                $project->applyRawMaterialSafetyMargin($accountDefault);
            }
        }
    }
}
