<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\UnassignedJobResource;
use App\Entity\CachedIndustryJob;
use App\Industry\Application\FacilityNames;
use App\Repository\UnassignedJobRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\AssignableCandidate;
use App\Service\Industry\Project\UnassignedJobCandidates;
use App\Service\TypeNameResolver;

/**
 * @implements ProviderInterface<UnassignedJobResource>
 */
class UnassignedJobsProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly UnassignedJobRepository $unassignedJobRepository,
        private readonly UnassignedJobCandidates $candidates,
        private readonly TypeNameResolver $typeNameResolver,
        private readonly FacilityNames $facilityNames,
    ) {
    }

    /**
     * @return list<UnassignedJobResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        $resources = [];
        foreach ($this->unassignedJobRepository->findOfUser($user) as $unassignedJob) {
            $job = $unassignedJob->getJob();
            if ($job->hasNoOutput()) {
                continue;
            }

            $candidates = $this->candidates->assignableTo($user, $unassignedJob);
            if ($candidates === []) {
                continue;
            }

            $resources[] = $this->toResource($job, $candidates);
        }

        usort($resources, static fn (UnassignedJobResource $a, UnassignedJobResource $b): int => strcmp($b->startDate, $a->startDate));

        return $resources;
    }

    /**
     * @param non-empty-list<AssignableCandidate> $candidates
     */
    private function toResource(CachedIndustryJob $job, array $candidates): UnassignedJobResource
    {
        $stationId = $job->getStationId();

        $resource = new UnassignedJobResource();
        $resource->esiJobId = $job->getJobId();
        $resource->characterName = $job->getCharacter()->getName();
        $resource->blueprintTypeId = $job->getBlueprintTypeId();
        $resource->productTypeId = $job->getDisplayedTypeId();
        $resource->productTypeName = $this->typeNameResolver->findName($job->getDisplayedTypeId());
        $resource->runs = $job->getRuns();
        $resource->activityId = $job->getActivityId();
        $resource->stationId = $stationId;
        $resource->stationName = $stationId === null ? null : $this->facilityNames->nameOf($stationId);
        $resource->startDate = $job->getStartDate()->format('c');
        $resource->endDate = $job->getEndDate()->format('c');
        $resource->status = $job->getStatus();
        $resource->candidates = array_map(static fn (AssignableCandidate $candidate): array => [
            'projectId' => $candidate->project->getId()->toRfc4122(),
            'projectName' => $candidate->project->getName(),
            'lineId' => $candidate->line->getId()->toRfc4122(),
            'lineName' => $candidate->line->getTypeName(),
            'remainingRuns' => $candidate->remainingRuns,
            'score' => $candidate->score,
            'signals' => $candidate->signals,
            'oversized' => $candidate->oversized,
        ], $candidates);

        return $resource;
    }
}
