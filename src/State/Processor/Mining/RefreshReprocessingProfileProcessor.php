<?php

declare(strict_types=1);

namespace App\State\Processor\Mining;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Mining\ReprocessingProfileResource;
use App\Repository\ReprocessingProfileRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Mining\ReprocessingProfileRecalculator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<mixed, ReprocessingProfileResource>
 */
final readonly class RefreshReprocessingProfileProcessor implements ProcessorInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private ReprocessingProfileRepository $profileRepository,
        private ReprocessingProfileRecalculator $recalculator,
        private InvTypeRepository $invTypeRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ReprocessingProfileResource
    {
        $user = $this->authenticatedUser->require();

        $profile = $this->profileRepository->findOneBy(['user' => $user])
            ?? throw new NotFoundHttpException('No reprocessing profile saved yet.');

        $this->recalculator->recalculate($profile);
        $this->entityManager->flush();

        return ReprocessingProfileResource::fromProfile($profile, $this->invTypeRepository->findOreProcessingSkills());
    }
}
