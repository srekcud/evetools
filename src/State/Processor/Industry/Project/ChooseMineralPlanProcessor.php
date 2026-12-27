<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\Project\ProjectMineralPlanChoiceResource;
use App\ApiResource\Input\Industry\Project\ChooseMineralPlanInput;
use App\Entity\User;
use App\Enum\MineralPlan;
use App\Repository\IndustryProjectRepository;
use App\Service\Industry\Project\SourcingMarketAccess;
use App\Service\Mercure\MercurePublisherService;
use App\Service\UuidOrNotFound;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * @implements ProcessorInterface<ChooseMineralPlanInput, ProjectMineralPlanChoiceResource>
 */
final readonly class ChooseMineralPlanProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private IndustryProjectRepository $projectRepository,
        private SourcingMarketAccess $access,
        private EntityManagerInterface $entityManager,
        private MercurePublisherService $mercurePublisher,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ProjectMineralPlanChoiceResource
    {
        \assert($data instanceof ChooseMineralPlanInput);

        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized');
        }

        $project = $this->projectRepository->find(UuidOrNotFound::of($uriVariables['projectId'] ?? null, 'Project not found'));
        if (null === $project) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->access->assertMayChoose($user, $project);

        if ($project->isCompleted()) {
            throw new BadRequestHttpException('The project is completed, the plan of its minerals can no longer be chosen');
        }

        $plan = MineralPlan::tryFrom($data->plan ?? '');
        if (null === $plan) {
            throw new BadRequestHttpException('The plan must be "minerals" or "ore_mix"');
        }

        $project->setMineralPlan($plan);
        $this->entityManager->flush();

        BomLineMarkNotifier::notifyProjectChanged($this->mercurePublisher, $project);

        $choice = new ProjectMineralPlanChoiceResource();
        $choice->id = $project->getId()->toRfc4122();
        $choice->plan = $plan->value;

        return $choice;
    }
}
