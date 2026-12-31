<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\ProjectParticipantResource;
use App\Entity\IndustryProjectParticipant;
use App\Enum\ContributionStatus;
use App\Enum\ParticipantStatus;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ChargedContributionValues;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\UuidOrNotFound;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<ProjectParticipantResource>
 */
class ProjectParticipantCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryProjectRepository $projectRepository,
        private readonly IndustryProjectParticipantRepository $memberRepository,
        private readonly IndustryProjectContributionRepository $contributionRepository,
        private readonly ProjectAccessChecker $accessChecker,
        private readonly ProjectResourceMapper $mapper,
    ) {
    }

    /**
     * @return ProjectParticipantResource[]
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        $projectId = $uriVariables['projectId'] ?? null;
        if ($projectId === null) {
            throw new NotFoundHttpException('Project not found');
        }

        $project = $this->projectRepository->find(UuidOrNotFound::of($projectId, 'Project not found'));
        if ($project === null) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertAcceptedMember($user, $project);

        $members = $this->memberRepository->findBy([
            'project' => $project,
            'status' => [ParticipantStatus::Accepted, ParticipantStatus::Pending],
        ]);
        $this->memberRepository->loadUsersWithMainCharacter($members);

        // Pre-load approved contributions for all members in one query
        $approvedContributions = $this->contributionRepository->findBy([
            'project' => $project,
            'status' => ContributionStatus::Approved,
        ]);

        // Index contributions by member ID for efficient lookup
        $contributionsByMember = [];
        foreach ($approvedContributions as $contribution) {
            $memberId = $contribution->getMember()->getId()->toString();
            $contributionsByMember[$memberId][] = $contribution;
        }

        $chargedValues = new ChargedContributionValues($approvedContributions, $project->getSurplusStoredAt() !== null);

        return array_map(
            function (IndustryProjectParticipant $member) use ($contributionsByMember, $chargedValues) {
                $memberId = $member->getId()->toString();
                $memberContributions = $contributionsByMember[$memberId] ?? [];

                $totalValue = 0.0;
                foreach ($memberContributions as $contribution) {
                    $value = $chargedValues->of($contribution);
                    if ($value === null) {
                        $totalValue = null;
                        break;
                    }
                    $totalValue += $value;
                }

                return $this->mapper->memberToResource($member, $totalValue, count($memberContributions));
            },
            $members,
        );
    }
}
