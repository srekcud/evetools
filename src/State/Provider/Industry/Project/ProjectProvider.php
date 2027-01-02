<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\IndustryProjectResource;
use App\Enum\ParticipantStatus;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;

/**
 * @implements ProviderInterface<IndustryProjectResource>
 */
class ProjectProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryProjectRepository $projectRepository,
        private readonly IndustryProjectParticipantRepository $memberRepository,
        private readonly ProjectAccessChecker $accessChecker,
        private readonly ProjectResourceMapper $mapper,
        private readonly ProjectRawMaterialSafetyMargins $safetyMargins,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): IndustryProjectResource
    {
        $user = $this->authenticatedUser->require();

        $project = $this->projectRepository->find(Uuid::fromString($uriVariables['id']));

        if ($project === null) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertAcceptedMember($user, $project);

        $membership = $this->memberRepository->findOneBy([
            'project' => $project,
            'user' => $user,
            'status' => ParticipantStatus::Accepted,
        ]);

        return $this->mapper->projectToResource($project, $membership, effectiveRawMaterialSafetyMarginPercent: $this->safetyMargins->effectivePercentOf($project));
    }
}
