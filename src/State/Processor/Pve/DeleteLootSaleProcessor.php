<?php

declare(strict_types=1);

namespace App\State\Processor\Pve;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Enum\PveIncomeType;
use App\Repository\PveIncomeRepository;
use App\Repository\UserPveSettingsRepository;
use App\Service\Account\AuthenticatedUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<mixed, void>
 */
class DeleteLootSaleProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly PveIncomeRepository $incomeRepository,
        private readonly UserPveSettingsRepository $settingsRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->authenticatedUser->require();

        $lootSale = $this->incomeRepository->find($uriVariables['id']);

        if ($lootSale === null) {
            throw new NotFoundHttpException('Loot sale not found');
        }

        if ($lootSale->getUser() !== $user) {
            throw new AccessDeniedHttpException('Forbidden');
        }

        if ($lootSale->getType() === PveIncomeType::Escalation) {
            throw new ConflictHttpException('An escalation income follows its escalation and cannot be deleted as a loot sale');
        }

        // Add to declined list so it doesn't reappear on next scan
        $settings = $this->settingsRepository->getOrCreate($user);
        if ($lootSale->getContractId() !== null) {
            $settings->addDeclinedContractId($lootSale->getContractId());
        }
        if ($lootSale->getTransactionId() !== null) {
            $settings->addDeclinedLootSaleTransactionId($lootSale->getTransactionId());
        }
        $this->entityManager->persist($settings);

        $this->entityManager->remove($lootSale);
        $this->entityManager->flush();
    }
}
