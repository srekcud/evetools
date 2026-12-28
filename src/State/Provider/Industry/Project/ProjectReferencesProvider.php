<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\ProjectReferencesResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ProjectReference;
use App\Service\Industry\Project\ProjectReferenceReader;
use Symfony\Component\Clock\ClockInterface;

/**
 * @implements ProviderInterface<ProjectReferencesResource>
 */
final readonly class ProjectReferencesProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private ProjectReferenceReader $referenceReader,
        private ClockInterface $clock,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProjectReferencesResource
    {
        $user = $this->authenticatedUser->require();

        $resource = new ProjectReferencesResource();
        $resource->rows = array_map(
            static fn (ProjectReference $reference): array => [
                'productTypeId' => $reference->productTypeId,
                'projectId' => $reference->projectId,
                'completedAt' => $reference->completedAt->format(\DATE_ATOM),
                'units' => $reference->units,
                'unitCost' => $reference->unitCost,
                'marginPercent' => $reference->marginPercent,
            ],
            $this->referenceReader->read($user, $this->clock->now()),
        );

        return $resource;
    }
}
