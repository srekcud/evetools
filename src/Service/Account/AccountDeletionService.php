<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProjectCourierContract;
use App\Entity\IndustryProjectParticipant;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectTemplate;
use App\Entity\IndustryStructureConfig;
use App\Entity\MiningOperation;
use App\Entity\MiningOperationMember;
use App\Entity\User;
use App\Enum\ContributionStatus;
use App\Enum\ParticipantStatus;
use App\Enum\MiningOperationStatus;
use App\Message\DeletePostHogPerson;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryStructureConfigRepository;
use App\Repository\MiningOperationMemberRepository;
use App\Service\ESI\EsiClient;
use App\Service\ESI\EveSsoTokenRevoker;
use App\Service\ESI\TokenManager;
use App\Service\Industry\Project\DerivedContributionService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\TagAwareAdapterInterface;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

class AccountDeletionService
{
    private const int POSTHOG_DELETION_DELAY_MILLISECONDS = 3_600_000;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EveSsoTokenRevoker $tokenRevoker,
        private readonly TokenManager $tokenManager,
        private readonly TagAwareAdapterInterface $esiCache,
        private readonly DerivedContributionService $derivedContributionService,
        private readonly MessageBusInterface $messageBus,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function delete(User $user): void
    {
        $refreshTokensByEveCharacterId = $this->decryptedRefreshTokens($user);
        $cacheTags = $this->esiCacheTags($user);
        $userId = $this->idOf($user);

        $this->entityManager->wrapInTransaction(function () use ($user): void {
            $this->handOverStartedMiningOperations($user);
            $deletedProjects = $this->handOverOwnedProjects($user);
            $this->anonymizeMemberships($user, $deletedProjects);
            $this->removeProjectTemplates($user);
            $this->structureConfigRepository()->removeUserFromHiddenByUsers($this->idOf($user));
            $this->entityManager->remove($user);
        });

        foreach ($refreshTokensByEveCharacterId as $eveCharacterId => $refreshToken) {
            $this->tokenRevoker->revoke($refreshToken, $eveCharacterId);
        }

        $this->esiCache->invalidateTags($cacheTags);
        $this->queuePostHogPersonDeletion($userId);
    }

    private function queuePostHogPersonDeletion(string $userId): void
    {
        try {
            $this->messageBus->dispatch(new DeletePostHogPerson($userId), [new DelayStamp(self::POSTHOG_DELETION_DELAY_MILLISECONDS)]);
        } catch (MessengerException $exception) {
            $this->logger->error('PostHog person deletion of deleted account {userId} could not be queued: {reason}', [
                'userId' => $userId,
                'reason' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @return array<int, string>
     */
    private function decryptedRefreshTokens(User $user): array
    {
        $refreshTokens = [];
        foreach ($user->getCharacters() as $character) {
            $eveToken = $character->getEveToken();
            if ($eveToken === null) {
                continue;
            }

            try {
                $refreshTokens[$character->getEveCharacterId()] = $this->tokenManager->decryptRefreshToken($eveToken->getRefreshTokenEncrypted());
            } catch (\RuntimeException) {
                $this->tokenRevoker->reportUnreadableRefreshToken($character->getEveCharacterId());
            }
        }

        return $refreshTokens;
    }

    /**
     * @return list<string>
     */
    private function esiCacheTags(User $user): array
    {
        $cacheTags = [];
        foreach ($user->getCharacters() as $character) {
            $characterId = $character->getId();
            if ($characterId !== null) {
                $cacheTags[] = EsiClient::cacheTagForCharacter($characterId);
            }
        }

        return $cacheTags;
    }

    private function handOverStartedMiningOperations(User $user): void
    {
        $memberRepository = $this->entityManager->getRepository(MiningOperationMember::class);
        if (!$memberRepository instanceof MiningOperationMemberRepository) {
            throw new \LogicException(sprintf('%s must be the repository of %s.', MiningOperationMemberRepository::class, MiningOperationMember::class));
        }

        foreach ($this->entityManager->getRepository(MiningOperation::class)->findBy(['owner' => $user]) as $operation) {
            if ($operation->getStatus() === MiningOperationStatus::Planned) {
                continue;
            }

            $successor = $memberRepository->findOwnershipSuccessor($operation, $user);
            if ($successor !== null) {
                $operation->transferOwnershipTo($successor);
            }
        }
    }

    /**
     * @return list<IndustryProject>
     */
    private function handOverOwnedProjects(User $user): array
    {
        $memberRepository = $this->memberRepository();
        $deletedProjects = [];

        foreach ($this->entityManager->getRepository(IndustryProject::class)->findBy(['owner' => $user]) as $project) {
            $successor = $memberRepository->findOwnershipSuccessor($project, $user);

            if ($successor === null) {
                $this->entityManager->remove($project);
                $deletedProjects[] = $project;

                continue;
            }

            $project->transferOwnershipTo($successor);
            $this->removeCourierLinkOf($project);

            foreach ($project->getBomItems() as $line) {
                $this->derivedContributionService->refreshLine($line);
            }
        }

        return $deletedProjects;
    }

    private function removeCourierLinkOf(IndustryProject $project): void
    {
        $link = $this->entityManager->getRepository(IndustryProjectCourierContract::class)->findOneBy(['project' => $project]);
        if ($link !== null) {
            $this->entityManager->remove($link);
        }
    }

    /**
     * @param list<IndustryProject> $deletedProjects
     */
    private function anonymizeMemberships(User $user, array $deletedProjects): void
    {
        $contributionRepository = $this->entityManager->getRepository(IndustryProjectContribution::class);

        foreach ($this->memberRepository()->findBy(['user' => $user]) as $membership) {
            if (\in_array($membership->getProject(), $deletedProjects, true)) {
                continue;
            }

            if ($membership->getStatus() === ParticipantStatus::Pending) {
                $this->entityManager->remove($membership);

                continue;
            }

            foreach ($contributionRepository->findBy(['member' => $membership]) as $contribution) {
                if ($contribution->getStatus() === ContributionStatus::Approved) {
                    $contribution->setNote(null);
                } else {
                    $this->entityManager->remove($contribution);
                }
            }

            $membership->anonymize();
        }
    }

    private function removeProjectTemplates(User $user): void
    {
        foreach ($this->entityManager->getRepository(IndustryProjectTemplate::class)->findBy(['owner' => $user]) as $template) {
            $this->entityManager->remove($template);
        }
    }

    private function memberRepository(): IndustryProjectParticipantRepository
    {
        $repository = $this->entityManager->getRepository(IndustryProjectParticipant::class);
        if (!$repository instanceof IndustryProjectParticipantRepository) {
            throw new \LogicException(sprintf('%s must be the repository of %s.', IndustryProjectParticipantRepository::class, IndustryProjectParticipant::class));
        }

        return $repository;
    }

    private function structureConfigRepository(): IndustryStructureConfigRepository
    {
        $repository = $this->entityManager->getRepository(IndustryStructureConfig::class);
        if (!$repository instanceof IndustryStructureConfigRepository) {
            throw new \LogicException(sprintf('%s must be the repository of %s.', IndustryStructureConfigRepository::class, IndustryStructureConfig::class));
        }

        return $repository;
    }

    private function idOf(User $user): string
    {
        $userId = $user->getId();
        if ($userId === null) {
            throw new \LogicException('Only a persisted user account can be deleted.');
        }

        return $userId->toRfc4122();
    }
}
