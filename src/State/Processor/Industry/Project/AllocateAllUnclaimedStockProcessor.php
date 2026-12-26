<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\Project\ProjectUnclaimedStockAllocationResource;
use App\ApiResource\Input\Industry\Project\AllocateAllUnclaimedStockInput;
use App\ApiResource\Input\Industry\Project\AllocateUnclaimedStockInput;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProjectParticipant;
use App\Entity\User;
use App\Enum\ParticipantStatus;
use App\Repository\IndustryProjectRepository;
use App\Service\Industry\Project\UnclaimedStockBulkAllocation;
use App\Service\Industry\Project\UnclaimedStockBulkAllocator;
use App\Service\Industry\Project\UnclaimedStockLine;
use App\Service\Mercure\MercurePublisherService;
use App\Service\UuidOrNotFound;
use App\State\Provider\Industry\Project\ProjectAccessChecker;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * @implements ProcessorInterface<AllocateAllUnclaimedStockInput, ProjectUnclaimedStockAllocationResource>
 */
final readonly class AllocateAllUnclaimedStockProcessor implements ProcessorInterface
{
    private const string UNCLAIMED_STOCK_ALLOCATED_ACTION = 'unclaimed_stock_allocated';

    public function __construct(
        private Security $security,
        private IndustryProjectRepository $projectRepository,
        private ProjectAccessChecker $accessChecker,
        private UnclaimedStockBulkAllocator $allocator,
        private MercurePublisherService $mercurePublisher,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ProjectUnclaimedStockAllocationResource
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized');
        }

        \assert($data instanceof AllocateAllUnclaimedStockInput);

        $project = $this->projectRepository->find(UuidOrNotFound::of($uriVariables['projectId'] ?? '', 'Project not found'))
            ?? throw new NotFoundHttpException('Project not found');

        $this->accessChecker->assertOwner($user, $project);

        $mode = $data->mode ?? throw new BadRequestHttpException('mode is required');

        try {
            $allocation = match ($mode) {
                AllocateUnclaimedStockInput::MODE_ASSIGN => $this->allocator->assignAll($project, $this->acceptedParticipantOf($project, $data->participantId), $user),
                AllocateUnclaimedStockInput::MODE_DONATE => $this->allocator->donateAll($project, $user),
                default => throw new BadRequestHttpException('mode must be "assign" or "donate"'),
            };
        } catch (\DomainException $e) {
            throw new BadRequestHttpException($e->getMessage());
        }

        $this->mercurePublisher->publishGroupProjectEvent(
            $project->getId()->toRfc4122(),
            self::UNCLAIMED_STOCK_ALLOCATED_ACTION,
            [
                'mode' => $mode,
                'allocatedLineCount' => \count($allocation->contributions),
                'skippedLineCount' => \count($allocation->skippedLines),
            ],
        );

        return $this->toResource($project, $mode, $allocation);
    }

    private function acceptedParticipantOf(IndustryProject $project, ?string $participantId): IndustryProjectParticipant
    {
        if (null === $participantId) {
            throw new BadRequestHttpException('participantId is required to assign unclaimed stock');
        }

        foreach ($project->getMembers() as $participant) {
            if (ParticipantStatus::Accepted === $participant->getStatus() && $participant->getId()->toRfc4122() === $participantId) {
                return $participant;
            }
        }

        throw new BadRequestHttpException('The unclaimed stock can only be assigned to an accepted participant of the project');
    }

    private function toResource(IndustryProject $project, string $mode, UnclaimedStockBulkAllocation $allocation): ProjectUnclaimedStockAllocationResource
    {
        $resource = new ProjectUnclaimedStockAllocationResource();
        $resource->projectId = $project->getId()->toRfc4122();
        $resource->mode = $mode;
        $resource->allocated = array_map(
            static fn (IndustryProjectContribution $contribution): array => [
                'bomItemId' => $contribution->getBomItem()?->getId()->toRfc4122() ?? throw new \LogicException('An unclaimed stock contribution has a BOM line.'),
                'typeName' => $contribution->getBomItem()->getTypeName(),
                'quantity' => $contribution->getQuantity(),
            ],
            $allocation->contributions,
        );
        $resource->skipped = array_map(
            static fn (UnclaimedStockLine $line): array => ['bomItemId' => $line->bomLineId, 'typeName' => $line->typeName, 'quantity' => $line->quantity],
            $allocation->skippedLines,
        );

        return $resource;
    }
}
