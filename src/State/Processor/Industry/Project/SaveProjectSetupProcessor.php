<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\Project\ProjectSetupResource;
use App\ApiResource\Input\Industry\Project\SaveProjectSetupInput;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Enum\SourcingMarket;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Industry\IndustryBlacklistService;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectWorkStationChoices;
use App\Service\Industry\Project\SourcingMarketAccess;
use App\Service\Mercure\MercurePublisherService;
use App\Service\UuidOrNotFound;
use App\State\Provider\Industry\Project\ProjectAccessChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProcessorInterface<SaveProjectSetupInput, ProjectSetupResource>
 */
final readonly class SaveProjectSetupProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private IndustryProjectRepository $projectRepository,
        private ProjectAccessChecker $accessChecker,
        private SourcingMarketAccess $access,
        private ProjectWorkStationChoices $workStationChoices,
        private IndustryProjectService $projectService,
        private IndustryProjectBomLineRepository $bomLineRepository,
        private EntityManagerInterface $entityManager,
        private MercurePublisherService $mercurePublisher,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ProjectSetupResource
    {
        \assert($data instanceof SaveProjectSetupInput);

        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized');
        }

        $project = $this->projectRepository->find(UuidOrNotFound::of($uriVariables['projectId'] ?? null, 'Project not found'));
        if (null === $project) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertAdminOrOwner($user, $project);
        $this->access->assertMayChoose($user, $project);

        if ($project->isCompleted()) {
            throw new BadRequestHttpException('The setup of a completed project cannot be saved');
        }

        $resource = $this->entityManager->wrapInTransaction(fn (): ProjectSetupResource => $this->save($project, $data));

        BomLineMarkNotifier::notifyProjectChanged($this->mercurePublisher, $project);

        return $resource;
    }

    private function save(IndustryProject $project, SaveProjectSetupInput $data): ProjectSetupResource
    {
        $previousStations = $project->getWorkStations();
        $previousTypeIds = $project->getBlacklistTypeIds();

        try {
            $stationsChanged = $this->workStationChoices->apply($project, $data->workStations);
        } catch (\InvalidArgumentException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        $sentTypeIds = $data->blacklistTypeIds;
        $blacklistChanged = null !== $sentTypeIds && !IndustryBlacklistService::isSameSet($sentTypeIds, $previousTypeIds);
        if ($blacklistChanged) {
            $project->setBlacklistTypeIds($sentTypeIds);
        }

        $bomRebuilt = $stationsChanged || $blacklistChanged;
        if ($bomRebuilt) {
            try {
                $this->projectService->buildBom($project, $project->getOwner(), refuseToDropWorkedLines: ProjectStatus::Draft !== $project->getStatus());
            } catch (\RuntimeException $e) {
                $project->setWorkStations($previousStations);
                $project->setBlacklistTypeIds($previousTypeIds);

                throw new BadRequestHttpException($e->getMessage(), $e);
            }
        }

        $marketsApplied = $this->applyMarkets($project, $data->markets, $bomRebuilt);
        $this->entityManager->flush();

        $resource = new ProjectSetupResource();
        $resource->id = $project->getId()->toRfc4122();
        $resource->bomRebuilt = $bomRebuilt;
        $resource->marketsApplied = $marketsApplied;

        return $resource;
    }

    /**
     * @param array<int|string, string> $markets
     */
    private function applyMarkets(IndustryProject $project, array $markets, bool $bomRebuilt): int
    {
        $materialLinesByType = [];
        foreach ($this->materialLinesOf($project, $bomRebuilt) as $line) {
            $materialLinesByType[$line->getTypeId()][] = $line;
        }

        $toApply = [];
        foreach ($markets as $typeId => $market) {
            $lines = $materialLinesByType[(int) $typeId] ?? throw new UnprocessableEntityHttpException(\sprintf('No material line of the project buys the type %d', $typeId));
            foreach ($lines as $line) {
                $toApply[] = [$line, SourcingMarket::from($market)];
            }
        }

        foreach ($toApply as [$line, $market]) {
            $line->setSourcingMarket($market);
        }

        return \count($toApply);
    }

    /**
     * @return iterable<IndustryProjectBomLine>
     */
    private function materialLinesOf(IndustryProject $project, bool $bomRebuilt): iterable
    {
        if (!$bomRebuilt) {
            return $this->bomLineRepository->findMaterialsByProject($project);
        }

        return $project->getBomItems()->filter(static fn (IndustryProjectBomLine $line): bool => !$line->isJob());
    }
}
