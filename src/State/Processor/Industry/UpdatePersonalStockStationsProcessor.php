<?php

declare(strict_types=1);

namespace App\State\Processor\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\PersonalStockStationsResource;
use App\ApiResource\Input\Industry\UpdatePersonalStockStationsInput;
use App\Entity\IndustryUserSettings;
use App\Repository\CachedAssetRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Account\AuthenticatedUser;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @implements ProcessorInterface<UpdatePersonalStockStationsInput, PersonalStockStationsResource>
 */
class UpdatePersonalStockStationsProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryUserSettingsRepository $settingsRepository,
        private readonly CachedAssetRepository $assetRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): PersonalStockStationsResource
    {
        $user = $this->authenticatedUser->require();
        \assert($data instanceof UpdatePersonalStockStationsInput);
        \assert(null !== $data->locationIds);

        $settings = $this->settingsRepository->findOneBy(['user' => $user]);
        if (null === $settings) {
            $settings = (new IndustryUserSettings())->setUser($user);
            $this->entityManager->persist($settings);
        }

        $settings->setPersonalStockLocationIds($data->locationIds);
        $this->entityManager->flush();

        return PersonalStockStationsResource::of(
            $settings->getPersonalStockLocationIds(),
            $this->assetRepository->getPersonalLocationsOfUser($user),
        );
    }
}
