<?php

declare(strict_types=1);

namespace App\State\Processor\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\ApiResource\Industry\UserSettingsResource;
use App\ApiResource\Input\Industry\UpdateUserSettingsInput;
use App\Entity\IndustryUserSettings;
use App\Entity\User;
use App\Repository\IndustryUserSettingsRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProcessorInterface<UpdateUserSettingsInput, UserSettingsResource>
 */
class UpdateUserSettingsProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly IndustryUserSettingsRepository $settingsRepository,
        private readonly MapSolarSystemRepository $solarSystemRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): UserSettingsResource
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized');
        }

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

        $this->entityManager->flush();

        // Build response
        $resource = new UserSettingsResource();
        $resource->favoriteManufacturingSystemId = $settings->getFavoriteManufacturingSystemId();
        $resource->favoriteReactionSystemId = $settings->getFavoriteReactionSystemId();
        $resource->exportCostPerM3 = $settings->getExportCostPerM3();
        $resource->courierHubSolarSystemId = $settings->getCourierHubSolarSystemId();
        $resource->maxJobDurationDays = $settings->getMaxJobDurationDays();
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
}
