<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\Project\ProjectPlanRecalculationResource;
use App\ApiResource\Input\EmptyInput;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\OpenProjectsJobMatcher;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\UuidOrNotFound;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<EmptyInput, ProjectPlanRecalculationResource>
 */
final readonly class RecalculateProjectPlanProcessor implements ProcessorInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IndustryProjectRepository $projectRepository,
        private ProjectAccessChecker $accessChecker,
        private IndustryProjectService $projectService,
        private OpenProjectsJobMatcher $jobMatcher,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ProjectPlanRecalculationResource
    {
        $user = $this->authenticatedUser->require();

        $projectId = $uriVariables['projectId'] ?? throw new NotFoundHttpException('Project not found');
        $project = $this->projectRepository->find(UuidOrNotFound::of($projectId, 'Project not found'));
        if (null === $project) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertOwner($user, $project);

        try {
            $this->projectService->buildBom($project, $project->getOwner(), refuseToDropWorkedLines: true, releaseContributedLines: true);
        } catch (\RuntimeException $refusal) {
            throw new BadRequestHttpException($refusal->getMessage(), $refusal);
        }

        $this->entityManager->flush();
        $this->jobMatcher->matchOpenProjectsOf($project->getOwner());
        $this->entityManager->flush();

        $result = new ProjectPlanRecalculationResource();
        $result->projectId = $project->getId()->toRfc4122();
        $result->bomLineCount = $project->getBomItems()->count();

        return $result;
    }
}
