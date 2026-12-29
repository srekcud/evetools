<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\ProjectSaleResource;
use App\Repository\IndustryProjectSaleRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ResolvesSaleOfProject;
use App\Service\Industry\Project\ProjectAccessChecker;

/**
 * @implements ProviderInterface<ProjectSaleResource>
 */
final readonly class ProjectSaleItemProvider implements ProviderInterface
{
    use ResolvesSaleOfProject;

    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IndustryProjectRepository $projectRepository,
        private IndustryProjectSaleRepository $saleRepository,
        private ProjectAccessChecker $accessChecker,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProjectSaleResource
    {
        $user = $this->authenticatedUser->require();

        $project = $this->projectOf($this->projectRepository, $uriVariables);
        $this->accessChecker->assertAcceptedMember($user, $project);

        $sale = $this->saleOf($this->saleRepository, $project, $uriVariables);
        $this->accessChecker->assertMayChangeSale($user, $project, $sale);

        return ProjectSaleResource::fromSale($sale, $user);
    }
}
