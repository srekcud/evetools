<?php

declare(strict_types=1);

namespace App\State\Processor\Pve;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Repository\UserPveSettingsRepository;
use App\Service\Account\AuthenticatedUser;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @implements ProcessorInterface<mixed, void>
 */
class RemoveLootTypeProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly UserPveSettingsRepository $settingsRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->authenticatedUser->require();

        $typeId = (int) $uriVariables['id'];

        $settings = $this->settingsRepository->getOrCreate($user);
        $settings->removeLootTypeId($typeId);

        $this->entityManager->persist($settings);
        $this->entityManager->flush();
    }
}
